import importlib.util
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import unittest
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import backup

spec = importlib.util.spec_from_file_location("verify_recovery", Path(backup.__file__).with_name("verify-recovery.py"))
recovery = importlib.util.module_from_spec(spec)
spec.loader.exec_module(recovery)
SEVEN = shutil.which("7z") or ("C:/Program Files/7-Zip/7z.exe" if Path("C:/Program Files/7-Zip/7z.exe").exists() else None)
MYSQL = Path(os.environ.get("BACKUP_TEST_MYSQL_BIN", "C:/xampp/mysql/bin"))


class BackupTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="backup-fixture-", dir=os.environ.get("BACKUP_TEST_PRIVATE_BASE"))
        self.root = Path(self.temp.name).resolve()
        self.source = self.root / "source"
        self.source.mkdir()
        (self.source / "uploads").mkdir()
        (self.source / "uploads/document.txt").write_text("disposable document")
        (self.source / ".env").write_text("FIXTURE_SECRET=not-a-production-secret\n")
        self.key = self.root / "key.private.txt"
        self.key.write_text(secrets.token_urlsafe(42))
        self.defaults = self.root / "client.local.cnf"
        self.defaults.write_text("[client]\nuser=fixture\npassword=fixture-only\n")
        self.config = {"runtime_root": str(self.root / "runtime"), "nas_root": str(self.root / "nas"),
                       "encryption_key_file": str(self.key), "seven_zip": SEVEN or "/missing-7z",
                       "mysqldump": str(self.root / "fake-dump.exe"), "mysql_bin": str(MYSQL),
                       "projects": {"fixture": {"source": str(self.source), "database": "backup_fixture",
                                                "defaults_file": str(self.defaults),
                                                "directories": [{"source": "uploads", "archive": "uploads"}],
                                                "files": [{"source": ".env", "archive": "env_backup.txt"}]}}}
        self.sql = b"CREATE TABLE sample(id INT PRIMARY KEY); INSERT INTO sample VALUES(1);\n-- Dump completed\n"
        self.original_tool = backup.tool

    def tearDown(self):
        if self.root.name.startswith("backup-fixture-") and self.root == Path(self.temp.name).resolve():
            self.temp.cleanup()

    def fake_dump(self, argv, *args, **kwargs):
        if argv[0] == self.config["mysqldump"]:
            path = next(v.split("=", 1)[1] for v in argv if v.startswith("--result-file="))
            Path(path).write_bytes(self.sql)
            return subprocess.CompletedProcess(argv, 0, b"", b"")
        return self.original_tool(argv, *args, **kwargs)

    def run_fixture(self):
        with mock.patch.object(backup, "tool", side_effect=self.fake_dump):
            return backup.run_backup(self.config, "fixture")

    def test_archive_traversal_and_windows_absolute_names_rejected(self):
        for path in ["../secret", "/secret", "C:/secret", "C:\\secret", ".", "x/../../secret"]:
            with self.subTest(path=path), self.assertRaises(ValueError):
                backup.archive_name(path)

    def test_source_traversal_fails_before_creating_output(self):
        self.config["projects"]["fixture"]["files"][0]["source"] = "../key.private.txt"
        with self.assertRaises(ValueError):
            backup.run_backup(self.config, "fixture")
        self.assertFalse(Path(self.config["nas_root"]).exists())
        self.assertFalse(Path(self.config["runtime_root"]).exists())

    def test_output_or_key_inside_source_rejected(self):
        for setting in ["runtime_root", "nas_root", "encryption_key_file"]:
            original = self.config[setting]
            self.config[setting] = str(self.source / "forbidden")
            with self.subTest(setting=setting), self.assertRaises(ValueError):
                backup.validate(self.config, "fixture")
            self.config[setting] = original

    def test_mysql_option_file_inside_web_root_rejected(self):
        self.config["web_roots"] = [str(self.root / "web")]
        self.config["projects"]["fixture"]["defaults_file"] = str(self.root / "web/client.cnf")
        with self.assertRaises(ValueError):
            backup.validate(self.config, "fixture")

    @unittest.skipUnless(os.name == "nt", "Windows ACL initialization")
    def test_initializer_creates_private_keys_and_refuses_to_overwrite(self):
        runtime = self.root / "installed"
        recovery_dir = self.root / "offline-key"
        pythonw = str(Path(sys.executable).with_name("pythonw.exe"))
        command = ["powershell.exe", "-NoProfile", "-ExecutionPolicy", "Bypass", "-File",
                   str(Path(backup.__file__).with_name("initialize.ps1")), "-RuntimeRoot", str(runtime),
                   "-RecoveryDirectory", str(recovery_dir), "-Pythonw", pythonw]
        first = subprocess.run(command, capture_output=True, timeout=30, creationflags=backup.NO_WINDOW)
        self.assertEqual(first.returncode, 0, first.stderr.decode("utf-8", "replace"))
        config = backup.read_json(runtime / "settings-private.json")
        key = backup.read_key(config)
        self.assertEqual(key.strip(), (recovery_dir / "BACKUP-RECOVERY-KEY-PRIVATE.txt").read_bytes())
        second = subprocess.run(command, capture_output=True, timeout=30, creationflags=backup.NO_WINDOW)
        self.assertNotEqual(second.returncode, 0)
        self.assertEqual(backup.read_key(config), key)

    def test_unsafe_cleanup_does_not_delete_an_unrelated_directory(self):
        with self.assertRaises(ValueError):
            backup.clean_stage(self.source, self.root / "runtime/staging", "run-fixture-")
        self.assertTrue((self.source / ".env").exists())

    def test_lock_excludes_second_worker_without_replacing_the_lock_file(self):
        first = backup.JobLock(self.root / "worker.lock")
        second = backup.JobLock(self.root / "worker.lock")
        try:
            self.assertTrue(first.acquire())
            self.assertFalse(second.acquire())
            first.close()
            self.assertTrue(second.acquire())
        finally:
            first.close()
            second.close()
        self.assertTrue((self.root / "worker.lock").exists())

    def test_incomplete_dump_never_publishes_or_replaces_last_success(self):
        self.sql = b"incomplete fixture SQL"
        home = Path(self.config["runtime_root"])
        home.mkdir()
        previous = home / "last-success-fixture.json"
        previous.write_text('{"previous":"preserve"}')
        result = self.run_fixture()
        self.assertEqual(result["status"], "failed")
        self.assertEqual(json.loads(previous.read_text()), {"previous": "preserve"})
        self.assertFalse(Path(self.config["nas_root"]).exists())
        self.assertEqual(list((home / "staging").iterdir()), [])

    def test_subprocess_errors_do_not_log_stdout_stderr_or_passwords(self):
        with mock.patch.object(backup.subprocess, "run", return_value=subprocess.CompletedProcess(["tool"], 1, b"secret output", b"secret error")):
            with self.assertRaisesRegex(RuntimeError, "exit code 1") as error:
                backup.tool(["tool", "--private-config=path"], key=b"test password\n")
        self.assertNotIn("secret", str(error.exception))
        self.assertNotIn("password", str(error.exception))

    @unittest.skipUnless(SEVEN, "7-Zip is required for real encryption verification")
    def test_real_encryption_publish_and_restore_hashes(self):
        calls = []
        real_run = backup.subprocess.run

        def record(argv, **kwargs):
            calls.append((argv, kwargs.get("input")))
            return real_run(argv, **kwargs)

        with mock.patch.object(backup.subprocess, "run", side_effect=record):
            result = self.run_fixture()
        self.assertEqual(result["status"], "success", result)
        encrypted = Path(result["archive"])
        self.assertEqual(backup.digest(encrypted), result["sha256"])
        self.assertEqual([p.suffix for p in encrypted.parent.iterdir() if p.suffix != ".sha256"], [".7z"])
        self.assertFalse(list(encrypted.parent.glob("*.partial-*")))
        secret = self.key.read_text()
        self.assertTrue(any(data == (secret + "\n").encode() for _, data in calls))
        self.assertFalse(any(secret in arg for argv, _ in calls for arg in argv))
        denied = real_run([SEVEN, "l", "-p", str(encrypted)], capture_output=True, creationflags=backup.NO_WINDOW)
        self.assertNotEqual(denied.returncode, 0)
        for log in (Path(self.config["runtime_root"]) / "logs").iterdir():
            self.assertNotIn(secret, log.read_text())

    @unittest.skipUnless(SEVEN, "7-Zip is required")
    def test_corrupted_network_copy_is_not_published(self):
        original = backup.shutil.copyfile

        def corrupt(src, dst, *args, **kwargs):
            value = original(src, dst, *args, **kwargs)
            with Path(dst).open("ab") as stream:
                stream.write(b"corruption")
            return value

        with mock.patch.object(backup.shutil, "copyfile", side_effect=corrupt):
            result = self.run_fixture()
        self.assertEqual(result["status"], "failed")
        self.assertFalse(list(Path(self.config["nas_root"]).rglob("*.7z")))
        self.assertFalse((Path(self.config["runtime_root"]) / "last-success-fixture.json").exists())

    def test_production_restore_port_is_rejected_before_side_effects(self):
        with self.assertRaises(ValueError):
            recovery.verify(self.config, ["fixture"], 3306)
        self.assertFalse(Path(self.config["runtime_root"]).exists())

    @unittest.skipUnless(SEVEN and (MYSQL / "mysql_install_db.exe").is_file(), "Local MariaDB bootstrap tools are required")
    def test_real_disposable_database_recovery(self):
        self.assertEqual(self.run_fixture()["status"], "success")
        with socket.socket() as listener:
            listener.bind(("127.0.0.1", 0))
            port = listener.getsockname()[1]
        result = recovery.verify(self.config, ["fixture"], port)
        self.assertEqual(result["status"], "passed")
        self.assertEqual(result["jobs"][0]["tables"], 1)
        self.assertEqual(result["jobs"][0]["rows"], 1)
        self.assertTrue(result["temporary_server_stopped"])
        self.assertTrue(result["temporary_data_removed"])


if __name__ == "__main__":
    unittest.main()
