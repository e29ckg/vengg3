# สำรองเข้ารหัสและซ้อมกู้คืนบน Windows

เครื่องมือทั่วไปสำหรับ Vengg3 และ DOCZ ใช้ Python 3.11+, 7-Zip และ MySQL/MariaDB client การซ้อมกู้คืนใช้ MariaDB/XAMPP ที่มี `mysql_install_db.exe`, `mysqld.exe`, `mysql.exe`, `mysqladmin.exe` รุ่นที่เข้ากันได้

สร้าง ZIP ของ SQL และไฟล์แอป ตรวจ CRC/SHA-256 แล้วเข้ารหัส 7z AES-256 รวมชื่อไฟล์ ตรวจ archive และ hash หลังส่ง NAS จึงเผยแพร่ชื่อสำเร็จ ไฟล์ `.partial-*` ยังไม่ถือว่าสำรองสำเร็จ ไม่มีการลบสำรองเก่าอัตโนมัติ

## ไฟล์ใน repo

- `backup.py`: สำรอง เข้ารหัส และส่งไป NAS
- `initialize.ps1`: สร้างพื้นที่ส่วนตัวและกุญแจใหม่
- `register-tasks.ps1`: แสดงแผนหรือลงทะเบียน Windows tasks
- `verify-recovery.py`: ถอดรหัสและซ้อมกู้คืนบน instance ชั่วคราว
- `settings.example.json`, `client.example.cnf`: ตัวอย่างที่ไม่มีข้อมูลจริง

settings, option files, กุญแจ, SQL, archives และผลทดสอบจริงต้องอยู่นอก repo/web root การ checkout/build โครงการจะไม่แก้ task หรือ config บนเครื่อง

## ติดตั้ง

เลือกโฟลเดอร์ใหม่ ตัวอย่างใช้พาธสมมติ ให้เปลี่ยน Python และสื่อเก็บกุญแจก่อนรัน:

```powershell
.\deploy\backup\initialize.ps1 `
  -RuntimeRoot C:\ProgramData\ServerBackup `
  -RecoveryDirectory E:\PrivateBackupRecovery `
  -Pythonw C:\Python311\pythonw.exe `
  -WebRoot C:\xampp\htdocs
```

สคริปต์จำกัด ACL เฉพาะบัญชี Windows ปัจจุบันและ SYSTEM สร้างกุญแจสุ่ม และคัดลอกสคริปต์ไป runtime เพื่อไม่ผูก task กับ worktree หากโฟลเดอร์มีอยู่แล้วหรือจำกัดสิทธิ์ไม่ได้จะหยุดโดยไม่เปลี่ยนกุญแจเดิม

ใช้ filesystem ที่รองรับ Windows ACL เช่น NTFS หากสื่อกู้คืนไม่รองรับ ให้สร้างสำเนาในโฟลเดอร์ส่วนตัวก่อน แล้วเจ้าของเครื่องนำไฟล์กุญแจไปเก็บบนสื่อปลอดภัยแยกเอง

1. แก้ `settings-private.json` ใน runtime ให้ตรงกับ source, NAS UNC, tool paths, ชื่อฐานและ `web_roots` จริง ลบ project/schedule ที่ไม่ใช้
2. แก้ `<project>.local.cnf` ให้ตรงกับบัญชีเฉพาะฐานที่มีสิทธิ์ export data/schema/routines/events/triggers ตามรุ่นฐาน ตัวอย่างเป็น placeholder ไม่ใช่บัญชีที่สร้างให้แล้ว
3. เก็บกุญแจ `encryption-key.private.txt` และสำเนา `BACKUP-RECOVERY-KEY-PRIVATE.txt` เป็นข้อมูลลับ สำเนาต้องอยู่บนสื่อปลอดภัยที่แยกจากเครื่องต้นทาง อย่าวางกุญแจเปิดอ่านได้บน NAS เดียวกับ archive
4. อย่าวาง runtime, output, MySQL option files หรือกุญแจไว้ใน source ที่สำรอง โปรแกรมปฏิเสธ path traversal และ symlink/junction inputs

ตัวอย่าง option file ส่วนตัว (ไม่ใส่รหัสจริงใน repo หรือ command line):

```ini
[client]
host=127.0.0.1
port=3306
protocol=tcp
user=backup_app
password="YOUR_PRIVATE_PASSWORD"
default-character-set=utf8mb4
```

## ทดสอบและตั้งเวลา

ใช้บัญชี Windows ที่เชื่อม NAS ได้ รันก่อนลงทะเบียน:

```powershell
C:\Python311\python.exe C:\ProgramData\ServerBackup\backup.py --config C:\ProgramData\ServerBackup\settings-private.json --job vengg3
C:\Python311\python.exe C:\ProgramData\ServerBackup\backup.py --config C:\ProgramData\ServerBackup\settings-private.json --job docz
```

ตรวจ `last-success-<job>.json` และ `.7z/.sha256` บน NAS แล้วแสดงแผนก่อนใช้ `-Apply`:

```powershell
C:\ProgramData\ServerBackup\register-tasks.ps1 -ConfigPath C:\ProgramData\ServerBackup\settings-private.json
C:\ProgramData\ServerBackup\register-tasks.ps1 -ConfigPath C:\ProgramData\ServerBackup\settings-private.json -Apply
```

เวลาในตัวอย่างเป็น DOCZ 23:00 และ Vengg3 23:15 ทุกวัน Asia/Bangkok ชื่อ archive ใช้ UTC งานใช้ Interactive token ของผู้ใช้ปัจจุบัน เครื่องต้องพร้อมใช้งานและยัง sign in อยู่ ล็อกหน้าจอได้ ไม่เก็บรหัส Windows ตั้ง StartWhenAvailable และ retry 3 ครั้งห่าง 10 นาที จะไม่เปลี่ยน task ชื่อซ้ำที่เป็นของเครื่องมืออื่น

ใช้ UNC เช่น `\\nas.example.invalid\private-backups\SERVER_NAME` แทน drive mapping ที่อาจไม่มีใน session ของ task รหัสเปิด 7z ส่งผ่าน stdin และไม่บันทึก subprocess stdout/stderr ที่อาจมีข้อมูลลับ รักษา local ZIP/7z และ `last-success` เดิมเมื่อส่ง NAS ไม่สำเร็จ ต้องติดตามพื้นที่และกำหนด retention ภายหลัง

SQL ใช้ `--single-transaction --quick --skip-lock-tables --routines --events --triggers --hex-blob` ไฟล์กับฐานไม่ได้ snapshot ใน transaction เดียวกัน หากต้องการจุดเวลาเดียวกันอย่างเคร่งครัดให้กำหนดช่วงหยุดเขียนก่อนสำรอง

## ซ้อมกู้คืน

```powershell
C:\Python311\python.exe C:\ProgramData\ServerBackup\verify-recovery.py `
  --config C:\ProgramData\ServerBackup\settings-private.json `
  --jobs vengg3 docz --port 29435 --allow-disposable-restore
```

ตรวจ archive กับ hash จากสถานะส่วนตัว ถอดรหัส ตรวจ manifest แล้วสร้าง MariaDB บน loopback ใน data directory ใหม่ ไม่ใช้พอร์ต 3306 ไม่หยุด process ที่ครองพอร์ตอยู่ ตรวจ `@@datadir` และใส่ guard ใน SQL import ก่อน DDL ปิด event scheduler ตรวจตาราง/แถว จากนั้นปิดและลบเฉพาะข้อมูลทดสอบของตัวเอง

ผลอยู่ใน `recovery-verification.json` ตรวจ SQL/ไฟล์โดยไม่เปิดแอปหรือส่งข้อความทดสอบ การคืน production ต้องมี maintenance plan และตรวจบัญชี/ค่าตั้งหลัง restore อย่านำ schema `mysql` หรือสิทธิ์เก่ากลับทับโดยอัตโนมัติ

## ย้ายจากเครื่องมือเฉพาะเครื่อง

เครื่องมือ repo นี้ไม่ได้เปลี่ยนงาน production ที่รันอยู่ สร้าง runtime ใหม่และปรับ settings ตามตัวอย่าง ใช้กุญแจเดิมผ่านไฟล์ `encryption_key_file` เมื่ออ่าน archive เดิม (ASCII หนึ่งบรรทัด) เก็บ option files ไว้ภายนอก repo ทดสอบ backup/restore ก่อนสลับ task

ตัวลงทะเบียนจะปฏิเสธ task รุ่นก่อนที่มีชื่อซ้ำ ใช้ชื่อชั่วคราวเพื่อทดสอบและให้ผู้ดูแลสลับในช่วงที่กำหนด ห้ามทับค่าจริงด้วยตัวอย่างหรือชี้ task ไปที่ worktree ชั่วคราว

## ทดสอบตัวเครื่องมือ

```powershell
python -m unittest discover -s deploy/backup/tests -v
```

ใช้ไฟล์และ SQL จำลอง ทดสอบ encryption จริงเมื่อมี 7-Zip และเพิ่ม disposable MariaDB restore เมื่อพบ XAMPP tools (เปลี่ยนพาธด้วย `BACKUP_TEST_MYSQL_BIN`) ไม่อ่าน config production หรือส่งไป NAS จริง CI รันชุดนี้บน Windows

หากโฮสต์บังคับเพิ่ม ACL พิเศษใต้ Temp ให้กำหนด `BACKUP_TEST_PRIVATE_BASE` เป็นโฟลเดอร์ทดสอบส่วนตัวภายนอก checkout/web root ตัวติดตั้งยังคงปฏิเสธการเขียนกุญแจเมื่อ filesystem ไม่ยอมจำกัด ACL ตามที่ร้องขอ
