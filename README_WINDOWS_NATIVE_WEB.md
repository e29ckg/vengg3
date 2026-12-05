# คอนฟิก Apache/PHP/MySQL และติดตั้ง Vengg3 ผ่านหน้าเว็บ (วิธีหลัก)

การติดตั้ง อัปเดต cookie session v2 และ HTTPS: [คู่มือติดตั้งและปรับปรุง](INSTALL_UPDATE.md)

คู่มือนี้ใช้ Windows โดยลง Apache, PHP และ MySQL แยกกัน ใช้ `vengg3-native-windows.zip` ซึ่งรวมหน้าเว็บที่ build แล้วและ PHP dependencies เครื่องปลายทางไม่ต้องมี Node.js, Composer, XAMPP หรือ Docker ต้องตั้ง Apache ให้รัน PHP ได้ก่อน จึงเปิดหน้าติดตั้งผ่านเว็บได้

ตัวอย่างพาธ: Apache `C:\Apache24`, PHP `C:\PHP`, แอป `C:\Vengg3`, Apache service `Apache2.4`, MySQL service `MySQL80`, เว็บพอร์ต `80`, MySQL พอร์ต `3306` หากเครื่องใช้ชื่อหรือพาธอื่น ให้เปลี่ยนในตัวอย่างทั้งหมด

## 1. ตั้งค่า PHP

ใช้ PHP 8.2 ขึ้นไปแบบ **Thread Safe** ที่สถาปัตยกรรมตรงกับ Apache เช่น x64 พร้อม Visual C++ runtime ตามที่ PHP build นั้นกำหนด แตกไฟล์ไป `C:\PHP` และตรวจว่ามี `php8apache2_4.dll` คัดลอก `php.ini-production` เป็น `php.ini` แล้วแก้ค่าเดิม/เอาเครื่องหมาย `;` ออก อย่าใส่ซ้ำหลายบรรทัด:

```ini
extension_dir = "C:\PHP\ext"
extension=pdo_mysql
extension=curl
extension=mbstring
extension=fileinfo
extension=zip
extension=openssl

date.timezone = Asia/Bangkok
display_errors = Off
log_errors = On
upload_max_filesize = 3M
post_max_size = 4M
session.save_path = "C:\PHP\sessions"
session.use_strict_mode = 1
```

สร้างโฟลเดอร์ session และให้บัญชี Apache service เขียนได้ แล้วตรวจจาก PowerShell:

```powershell
New-Item -ItemType Directory -Path 'C:\PHP\sessions' -Force
& 'C:\PHP\php.exe' -c 'C:\PHP\php.ini' --ini
& 'C:\PHP\php.exe' -c 'C:\PHP\php.ini' -m
```

ต้องมี `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip`, `openssl` ในรายการ หาก PHP แจ้งโหลด DLL ไม่ได้ ให้ตรวจ `extension_dir`, runtime และสถาปัตยกรรมให้ตรงกัน หน้าเว็บติดตั้งจะแสดง `php.ini` ที่ Apache ใช้อยู่ให้ตรวจอีกครั้ง อ้างอิง [PHP กับ Apache บน Windows](https://www.php.net/manual/en/install.windows.apache2.php) และ [วิธีเลือก php.ini](https://www.php.net/manual/en/configuration.file.php)

## 2. ตั้งค่า MySQL

ติดตั้ง MySQL 8 ด้วยตัวติดตั้งของ MySQL แล้วตั้งค่า Windows service, รหัสผู้ดูแล `root` และพอร์ต `3306` ให้เรียบร้อย หากมี MySQL และข้อมูลเดิมอยู่แล้ว ให้ใช้ service/data directory เดิม ห้าม initialize data directory ซ้ำ

หากแอปกับฐานข้อมูลอยู่เครื่องเดียวกัน ให้แก้ส่วน `[mysqld]` ใน `my.ini` ที่ service ใช้ โดยแก้ค่าเดิม ไม่เพิ่มหัวข้อหรือค่าซ้ำ:

```ini
[mysqld]
port=3306
bind-address=127.0.0.1
character-set-server=utf8mb4
```

เปิด PowerShell แบบ Administrator แล้วตรวจ/เปิด service (เปลี่ยน `MySQL80` ให้ตรงกับเครื่อง):

```powershell
Get-Service -Name 'MySQL80'
# ใช้ Start-Service เมื่อยังหยุดอยู่ หรือ Restart-Service หลังแก้ my.ini
Start-Service -Name 'MySQL80'
Test-NetConnection 127.0.0.1 -Port 3306
```

หากมี MySQL client ให้ทดสอบบัญชีโดยรับรหัสผ่านจาก prompt:

```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root -p
```

ไม่ต้องสร้างฐานหรือนำเข้า `database.sql` เองเมื่อจะเลือก **สร้างใหม่** ในหน้าเว็บ ตัวติดตั้งจะสร้างฐานและบัญชีแอปแยกจาก root ให้ อ้างอิง [ติดตั้ง MySQL บน Windows](https://dev.mysql.com/doc/refman/8.0/en/windows-installation.html) และ [MySQL Windows service](https://dev.mysql.com/doc/refman/8.0/en/windows-start-service.html)

## 3. วางไฟล์แอป

แตก ZIP ไปพาธสั้น เช่น `C:\V3Setup` แล้วคัดลอก **ไฟล์และโฟลเดอร์ทั้งหมดภายใน `vengg3-native\payload`** ไป `C:\Vengg3` รวมไฟล์ซ่อน `.htaccess` ด้วย ต้องได้:

```text
C:\Vengg3\
  .htaccess
  index.html
  install-native.php
  database.sql
  assets\
  backend\vendor\autoload.php
  deploy\setup-database.php
  deploy\native\web-checks.php
```

อย่าชี้ Alias ไปที่โฟลเดอร์ ZIP ชั้นนอกหรือ `backend` ให้ชี้ไปยัง `C:\Vengg3` ที่มี `index.html` และ `install-native.php` อยู่คู่กัน หาก ZIP ไม่มี `install-native.php` ให้ใช้ชุดล่าสุดที่รองรับติดตั้งผ่านเว็บ

บัญชีที่รัน Apache service ต้องอ่านแอปและเขียน `backend\src\config`, `backend\storage`, `backend\public\uploads` ได้ สร้างโฟลเดอร์ `backend\storage` หากยังไม่มี แล้วกำหนด NTFS permission เฉพาะบัญชี service ผ่าน Properties → Security ไม่ต้องให้ Everyone เขียนโฟลเดอร์แอป ตรวจบัญชี service ได้ด้วย:

```powershell
Get-CimInstance Win32_Service -Filter "Name='Apache2.4'" | Select-Object Name, StartName, PathName
```

## 4. ตั้งค่า Apache ให้รัน PHP และเปิดแอป

สำรอง `C:\Apache24\conf\httpd.conf` ก่อนแก้ ตั้ง `ServerRoot`, `Listen` และ `ServerName` ให้ตรงกับเครื่อง และเปิด `mod_rewrite` โดยแก้บรรทัดเดิม:

```apache
ServerRoot "C:/Apache24"
Listen 80
ServerName localhost:80
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
```

ให้ modules มาตรฐานของ Apache ได้แก่ alias, dir, authz_core และ authz_host เปิดใช้งานด้วย จากนั้นสร้าง `C:\Apache24\conf\extra\vengg3.conf`:

```apache
# ถ้า httpd.conf โหลด php_module และตั้ง PHPIniDir อยู่แล้ว ไม่ใส่สองบรรทัดนี้ซ้ำ
LoadModule php_module "C:/PHP/php8apache2_4.dll"
PHPIniDir "C:/PHP"

Alias /vengg3 "C:/Vengg3"
<Directory "C:/Vengg3">
    Options +FollowSymLinks -Indexes
    AllowOverride All
    Require local
    <Files "install-native.php">
        SetHandler application/x-httpd-php
    </Files>
</Directory>
<Directory "C:/Vengg3/backend/public">
    <FilesMatch "\.php$">
        SetHandler application/x-httpd-php
    </FilesMatch>
</Directory>
```

เพิ่มบรรทัดนี้ท้าย `httpd.conf` เพียงครั้งเดียว หากมี `Include` แบบ wildcard ที่โหลดไฟล์นี้อยู่แล้ว ไม่ต้องเพิ่มซ้ำ:

```apache
Include "C:/Apache24/conf/extra/vengg3.conf"
```

ตรวจ syntax ก่อนเริ่ม/รีสตาร์ต จาก PowerShell แบบ Administrator:

```powershell
& 'C:\Apache24\bin\httpd.exe' -t
& 'C:\Apache24\bin\httpd.exe' -M
# เฉพาะ Apache ใหม่ที่ยังไม่ลงทะเบียน service:
& 'C:\Apache24\bin\httpd.exe' -k install -n Apache2.4
# เมื่อมี service แล้ว เลือก Start-Service หรือ Restart-Service ตามสถานะ:
Start-Service -Name 'Apache2.4'
```

`-t` ต้องได้ `Syntax OK`, `-M` ต้องพบ `rewrite_module` และ `php_module` ถ้ามี service อยู่แล้วอย่าลงทะเบียนซ้ำ หลังแก้ config ของ service ที่ทำงานอยู่ ใช้ `Restart-Service -Name Apache2.4` แทน Start-Service หากใช้พอร์ตอื่น เช่น 8090 ให้แก้ `Listen`/`ServerName` และใช้ URL ที่มีพอร์ตนั้นทั้งหมด อ้างอิง [Apache บน Windows](https://httpd.apache.org/docs/2.4/platform/windows.html)

## 5. ติดตั้งผ่านหน้าเว็บ

เปิดจากเบราว์เซอร์ **บนเครื่องเซิร์ฟเวอร์** ที่ `http://localhost/vengg3/install-native.php`:

1. กด **ตรวจความพร้อม** แก้รายการที่ไม่ผ่านตามคำแนะนำ ตรวจว่า `php.ini` ที่หน้าเว็บแสดงเป็นไฟล์ที่แก้ไว้
2. เลือก **สร้างฐานข้อมูลและบัญชีแอปใหม่** กรอกชื่อฐาน/บัญชีที่ยังไม่มี รหัสบัญชีแอปอย่างน้อย 12 bytes รหัส `admin` 12–72 UTF-8 bytes พร้อมยืนยัน และบัญชีผู้ดูแล MySQL สำหรับสร้างฐาน กด **ตั้งค่าฐานข้อมูล**
3. หากกู้คืนฐานเดิมพร้อมโครงสร้างแล้ว ให้เลือก **เชื่อมฐานเดิม** และกรอกบัญชีแอปที่เข้าฐานนั้นได้ ไม่ต้องกรอกรหัส root ระบบไม่รัน SQL ตั้งต้นและคงผู้ดูแลเดิม หากยังไม่มีผู้ดูแลให้ตั้งรหัสใหม่
4. กด **ตรวจ HTTP** ให้หน้าเว็บ JavaScript API และการปิดกั้นไฟล์ภายในผ่านทุกข้อ
5. กด **เสร็จสิ้นและปิดตัวติดตั้ง** แล้วเข้าสู่ระบบด้วย `admin` และรหัสที่ตั้งไว้ หรือบัญชีเดิมหากใช้ฐานที่มีผู้ดูแลอยู่แล้ว

รหัส root ไม่ถูกเก็บลงไฟล์ รหัสแอดมินเว็บเก็บเป็น hash ส่วนรหัสบัญชีแอปเก็บใน `backend\src\config\database.local.php` ที่เว็บปิดกั้นและ Git ignore หากมีไฟล์นี้อยู่แล้ว หน้าเว็บจะไม่เขียนทับและให้ตรวจฐานเดิมแทน

เมื่อเสร็จ ระบบบันทึก `backend\storage\install\installed.lock` และปิดหน้าติดตั้งด้วย HTTP 410 การอัปเดตต้องคงไฟล์นี้และข้อมูลเดิมไว้ ตัวติดตั้งไม่รัน database migrations หากสร้างใหม่ล้มเหลวกลางทาง อาจมีฐาน/บัญชีถูกสร้างบางส่วน ให้ตรวจ MySQL ก่อนลองใหม่ ระบบไม่ลบทิ้งอัตโนมัติ

## แก้ปัญหาที่พบบ่อย

| อาการ | ตรวจและแก้ |
|---|---|
| เบราว์เซอร์ดาวน์โหลด PHP หรือเห็นโค้ด | PHP handler ไม่ทำงาน ตรวจ LoadModule, PHPIniDir และ `<Files "install-native.php">` แล้วรีสตาร์ต Apache |
| Apache เริ่มไม่ได้ | รัน `httpd.exe -t`, ตรวจพาธ DLL/runtime/x64 และบรรทัด LoadModule/Include ที่ซ้ำ ดู `C:\Apache24\logs\error.log` |
| หน้า install กลายเป็นหน้า Vue หรือ 404 | ตรวจว่า Alias ชี้ไป payload จริง มี install-native.php และ .htaccess รุ่นใหม่ และ AllowOverride All |
| เว็บพอร์ต 80 เปิดไม่ได้ | ตรวจ Listen, service และโปรแกรมอื่นที่จับพอร์ต เปลี่ยนพอร์ตใน config และ URL ให้ตรงกัน |
| extension ผ่านใน CLI แต่ไม่ผ่านหน้าเว็บ | ตรวจ php.ini ที่หน้าเว็บแสดงและ PHP module ที่ Apache โหลด ไม่ใช่ดูเฉพาะ CLI |
| เปิด PHP session ไม่ได้ | สร้าง session.save_path ตาม php.ini และให้บัญชี Apache service เขียนโฟลเดอร์นั้นได้ |
| สร้างฐานไม่ได้ | ตรวจ service/พอร์ต MySQL, รหัส root และชื่อฐาน/บัญชีที่อาจถูกสร้างค้างไว้ |
| เชื่อมฐานเดิมไม่ได้ | ตรวจฐานและตาราง user บัญชีแอป/รหัส/พอร์ต และผู้ดูแล role 9 ที่เปิดใช้งาน |
| ไฟล์ส่วนตัว HTTP ไม่ใช่ 403 | ตรวจ mod_rewrite, .htaccess และ AllowOverride ห้ามกดเสร็จสิ้นจนแก้ผ่าน |
| เขียนค่าหรือไฟล์สถานะไม่ได้ | ตรวจ NTFS permissions ของบัญชี Apache service ใน config/storage/uploads |

config HTTP ตัวอย่างใช้เริ่มติดตั้งเฉพาะเครื่องนี้ (`Require local`) ก่อนใช้งานจริงให้ตั้ง HTTPS, certificate ที่ browser เชื่อถือ และ `APP_PUBLIC_ORIGIN` ตาม [คู่มือ Session และ HTTPS](backend/SESSION_HTTPS.md) โดยปรับ VirtualHost/พาธให้ตรงกับ Apache แยก; helper `enable-local-https.ps1` ในคู่มือกลางใช้กับ XAMPP หากจะให้ใช้ใน LAN ต้องปรับชื่อเซิร์ฟเวอร์และ access control ด้วย หน้าติดตั้งยังบังคับ localhost ใน PHP เสมอ ไม่อ่าน X-Forwarded-For เพื่ออนุญาตติดตั้ง
