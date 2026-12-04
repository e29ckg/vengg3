"""Rehearse recovery on a disposable MariaDB instance, never the source server."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import socket
import subprocess
import sys
import time
import zipfile

import backup


def guarded_sql(datadir):
    """Each import connection checks its server directory before executing DDL."""
    expected = datadir.resolve().as_posix().rstrip("/").lower().replace("'", "''")
    return ("SET @restore_guard=IF(LOWER(TRIM(TRAILING '/' FROM REPLACE(@@datadir,CHAR(92),'/')))='"
            + expected + "','SELECT 1','RESTORE_TARGET_MISMATCH');\n"
            "PREPARE restore_guard FROM @restore_guard; EXECUTE restore_guard; DEALLOCATE PREPARE restore_guard;\n")


def verify(config, jobs, port):
    if port < 1024 or port > 65535 or port == 3306:
        raise ValueError("Choose a non-production TCP port above 1023")
    if not jobs or any(job not in config["projects"] for job in jobs):
        raise ValueError("Choose configured database projects, not snapshot jobs")
    if len({config["projects"][job]["database"] for job in jobs}) != len(jobs):
        raise ValueError("Rehearse projects sharing a database separately")
    home = Path(config["runtime_root"]).resolve()
    key = backup.read_key(config)
    stage = home / "restore-tests" / ("rehearsal-" + backup.secrets.token_hex(8))
    stage.mkdir(parents=True)
    data = stage / "data"
    mysql = Path(config["mysql_bin"])
    process = None
    server_log = None
    ready = False
    result = {"status": "failed", "production_untouched": True, "jobs": []}
    base = [str(mysql / "mysql.exe"), "--no-defaults", "--host=127.0.0.1", "--port=" + str(port),
            "--protocol=tcp", "--user=root", "--password=", "--connect-timeout=2", "--batch", "--raw",
            "--skip-column-names", "--default-character-set=utf8mb4"]

    def query(sql, timeout=20):
        if process is None or process.poll() is not None:
            raise RuntimeError("Owned restore server is not running")
        response = backup.tool(base + ["-e", sql], timeout=timeout)
        return response.stdout.decode("utf-8", "replace").strip()

    try:
        # Never stop a process occupying the requested port.
        with socket.socket() as probe:
            probe.bind(("127.0.0.1", port))
        payloads = {}
        for job in jobs:
            backup.validate(config, job)
            saved = backup.read_json(home / ("last-success-" + job + ".json"))
            archive = Path(saved["archive"])
            if saved["status"] != "success" or backup.digest(archive) != saved["sha256"]:
                raise RuntimeError("NAS archive differs from trusted local backup record")
            extracted = stage / job
            extracted.mkdir()
            # Extract the expected ZIP entry only; never accept arbitrary archive paths.
            zip_name = job.upper() + "_DATA_" + saved["run_id"] + ".zip"
            backup.tool([config["seven_zip"], "e", str(archive), zip_name, "-o" + str(extracted), "-y"], key, 300)
            inner = extracted / zip_name
            with zipfile.ZipFile(inner) as zipped:
                if zipped.testzip():
                    raise RuntimeError("Recovered ZIP CRC failure")
                inventory = json.loads(zipped.read("file-manifest.json"))
                if len({item["path"] for item in inventory}) != len(inventory):
                    raise RuntimeError("Duplicate manifest entries")
                for item in inventory:
                    backup.archive_name(item["path"])
                    with zipped.open(item["path"]) as stream:
                        if hashlib.file_digest(stream, "sha256").hexdigest() != item["sha256"]:
                            raise RuntimeError("Recovered file checksum differs")
                sql_names = [name for name in zipped.namelist()
                             if re.fullmatch(r"database_[A-Za-z0-9_]+_\d{8}_\d{6}\.sql", name)]
                if len(sql_names) != 1:
                    raise RuntimeError("SQL payload is not unique")
                sql = extracted / "restore.sql"
                with zipped.open(sql_names[0]) as src, sql.open("wb") as dest:
                    shutil.copyfileobj(src, dest)
            payloads[job] = sql
            result["jobs"].append({"job": job, "files": len(inventory), "decryption_and_hashes": "passed"})
        backup.tool([str(mysql / "mysql_install_db.exe"), "--datadir=" + str(data), "--port=" + str(port)], timeout=60)
        server_log = (stage / "server.log").open("wb")
        process = subprocess.Popen([str(mysql / "mysqld.exe"), "--no-defaults", "--basedir=" + str(mysql.parent),
                                    "--datadir=" + str(data), "--port=" + str(port), "--bind-address=127.0.0.1",
                                    "--skip-log-bin", "--skip-slave-start", "--event-scheduler=OFF",
                                    "--innodb-buffer-pool-size=64M", "--pid-file=" + str(stage / "server.pid"), "--console"],
                                   stdout=server_log, stderr=subprocess.STDOUT, creationflags=backup.NO_WINDOW)
        for _ in range(50):
            try:
                response = query("SELECT @@port,@@datadir;", timeout=5).split("\t")
                if len(response) == 2 and int(response[0]) == port and Path(response[1]).resolve() == data.resolve():
                    ready = True
                    break
            except (RuntimeError, subprocess.TimeoutExpired):
                pass
            if process.poll() is not None:
                raise RuntimeError("Disposable database server exited during startup")
            time.sleep(0.5)
        if not ready:
            raise RuntimeError("Could not verify ownership of the restore server")
        schemas = set()
        for item in result["jobs"]:
            job = item["job"]
            schema = config["projects"][job]["database"]
            if schema in schemas:
                raise ValueError("Rehearse jobs sharing a schema separately")
            schemas.add(schema)
            guarded = stage / (job + "-guarded.sql")
            with guarded.open("wb") as dest, payloads[job].open("rb") as src:
                dest.write((guarded_sql(data) + "CREATE DATABASE `" + schema + "` CHARACTER SET utf8mb4; USE `" + schema + "`;\n").encode())
                shutil.copyfileobj(src, dest)
            with guarded.open("rb") as stream:
                imported = subprocess.run(base, stdin=stream, capture_output=True, timeout=300, creationflags=backup.NO_WINDOW)
            if imported.returncode:
                raise RuntimeError("Disposable SQL import failed; no production import was attempted")
            tables = query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='" + schema
                           + "' AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME;").splitlines()
            rows = 0
            for table in tables:
                ident = "`" + schema + "`.`" + table.replace("`", "``") + "`"
                rows += int(query("SELECT COUNT(*) FROM " + ident))
                if not query("CHECK TABLE " + ident + " QUICK;").endswith("\tstatus\tOK"):
                    raise RuntimeError("Restored table integrity check failed")
            item.update({"tables": len(tables), "rows": rows, "SQL_restore": "passed"})
        result["status"] = "passed"
    finally:
        if process is not None and process.poll() is None:
            try:
                # Reconfirm the data directory before sending an administrative shutdown.
                owned = Path(query("SELECT @@datadir;", timeout=5)).resolve() == data.resolve()
                if not owned:
                    raise RuntimeError("Restore port is no longer owned by this process")
                backup.tool([str(mysql / "mysqladmin.exe"), *base[1:8], "shutdown"], timeout=15)
                process.wait(timeout=15)
            except (OSError, RuntimeError, subprocess.TimeoutExpired):
                if process.poll() is None:
                    process.terminate()  # only the process created above, never a discovered PID
                    process.wait(timeout=15)
        if server_log:
            server_log.close()
        result["temporary_server_stopped"] = process is None or process.poll() is not None
        backup.atomic_json(home / "recovery-verification.json", result)
        if stage.exists():
            backup.clean_stage(stage, home / "restore-tests", "rehearsal-")
        result["temporary_data_removed"] = True
        backup.atomic_json(home / "recovery-verification.json", result)
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--config", required=True)
    parser.add_argument("--jobs", nargs="+")
    parser.add_argument("--port", type=int, default=29435)
    parser.add_argument("--allow-disposable-restore", action="store_true")
    args = parser.parse_args()
    if not args.allow_disposable_restore:
        parser.error("Explicit --allow-disposable-restore is required to create a temporary database server")
    config = backup.read_json(args.config)
    result = verify(config, args.jobs or list(config["projects"]), args.port)
    print(json.dumps(result))


if __name__ == "__main__":
    main()
