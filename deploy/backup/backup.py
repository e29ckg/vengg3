"""Create verified, encrypted Windows backups using private operator settings."""

import argparse
import datetime as dt
import hashlib
import json
import os
from pathlib import Path, PurePosixPath, PureWindowsPath
import re
import secrets
import shutil
import stat
import subprocess
import sys
import zipfile

NO_WINDOW = getattr(subprocess, "CREATE_NO_WINDOW", 0)


def read_json(path):
    return json.loads(Path(path).read_text(encoding="utf-8-sig"))


def digest(path):
    with Path(path).open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def read_key(config):
    key = Path(config["encryption_key_file"]).read_text(encoding="utf-8").strip()
    if not 32 <= len(key) <= 512 or not key.isascii() or any(c.isspace() for c in key):
        raise ValueError("Use a generated ASCII encryption key of 32–512 non-whitespace characters")
    return (key + "\n").encode("ascii")


def archive_name(name):
    if not isinstance(name, str) or "\\" in name:
        raise ValueError("Archive entries must use relative forward-slash paths")
    path = PurePosixPath(name)
    if not name or path.as_posix() == "." or path.is_absolute() or ".." in path.parts or PureWindowsPath(name).drive:
        raise ValueError("Unsafe archive entry")
    return path.as_posix()


def is_link(path):
    info = path.lstat()
    return path.is_symlink() or bool(getattr(info, "st_file_attributes", 0) & getattr(stat, "FILE_ATTRIBUTE_REPARSE_POINT", 1024))


def source_path(root, relative):
    """Reject traversal and directory junctions before enumerating a source."""
    relative = archive_name(relative)
    candidate = root / relative
    for part in [candidate, *candidate.parents]:
        if part == root.parent:
            break
        if part.exists() and is_link(part):
            raise ValueError("Linked backup sources are not supported")
    if not candidate.resolve().is_relative_to(root.resolve()):
        raise ValueError("Source escaped configured project directory")
    return candidate


def clean_stage(stage, parent, prefix):
    if stage.resolve().parent != parent.resolve() or not stage.name.startswith(prefix) or is_link(stage):
        raise ValueError("Unsafe staging cleanup boundary")
    shutil.rmtree(stage)


class JobLock:
    """Never unlink this file: all processes must lock the same inode."""

    def __init__(self, path):
        self.stream = path.open("a+b")
        if self.stream.tell() == 0:
            self.stream.write(b"0")
            self.stream.flush()
        self.stream.seek(0)

    def acquire(self):
        try:
            if os.name == "nt":
                import msvcrt
                msvcrt.locking(self.stream.fileno(), msvcrt.LK_NBLCK, 1)
            else:
                import fcntl
                fcntl.flock(self.stream, fcntl.LOCK_EX | fcntl.LOCK_NB)
            return True
        except OSError:
            return False

    def close(self):
        self.stream.close()


def add_file(archive, source, name, inventory):
    name = archive_name(name)
    if is_link(source):
        raise ValueError("Linked backup files are not supported")
    if any(item["path"] == name for item in inventory):
        raise ValueError("Duplicate archive entry")
    before = source.stat()
    checksum = hashlib.sha256()
    with source.open("rb") as src, archive.open(name, "w", force_zip64=True) as dest:
        while chunk := src.read(1024 * 1024):
            checksum.update(chunk)
            dest.write(chunk)
    after = source.stat()
    if (before.st_size, before.st_mtime_ns) != (after.st_size, after.st_mtime_ns):
        raise RuntimeError("Source changed during backup; retry later")
    inventory.append({"path": name, "bytes": after.st_size, "sha256": checksum.hexdigest()})


def tool(argv, key=None, timeout=300):
    result = subprocess.run(argv, input=key, capture_output=True, timeout=timeout, creationflags=NO_WINDOW)
    # Do not persist subprocess stdout/stderr: it can contain credentials or document names.
    if result.returncode:
        raise RuntimeError(f"{Path(argv[0]).name} returned exit code {result.returncode}")
    return result


def validate(config, job):
    if not re.fullmatch(r"[A-Za-z0-9_-]+", job):
        raise ValueError("Invalid job name")
    for key in ["runtime_root", "nas_root", "encryption_key_file", "seven_zip"]:
        if not Path(config[key]).is_absolute():
            raise ValueError(f"{key} must be an absolute path")
    home = Path(config["runtime_root"]).resolve()
    # Do not contact an offline NAS before creating the local backup.
    nas = Path(os.path.abspath(config["nas_root"]))
    keyfile = Path(config["encryption_key_file"]).resolve()
    if nas == home or nas.is_relative_to(home) or home.is_relative_to(nas) or keyfile.is_relative_to(nas):
        raise ValueError("Keep the NAS destination separate from local runtime and encryption key")
    for root in config.get("web_roots", []):
        web = Path(root).resolve()
        if home.is_relative_to(web) or keyfile.is_relative_to(web) or nas.is_relative_to(web):
            raise ValueError("Private runtime, key and backups must be outside web roots")
    if job == "snapshot":
        if not Path(config["snapshot_source"]).is_absolute():
            raise ValueError("snapshot_source must be absolute")
        source = Path(config["snapshot_source"]).resolve()
    else:
        project = config["projects"][job]
        if not Path(project["source"]).is_absolute():
            raise ValueError("Project source must be absolute")
        source = Path(project["source"]).resolve()
        if not re.fullmatch(r"[A-Za-z0-9_]{1,64}", project["database"]):
            raise ValueError("Invalid database name")
        if not Path(project["defaults_file"]).is_absolute():
            raise ValueError("defaults_file must be an absolute private MySQL option file")
        defaults = Path(project["defaults_file"]).resolve()
        if defaults.is_relative_to(source) or defaults.is_relative_to(nas):
            raise ValueError("MySQL option files must be outside source and NAS")
        if any(defaults.is_relative_to(Path(root).resolve()) for root in config.get("web_roots", [])):
            raise ValueError("MySQL option files must be outside web roots")
        for item in project.get("directories", []) + project.get("files", []):
            if archive_name(item["archive"]) == "file-manifest.json":
                raise ValueError("file-manifest.json is reserved for backup metadata")
            source_path(source, item["source"])
    if not source.is_dir() or is_link(source):
        raise ValueError("Source must be an existing directory without links")
    if home.is_relative_to(source) or nas.is_relative_to(source) or keyfile.is_relative_to(source):
        raise ValueError("Runtime, output and encryption key must be outside the backed-up source")
    return home


def atomic_json(path, data):
    temporary = path.with_name(path.name + ".tmp-" + secrets.token_hex(4))
    temporary.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")
    os.replace(temporary, path)


def run_backup(config, job):
    home = validate(config, job)
    key = read_key(config)
    home.mkdir(parents=True, exist_ok=True)
    lock = JobLock(home / (job + ".lock"))
    if not lock.acquire():
        lock.close()
        return {"job": job, "status": "already_running"}
    stamp = dt.datetime.now(dt.timezone.utc).strftime("%Y%m%d_%H%M%S")
    runid = stamp + "_" + secrets.token_hex(4)
    stage = home / "staging" / ("run-" + job + "-" + runid)
    local = home / "local-backups" / job
    logs = home / "logs"
    result = {"job": job, "run_id": runid, "started_utc": dt.datetime.now(dt.timezone.utc).isoformat(), "status": "failed"}
    try:
        stage.mkdir(parents=True)
        local.mkdir(parents=True, exist_ok=True)
        logs.mkdir(exist_ok=True)
        if shutil.disk_usage(home).free < config.get("minimum_free_bytes", 512 * 1024 * 1024):
            raise RuntimeError("Insufficient local backup space")
        if job == "snapshot":
            payload = Path(config["snapshot_source"]).resolve()
            # Snapshot inputs get the same link checks as normal project inputs.
            for entry in payload.rglob("*"):
                if is_link(entry):
                    raise ValueError("Linked snapshot inputs are not supported")
        else:
            project = config["projects"][job]
            source = Path(project["source"]).resolve()
            sql = stage / ("database_" + project["database"] + "_" + stamp + ".sql")
            tool([config["mysqldump"], "--defaults-extra-file=" + project["defaults_file"],
                  "--single-transaction", "--quick", "--skip-lock-tables", "--routines", "--events",
                  "--triggers", "--hex-blob", "--default-character-set=utf8mb4", "--result-file=" + str(sql), project["database"]])
            with sql.open("rb") as stream:
                stream.seek(max(0, sql.stat().st_size - 1024))
                if b"Dump completed" not in stream.read():
                    raise RuntimeError("SQL completion marker missing")
            payload = local / (job.upper() + "_DATA_" + runid + ".zip")
            inventory = []
            with zipfile.ZipFile(payload, "x", compression=zipfile.ZIP_STORED, allowZip64=True) as archive:
                add_file(archive, sql, sql.name, inventory)
                for item in project.get("directories", []):
                    folder = source_path(source, item["source"])
                    if not folder.is_dir():
                        if item.get("optional"):
                            continue
                        raise ValueError("Required backup directory missing")
                    archive.writestr(archive_name(item["archive"]).rstrip("/") + "/", b"")
                    for entry in sorted(folder.rglob("*")):
                        if is_link(entry):
                            raise ValueError("Linked backup inputs are not supported")
                        if entry.is_file():
                            add_file(archive, entry, item["archive"].rstrip("/") + "/" + entry.relative_to(folder).as_posix(), inventory)
                for item in project.get("files", []):
                    entry = source_path(source, item["source"])
                    if entry.is_file():
                        add_file(archive, entry, item["archive"], inventory)
                    elif not item.get("optional"):
                        raise ValueError("Required backup file missing")
                archive.writestr("file-manifest.json", json.dumps(inventory, ensure_ascii=False, indent=2))
            with zipfile.ZipFile(payload) as archive:
                if archive.testzip():
                    raise RuntimeError("Local ZIP CRC check failed")
            result.update({"source_files": len(inventory), "sql_bytes": sql.stat().st_size})
        encrypted = local / (job.upper() + "_BACKUP_" + runid + ".7z")
        tool([config["seven_zip"], "a", "-t7z", "-mhe=on", "-mx=1", "-mmt=2", "-p", str(encrypted), str(payload)], key, 1800)
        tool([config["seven_zip"], "t", str(encrypted)], key, 1800)
        denied = subprocess.run([config["seven_zip"], "l", "-p", str(encrypted)], capture_output=True, timeout=30, creationflags=NO_WINDOW)
        if denied.returncode == 0:
            raise RuntimeError("Encrypted archive opened with an empty password")
        checksum = digest(encrypted)
        destination = Path(config["nas_root"]) / job.upper()
        destination.mkdir(parents=True, exist_ok=True)
        resolved_nas = Path(config["nas_root"]).resolve()
        source_root = Path(config["snapshot_source"] if job == "snapshot" else config["projects"][job]["source"]).resolve()
        if (resolved_nas.is_relative_to(source_root) or resolved_nas.is_relative_to(home)
                or home.is_relative_to(resolved_nas) or Path(config["encryption_key_file"]).resolve().is_relative_to(resolved_nas)):
            raise ValueError("Resolved NAS destination overlaps a protected local directory")
        final = destination / encrypted.name
        partial = destination / (encrypted.name + ".partial-" + secrets.token_hex(6))
        shutil.copyfile(encrypted, partial)
        if digest(partial) != checksum:
            raise RuntimeError("NAS copy checksum mismatch")
        if final.exists():
            raise RuntimeError("Final archive already exists")
        os.replace(partial, final)
        (destination / (final.name + ".sha256")).write_text(checksum + "  " + final.name + "\n", encoding="ascii")
        result.update({"status": "success", "finished_utc": dt.datetime.now(dt.timezone.utc).isoformat(),
                       "archive": str(final), "archive_bytes": final.stat().st_size, "sha256": checksum,
                       "encryption": "7z AES-256 with encrypted headers"})
        atomic_json(home / ("last-success-" + job + ".json"), result)
    except Exception as error:
        result["error"] = type(error).__name__ + ": " + str(error)
    finally:
        try:
            if logs.exists():
                atomic_json(logs / (job + "-" + runid + ".json"), result)
            if stage.exists():
                clean_stage(stage, home / "staging", "run-" + job + "-")
        finally:
            lock.close()
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--config", required=True, help="Private settings JSON outside the checkout")
    parser.add_argument("--job", required=True)
    args = parser.parse_args()
    try:
        result = run_backup(read_json(args.config), args.job)
    except Exception as error:
        result = {"status": "failed", "error": type(error).__name__ + ": " + str(error)}
    if sys.stdout:
        print(json.dumps(result, ensure_ascii=True))
    return 0 if result["status"] in ["success", "already_running"] else 1


if __name__ == "__main__":
    sys.exit(main())
