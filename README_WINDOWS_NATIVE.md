# ติดตั้งด้วย Apache + PHP + MySQL แยกบน Windows

**ติดตั้งผ่านหน้าเว็บ:** ดู [คู่มือคอนฟิก Apache/PHP/MySQL และ Web Installer](README_WINDOWS_NATIVE_WEB.md) สำหรับตัวอย่าง `php.ini`, `httpd.conf`, MySQL และขั้นตอนเปิด `http://localhost/vengg3/install-native.php` วิธีนี้คัดลอกไฟล์ใน `payload` ไปยังแอปแล้วตั้งฐานข้อมูลผ่านเบราว์เซอร์ได้ โดยไม่ต้องรัน `Install-Native.cmd`

ใช้ชุด `vengg3-native-windows.zip` สำหรับ Apache, PHP และ MySQL ที่ติดตั้งตามปกติ ชุดนี้รวม frontend ที่ build แล้วและ PHP dependencies ไว้พร้อม เครื่องปลายทางไม่ต้องมี XAMPP, Docker, Node.js หรือ Composer ตัว ZIP ติดตั้งแอปและกำหนดค่า Apache แต่ไม่ได้รวมตัวติดตั้งหรือดาวน์โหลด Apache/PHP/MySQL ให้

## 1. เตรียมเครื่องปลายทาง

- ติดตั้ง Apache HTTP Server 2.4 เป็น Windows service เช่น `Apache2.4` ไว้ที่ `C:\Apache24` และตรวจให้ `httpd.exe -t` ผ่าน ตั้ง `Listen 80` หรือพอร์ตที่ต้องการและเปิด `mod_rewrite` ใน `httpd.conf`
- ติดตั้ง PHP 8.2 ขึ้นไปแบบ **Thread Safe** ที่สถาปัตยกรรมตรงกับ Apache เช่น x64 ไว้ที่ `C:\PHP` ต้องมี `php8apache2_4.dll` และ Visual C++ runtime ตามที่ PHP build นั้นกำหนด ใช้ `php.ini` ในโฟลเดอร์ PHP เปิด `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip` และตั้ง `date.timezone = Asia/Bangkok` ตรวจด้วย `C:\PHP\php.exe --ini` และ `C:\PHP\php.exe -m`
- ติดตั้ง MySQL 8 เป็น service แล้วเปิดใช้งาน เช่นพอร์ต `3306` บน `127.0.0.1` เตรียมบัญชีผู้ดูแล MySQL เพื่อสร้างฐานใหม่ ตัวติดตั้งใช้ PDO จึงไม่ต้องระบุพาธ `mysql.exe`
- หาก Apache โหลด `php_module` อยู่แล้ว ต้องกำหนดให้โมดูลนั้นใช้ PHP และ `php.ini` ชุดเดียวกับ `-PhpRoot` ตัวติดตั้งไม่เปลี่ยนโมดูล PHP ที่ผู้ดูแลตั้งไว้เดิม และไม่รองรับการตั้ง FastCGI อัตโนมัติ

สำหรับ PHP ที่เพิ่งแตก ZIP ให้คัดลอก `php.ini-production` เป็น `php.ini` ตั้ง `extension_dir = "C:\PHP\ext"` และเปิด extensions ข้างต้นก่อนตรวจความพร้อม ส่วน Apache ที่ยังไม่ได้ลงทะเบียน service สามารถใช้ `C:\Apache24\bin\httpd.exe -k install -n Apache2.4` จาก PowerShell แบบ Administrator หลังตรวจ `ServerRoot` และ `httpd.conf` ให้ตรงกับพาธจริงแล้ว

## 2. สร้าง ZIP บนเครื่องพัฒนา

เครื่องสร้างต้องมี PowerShell 7, Git, PHP, Composer, Node.js 22.13 ขึ้นไป และ npm ใน PATH พร้อมอินเทอร์เน็ต ใช้ PowerShell 7 เพื่อรองรับพาธยาวของไลบรารี Google API (เครื่องปลายทางใช้ Windows PowerShell 5.1 ได้) รัน:

```powershell
pwsh -NoProfile -File .\deploy\build-native.ps1
```

ได้ `dist\vengg3-native-windows.zip` และ `.sha256` ใช้ `-Force` เมื่อต้องการสร้างทับ ตัวสร้าง build ในโฟลเดอร์ชั่วคราวแยกจาก source และคัดเลือกเฉพาะโค้ดที่จำเป็น ไม่รวมค่าฐานข้อมูลเฉพาะเครื่อง รหัสผ่าน Google credentials ฐานข้อมูลจริง หรือไฟล์อัปโหลด ตัวสร้างติดตั้ง Composer แบบ `--no-dev`; เครื่องปลายทางต้องใช้ PHP ที่ผ่านการตรวจ platform ของ dependencies ที่บรรจุมา

## 3. ติดตั้งแอป

แตก ZIP ไปยังพาธสั้น เช่น `C:\V3Setup` (หลีกเลี่ยงโฟลเดอร์ซ้อนลึก เพราะ Google API มีชื่อไฟล์ยาว) แล้วเปิด PowerShell **Run as administrator** จากโฟลเดอร์ `vengg3-native` ที่แตกได้:

```powershell
.\Install-Native.cmd -ApacheRoot 'C:\Apache24' -PhpRoot 'C:\PHP' -TargetDirectory 'C:\Vengg3' -ApacheServiceName 'Apache2.4' -Port 80
```

หรือคลิกขวา `Install-Native.cmd` แล้ว Run as administrator เพื่อใช้พาธค่าเริ่มต้น เลือกโฟลเดอร์แอปเฉพาะที่แยกจากโฟลเดอร์ ZIP ที่แตกไว้ ตัวติดตั้งจะ:

1. ตรวจ PHP/extensions/dependencies, Apache configuration/mod_rewrite และการเปิดพอร์ต MySQL
2. คัดลอกแอปไป `C:\Vengg3` โดยคงค่าฐานข้อมูลและไฟล์ของผู้ใช้เดิม
3. ถ้ายังไม่มีค่าฐานข้อมูล ให้กรอกรหัสบัญชีแอป รหัส `admin` และบัญชีผู้ดูแล MySQL ผ่าน prompt รหัสไม่แสดงบนจอและไม่ส่งเป็น command arguments สร้างเฉพาะฐานและบัญชีแอปชื่อใหม่; ไม่สร้างทับฐานเดิม รหัสแอปฐานข้อมูลอย่างน้อย 12 ตัวอักษร รหัสผู้ดูแลเว็บ 12–72 UTF-8 bytes
4. สำรอง `httpd.conf` และ include เดิม แล้วสร้าง `conf\extra\vengg3.conf` พร้อม Alias `/vengg3`, PHP handler และการอนุญาตเฉพาะเครื่องนี้ เพิ่ม Include ลง `httpd.conf`; หากตรวจ syntax ไม่ผ่านจะคืนไฟล์ config เดิมให้
5. รีสตาร์ต Apache service ตามชื่อที่ระบุ แล้วตรวจหน้าเว็บ JavaScript API และการปิดกั้นไฟล์ภายใน ก่อนเปิด `http://localhost/vengg3/` เข้าด้วย `admin` และรหัสที่ตั้ง

ใช้ `-PreflightOnly` เพื่อตรวจโดยไม่คัดลอกแอป ไม่ตั้งฐาน และไม่เปลี่ยน Apache ใช้ `-NoBrowser` เพื่อไม่เปิดเบราว์เซอร์ `-Port` ใช้ตรวจ URL เท่านั้น ต้องตรงกับ `Listen` ของ Apache และไม่ได้เปลี่ยนพอร์ต Apache ให้อัตโนมัติ

ถ้าต้องการชื่อฐาน/บัญชีหรือพอร์ต MySQL อื่น เพิ่ม `-DatabaseName vengg_new -DatabaseUser vengg_app_new -DatabasePort 3307` การสร้างฐานล้มเหลวกลางทางอาจเหลือฐานหรือบัญชีบางส่วน ให้ตรวจ MySQL ก่อนรันซ้ำ ตัวติดตั้งไม่ลบสิ่งเหล่านี้อัตโนมัติ

## 4. เชื่อมฐานเดิมและอัปเดต

หากกู้คืนฐานและโครงสร้างไว้แล้ว ให้เพิ่ม `-DatabaseMode connect` พร้อมชื่อฐาน/บัญชีแอปเดิม ระบบจะตรวจการเชื่อมต่อและสร้างผู้ดูแลเฉพาะเมื่อยังไม่มี ไม่รัน SQL ตั้งต้นบนฐานเดิม

เมื่อติดตั้งแล้วจะเก็บเฉพาะบัญชีแอปใน `backend\src\config\database.local.php` หากไฟล์นี้มีอยู่จะตรวจฐานและผู้ดูแลที่เปิดใช้งานโดยคงค่าทั้งหมดไว้ การอัปเดตทำโดยสำรองฐานและไฟล์ประกอบก่อน แตก ZIP รุ่นใหม่ลงอีกโฟลเดอร์ แล้วรันติดตั้งไปยัง `TargetDirectory` เดิม สคริปต์ไม่ลบไฟล์เดิมและไม่รัน database migrations ให้

Apache service ต้องอ่านไฟล์แอปและเขียน `backend\public\uploads`, `backend\storage` และ `backend\src\Config` ได้ หากใช้บัญชี service เฉพาะ ให้ผู้ดูแลกำหนด NTFS permissions ให้บัญชีนั้น โดยไม่เปิดสิทธิ์เขียนให้ผู้ใช้ทุกคน เว็บเริ่มต้นอนุญาตเฉพาะเครื่องนี้ (`Require local`); การเปิดให้ใช้ใน LAN ต้องปรับ access control และ HTTPS ตามการใช้งาน

## 5. งานแจ้งเตือนและการดูแล

ตั้ง Telegram ในเว็บ แล้วลงทะเบียนงานแจ้งเตือนจาก PowerShell แบบ Administrator:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\deploy\register-telegram-task.ps1 -PhpPath 'C:\PHP\php.exe' -AppRoot 'C:\Vengg3' -Enable
```

งานใช้ `NETWORK SERVICE` จึงต้องอ่านแอปและค่าฐานข้อมูล เชื่อม MySQL และเข้าถึง Telegram ได้ ตัวติดตั้งไม่ลงทะเบียนงานหรือส่งข้อความอัตโนมัติ

สำรอง MySQL dump, `database.local.php`, `backend\public\uploads`, `backend\storage\document-templates`, Google credentials และ Apache config ก่อนอัปเดต ทดสอบกู้คืนแยกจากเครื่องจริง ตรวจ error log ของ Apache หากรีสตาร์ตหรือ HTTP ไม่ผ่าน ชุดนี้ใช้บริการ Apache/MySQL ตามปกติ จัดการเริ่ม/หยุดด้วย Windows Services และไม่ได้ใช้ `Start.cmd`/`Stop.cmd` ของชุด Docker
