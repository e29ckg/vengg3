# ติดตั้งด้วย Apache + PHP + MySQL แยกบน Windows

การอัปเดตชุดความปลอดภัย 3.0.4 และ cookie session v2: [คู่มือติดตั้งและปรับปรุง](INSTALL_UPDATE.md)

ใช้ **การติดตั้งผ่านหน้าเว็บเป็นวิธีหลัก** ตาม [คู่มือคอนฟิก Apache/PHP/MySQL และ Web Installer](README_WINDOWS_NATIVE_WEB.md) ชุด `vengg3-native-windows.zip` รวม frontend ที่ build แล้วและ PHP dependencies เครื่องปลายทางไม่ต้องมี XAMPP, Docker, Node.js หรือ Composer

## 1. สร้าง ZIP บนเครื่องพัฒนา

เครื่องสร้างต้องมี PowerShell 7, Git, PHP, Composer, Node.js 22.13 ขึ้นไป และ npm ใน PATH พร้อมอินเทอร์เน็ต รัน:

```powershell
pwsh -NoProfile -File .\deploy\build-native.ps1
```

ได้ `dist\vengg3-native-windows.zip` และ `.sha256` ใช้ `-Force` เมื่อต้องการสร้างทับ ตัวสร้าง build ในโฟลเดอร์ชั่วคราวแยกจาก source ไม่รวมค่าฐานข้อมูลเฉพาะเครื่อง รหัสผ่าน Google credentials ฐานข้อมูลจริง หรือไฟล์อัปโหลด และติดตั้ง Composer แบบ `--no-dev`

## 2. ติดตั้งผ่านเว็บ

1. เตรียม Apache 2.4, PHP 8.2 ขึ้นไปแบบ Thread Safe และ MySQL 8 ตาม [คู่มือฉบับเต็ม](README_WINDOWS_NATIVE_WEB.md)
2. แตก ZIP ไปพาธสั้น เช่น `C:\V3Setup` แล้วคัดลอกไฟล์และโฟลเดอร์ทั้งหมดภายใน `vengg3-native\payload` ไป `C:\Vengg3` รวม `.htaccess`
3. ตั้งค่า PHP/extensions, สิทธิ์บัญชี Apache service และ Apache Alias `/vengg3` ให้ชี้ไป `C:\Vengg3` ตามคู่มือ แล้วตรวจ syntax และรีสตาร์ต Apache
4. เปิด `http://localhost/vengg3/install-native.php` จากเครื่องเซิร์ฟเวอร์ กดตรวจความพร้อม แล้วเลือกสร้างฐานใหม่หรือเชื่อมฐานเดิม
5. ตรวจ HTTP ให้ผ่านทุกข้อ แล้วกด **เสร็จสิ้นและปิดตัวติดตั้ง** เพื่อเข้าสู่ระบบ

ตัวติดตั้งจะเก็บบัญชีฐานข้อมูลแอปใน `backend\src\config\database.local.php` และปิดหน้าติดตั้งด้วย `backend\storage\install\installed.lock` เมื่อเสร็จ ไม่เก็บรหัส root ลงไฟล์ หากมีค่าฐานข้อมูลอยู่แล้วจะตรวจฐานเดิมโดยไม่เขียนทับ

## 3. อัปเดตและดูแล

สำรอง MySQL dump, `database.local.php`, `backend\public\uploads`, `backend\storage`, Google credentials และ Apache config ก่อนอัปเดต ทดสอบกู้คืนแยกจากเครื่องจริง

คัดลอกไฟล์รุ่นใหม่จาก `payload` ไปยังโฟลเดอร์แอปเดิม โดยคงค่าฐานข้อมูล ไฟล์ผู้ใช้ และ `installed.lock` ไว้ ตัวติดตั้งไม่รัน database migrations ให้

เว็บเริ่มต้นอนุญาตเฉพาะเครื่องนี้ (`Require local`) การเปิดให้ใช้ใน LAN ต้องปรับ access control และ HTTPS ตามการใช้งาน ดูขั้นตอนตั้งค่าและแก้ปัญหาใน [คู่มือติดตั้งผ่านเว็บ](README_WINDOWS_NATIVE_WEB.md)

หากต้องการเปิดงานแจ้งเตือน Telegram ให้ตั้งค่าในเว็บก่อน แล้วลงทะเบียนงานจาก PowerShell แบบ Administrator (เปลี่ยนพาธให้ตรงกับเครื่อง):

```powershell
powershell -NoProfile -File .\deploy\register-telegram-task.ps1 -PhpPath 'C:\PHP\php.exe' -AppRoot 'C:\Vengg3' -Enable
```

งานใช้ `NETWORK SERVICE` จึงต้องอ่านแอปและค่าฐานข้อมูล เชื่อม MySQL และเข้าถึง Telegram ได้
