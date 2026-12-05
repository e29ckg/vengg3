# 📅 ระบบบริหารจัดการเวรนอกเวลาทำการ (Overtime Shift Management System)

คู่มือติดตั้งและอัปเดต: [INSTALL_UPDATE.md](INSTALL_UPDATE.md)

เครื่องมือสำรองเข้ารหัสและซ้อมกู้คืนสำหรับ Windows: [deploy/backup/README.md](deploy/backup/README.md)

ระบบแอปพลิเคชันบนเว็บ (Web Application) สำหรับจัดการตารางเวรปฏิบัติราชการนอกเวลาทำการของหน่วยงาน ถูกออกแบบมาเพื่อลดความซ้ำซ้อนของการจัดเวร รองรับการจัดเวรแบบลากวาง (Drag & Drop) ระบบขอแลกเปลี่ยนเวรระหว่างเจ้าหน้าที่ การออกรายงานสำหรับการเงิน รวมถึงการแจ้งเตือนและการซิงค์ปฏิทินแบบอัตโนมัติ

---

## 🛠️ เทคโนโลยีที่ใช้งาน (Tech Stack)

**Frontend:**
* **Framework:** Vue.js 3 ทำงานร่วมกับ Vite
* **UI/Styling:** Bootstrap 5 (พร้อม Popper.js)
* **HTTP Client:** Axios
* **Alerts & Modals:** SweetAlert2
* **Export & Document:** `xlsx` (SheetJS) สำหรับออกรายงาน Excel และ `docxtemplater` สำหรับสร้างเอกสาร Word

**Backend:**
* **Language:** PHP (Native API / PDO)
* **Database:** MySQL / MariaDB
* **API Integration:** Google API PHP Client (สำหรับ Google Calendar) และ Telegram Bot API

---

## 🌟 ฟีเจอร์หลักของระบบ (Key Features)

### 1. 👥 สำหรับผู้ใช้งานทั่วไป (User)
* **ดูตารางเวร:** ดูตารางปฏิบัติงานของตนเองและภาพรวมรายเดือนได้อย่างชัดเจน
* **ระบบจัดการเวรของตนเอง:** สามารถขอยกเวร หรือขอสลับเวรกับเจ้าหน้าที่ท่านอื่นที่มีสิทธิ์ในหน้าที่เดียวกันได้
* **ประวัติการเปลี่ยนเวร:** ติดตามสถานะคำขอ (รออนุมัติ / อนุมัติแล้ว) 
* **พิมพ์ใบเปลี่ยนเวร (Word):** สามารถดาวน์โหลดและพิมพ์ใบขอสลับเวร (ไฟล์ `.docx`) ที่ระบบกรอกข้อมูลให้แบบอัตโนมัติ เพื่อนำไปเสนอผู้บังคับบัญชาลงนาม

### 2. 🛡️ สำหรับงานอำนวยการ / ผู้บริหาร
* **จัดการคำสั่งเวร:** ดูรายการการจัดเวรในแต่ละเดือนได้อย่างเป็นระเบียบ
* **อนุมัติเปลี่ยนเวร:** ตรวจสอบและกดอนุมัติการขอโอน/สลับเวรของเจ้าหน้าที่
* **ตรวจสอบเงื่อนไขความปลอดภัย:** ระบบจะช่วยตรวจสอบและแจ้งเตือนทันที หากจัดเวรหรือสลับเวรแล้วทำให้เจ้าหน้าที่มีการปฏิบัติงานติดต่อกันเกิน 24 ชั่วโมง

### 3. 💰 สำหรับงานการเงิน
* **รายงานการเงิน:** เรียกดูสรุปข้อมูลการขึ้นเวรของเจ้าหน้าที่ได้อย่างรวดเร็ว
* **Export to Excel:** ส่งออกข้อมูลเป็นไฟล์ Excel พร้อมจัดฟอร์แมตหัวตารางและส่วนท้าย (รวมยอดเงิน/พื้นที่เซ็นชื่อลายมือ) อย่างสวยงาม เพื่อนำไปประกอบการเบิกเจ่าย

### 4. ⚙️ สำหรับผู้ดูแลระบบ (Admin)
* **การจัดเวรแบบ Drag & Drop:** หน้าจอจัดเวรที่สามารถลากรายชื่อเจ้าหน้าที่ไปวางในปฏิทินได้อย่างอิสระ (พร้อม Fix แถบรายชื่อไม่ให้เลื่อนตามหน้าจอ)
* **ระบบจัดเวรอัตโนมัติ (Auto Assign):** ช่วยสุ่มและกระจายเวรให้กับผู้มีสิทธิ์อย่างเป็นธรรม
* **จัดการผู้ใช้งาน (User Management):** เพิ่ม/ลบ/แก้ไข ผู้ใช้งาน, กำหนดสิทธิ์การเข้าถึง (Role), และจัดลำดับความอาวุโส (Seniority)
* **การตั้งค่าหน่วยงาน:** อัปโหลดโลโก้หน่วยงาน ตั้งชื่อหน่วยงาน และระบุชื่อผู้บริหารลงในฟอร์ม
* **เชื่อมต่อ Google Calendar:** ส่งข้อมูลตารางเวรขึ้นไปแสดงบนปฏิทิน Google อัตโนมัติ (รองรับการแก้ไขเรียลไทม์เมื่อมีการสลับเวร)
* **เชื่อมต่อ Telegram Bot:** ตั้งค่าส่งข้อความแจ้งเตือนสถานะต่างๆ เข้ากลุ่ม Telegram

---

## ไฟล์ติดตั้ง Windows สำหรับ Apache + PHP + MySQL ปกติ

รองรับ **ตัวติดตั้งผ่านหน้าเว็บ** ที่ `/vengg3/install-native.php` ตรวจ PHP/extensions ตั้งฐานใหม่หรือเชื่อมฐานเดิม สร้างผู้ดูแล ตรวจ HTTP และล็อกตัวติดตั้งเมื่อเสร็จ ดู [วิธีคอนฟิก Apache/PHP/MySQL และติดตั้งผ่านเว็บ](README_WINDOWS_NATIVE_WEB.md)

สำหรับเครื่องที่ติดตั้ง Apache/PHP/MySQL แยกโดยไม่ใช้ XAMPP หรือ Docker ให้สร้าง ZIP ด้วย PowerShell 7: `pwsh -NoProfile -File .\deploy\build-native.ps1` จะได้ `dist\vengg3-native-windows.zip` ที่รวมหน้าเว็บ build แล้วและ PHP dependencies เครื่องปลายทางคัดลอกไฟล์ภายใน `payload` ไปยังโฟลเดอร์แอป ตั้งค่า Apache/PHP/MySQL แล้วเปิด `http://localhost/vengg3/install-native.php` เพื่อติดตั้งผ่านเว็บเป็นหลัก อ่าน [คู่มือติดตั้ง Apache + PHP + MySQL บน Windows](README_WINDOWS_NATIVE.md)

## ไฟล์ติดตั้ง Windows ด้วย Docker

สร้างชุดติดตั้งด้วย `powershell -NoProfile -ExecutionPolicy Bypass -File .\deploy\build-standalone.ps1` จะได้ `dist\vengg3-standalone-windows.zip` สำหรับแจก เครื่องปลายทางติดตั้ง Docker Desktop (Linux containers) แล้วแตก ZIP และเปิด `Install.cmd` เพื่อติดตั้งฐานข้อมูลและตั้งผู้ดูแลครั้งแรก ใช้ `Start.cmd` / `Stop.cmd` เพื่อเริ่มและหยุดระบบ อ่านรายละเอียดใน [คู่มือติดตั้ง Windows แบบไม่ใช้ XAMPP](README_WINDOWS_STANDALONE.md)

## การติดตั้งด้วย Docker

1. คัดลอก `.env.example` เป็น `.env` ที่ root แล้วตั้ง `DB_ROOT_PASSWORD` และ `DB_PASS` เป็นรหัสใหม่ที่คาดเดายาก (`DB_USER` เป็นบัญชีเฉพาะแอป)
2. รัน `docker compose up -d --build` ระบบจะนำเข้า `database.sql` ที่มีเฉพาะโครงสร้างและค่าเริ่มต้นเมื่อสร้าง volume ฐานข้อมูลใหม่
3. รอฐานข้อมูลพร้อม แล้วสร้างบัญชีผู้ดูแลครั้งแรกด้วยรหัสผ่าน 12–72 UTF-8 bytes ผ่าน environment ตามตัวอย่าง PowerShell ด้านล่าง สคริปต์จะปฏิเสธเมื่อมีบัญชี `role=9` อยู่แล้ว
4. เปิดเว็บที่ `http://localhost:8080` เข้าสู่ระบบด้วยชื่อ `admin` และรหัสที่ตั้งในข้อ 3 ส่วน `DB_USER` และ `DB_PASS` ใน `.env` ใช้เชื่อมฐานข้อมูลและเข้า phpMyAdmin ที่ `http://localhost:8081` เท่านั้น API สำหรับตรวจในเครื่องอยู่ที่ `http://localhost:89/?route=test` พอร์ตทั้งสาม bind เฉพาะ loopback

ตัวอย่างสร้างผู้ดูแลบน PowerShell โดยไม่ใส่รหัสลงประวัติคำสั่ง:

```powershell
$adminSecret = Read-Host 'รหัสผ่าน admin (12–72 UTF-8 bytes)' -AsSecureString
try {
    $env:ADMIN_PASSWORD = [System.Net.NetworkCredential]::new('', $adminSecret).Password
    docker compose exec -e ADMIN_PASSWORD backend php bin/create_admin.php
    if ($LASTEXITCODE -ne 0) { throw 'สร้างผู้ดูแลไม่สำเร็จ ตรวจผลลัพธ์ก่อนดำเนินการต่อ' }
} finally {
    Remove-Item Env:ADMIN_PASSWORD -ErrorAction SilentlyContinue
    $adminSecret.Dispose()
}
```

หากต้องการชื่ออื่น ให้ตั้งและส่ง `ADMIN_USERNAME` เพิ่มผ่าน `docker compose exec -e ADMIN_PASSWORD -e ADMIN_USERNAME ...` การเปิดใช้ผ่าน LAN/Internet ต้องตั้ง HTTPS และ trusted proxy ตาม [คู่มือ Session และ HTTPS](backend/SESSION_HTTPS.md); compose เริ่มต้นสำหรับใช้งานจากเครื่องเดียวผ่าน localhost

ข้อมูลถาวรอยู่ใน volumes `db_data`, `avatars`, `google_credentials`, `document_templates` และ `security_state` ต้องสำรองข้อมูลเหล่านี้ก่อนอัปเดต; การเปลี่ยน `database.sql` ไม่แก้ฐานเดิม และ `docker compose down -v` จะลบ volumes ของระบบ

## การติดตั้งแบบไม่ใช้ Docker

- Windows XAMPP: ใช้ [คู่มือ XAMPP](README_WINDOWS_XAMPP.md) ส่วน Apache/PHP/MySQL แยก: ใช้ [คู่มือ Native](README_WINDOWS_NATIVE_WEB.md) ซึ่งรวมข้อกำหนด PHP 8.2 ขึ้นไปและการตั้ง Apache
- `database.sql` ใช้เฉพาะสร้างฐานใหม่ เพราะมี `DROP TABLE` ฐานเดิมให้สำรองและใช้ migration ของรุ่นนั้น ตาม [ขั้นตอนอัปเดต](INSTALL_UPDATE.md)
- ตั้งค่าฐานผ่าน environment ของ PHP หรือ `backend/src/config/database.local.php` ตาม `database.example.php`; environment มีลำดับความสำคัญสูงกว่าไฟล์ local เก็บบัญชีเฉพาะแอปและไม่ commit ค่าลับ
- การติดตั้งจาก source ต้องรัน `composer install --no-dev --prefer-dist --no-interaction` ใน `backend/` ส่วน Native ZIP รวม dependencies มาแล้ว
- สร้างผู้ดูแลผ่านตัวติดตั้ง หรือใช้ตัวอย่างรับรหัสผ่านด้านบน โดยเปลี่ยนคำสั่ง Docker เป็น `php backend/bin/create_admin.php` จากราก repo (XAMPP ใช้ `C:\xampp\php\php.exe`)
- สำหรับพัฒนา Vue ใช้ Node.js 22.13 ขึ้นไป รัน `npm ci --prefix frontend` และ `npm --prefix frontend run dev` ค่า API เริ่มต้นคือ `/api/`; Vite proxy ไป `http://127.0.0.1/vengg3` ตาม `frontend/vite.config.js` หาก Apache ใช้พอร์ตอื่น ให้ตั้ง `VITE_DEV_PROXY_TARGET` ก่อนเริ่ม Vite และลบค่า `VITE_API_BASE_URL` เก่าที่ชี้ข้าม origin เพื่อให้ cookie session ผ่าน proxy เดียวกัน
- สำหรับใช้งานจริงที่ `/vengg3/` ใช้ build ที่มากับ Git หรือ build ด้วย `VITE_API_BASE_URL=/vengg3/api/` และ `--base=/vengg3/` ตาม [คู่มืออัปเดต](INSTALL_UPDATE.md) พร้อม HTTPS และ `.htaccess` ที่มากับโปรเจกต์

## Deploy บน XAMPP (Windows)

อ่าน [คู่มือติดตั้งและอัปเดต Windows + XAMPP](README_WINDOWS_XAMPP.md) สำหรับการติดตั้งใหม่, การใช้ฐานเดิม, คำสั่ง preflight/deploy, การตรวจ HTTP และการสำรองข้อมูล

ใช้หน้าเว็บ `http://localhost:<Apache-port>/vengg3/install.php` เมื่อนำโปรเจกต์ไว้ที่ `htdocs\vengg3` หรือใช้ `deploy-xampp.ps1` จาก PowerShell หน้าเว็บแสดงเช็กลิสต์แยกแต่ละโปรแกรม ส่วนขยาย PHP และฐานข้อมูล พร้อมสถานะผ่าน/ไม่ผ่านและคำแนะนำ ทั้งสองวิธีตรวจความพร้อมก่อนติดตั้งและแสดงความคืบหน้า 8 ขั้นตอน หน้าเว็บเปิดให้เริ่มติดตั้งจากเครื่อง XAMPP เองเท่านั้น

1. ติดตั้งและเปิด Apache กับ MySQL ใน XAMPP, ติดตั้ง Node.js 22.13 ขึ้นไปและ Composer; PHP ใน XAMPP ต้องเป็น 8.2 ขึ้นไปและเปิด `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip` รวมถึง Apache `mod_rewrite` และ `AllowOverride All` สำหรับ `htdocs`.
2. หากรายการฐานข้อมูลไม่ผ่าน กด **สร้าง/ตั้งค่าฐานข้อมูล** ในหน้าเว็บ เลือกสร้างใหม่ (ชื่อฐานข้อมูลและบัญชีแอปต้องยังไม่มี) หรือเชื่อมฐานข้อมูลเดิมที่นำเข้าโครงสร้างแล้ว กรอกบัญชีแอปและรหัสผ่านอย่างน้อย 12 ตัวอักษร โหมดสร้างใหม่ใช้บัญชีผู้ดูแล MySQL ชั่วคราวเพื่อสร้างฐานข้อมูล นำเข้า `database.sql` และสร้างบัญชีแอป ระบบบันทึกเฉพาะค่าบัญชีแอปลง `backend/src/config/database.local.php` ซึ่งถูก ignore จาก Git และจะไม่ล้างฐานข้อมูลเดิม
3. เปิดหน้า `http://localhost:<Apache-port>/vengg3/install.php` กดตรวจสอบความพร้อม แล้วกด **เริ่มติดตั้ง** เมื่อผ่านทุกข้อ หน้าจอจะแสดงขั้นตอนและผลลัพธ์จนเสร็จ หรือเปิด PowerShell ในโฟลเดอร์โปรเจกต์แล้วรัน `powershell -NoProfile -ExecutionPolicy Bypass -File .\deploy-xampp.ps1` (ถ้า XAMPP ไม่ได้อยู่ที่ `C:\xampp` ให้เพิ่ม `-XamppRoot 'D:\xampp'`)
4. สคริปต์จะติดตั้ง Composer dependencies, build Vue ด้วย base path `/vengg3/`, คัดลอกไฟล์ไป `htdocs\vengg3`, ตั้ง Apache rewrite แล้วตรวจหน้าเว็บ, JavaScript, API และการปิดกั้นไฟล์ภายใน

หน้าเว็บ: `http://localhost:<Apache-port>/vengg3/` · API: `http://localhost:<Apache-port>/vengg3/api?route=test` ตัวติดตั้งอ่านพอร์ตจาก `httpd.conf` ให้อัตโนมัติ (ดูพอร์ตจริงจาก `httpd.conf`; เครื่องที่ตั้ง HTTPS localhost ใช้ `https://localhost/vengg3/`)

เมนูตั้งค่าฐานข้อมูลจะสร้างผู้ใช้ `admin` สิทธิ์สูงสุด (`role=9`, สถานะเปิดใช้งาน) เมื่อยังไม่มีผู้ดูแล ให้ตั้งรหัสผ่าน 12–72 UTF-8 bytes ในฟอร์ม ระบบเก็บเฉพาะ password hash และคงบัญชีผู้ดูแลเดิมหากมีอยู่แล้ว สำหรับการติดตั้งผ่าน CLI ใช้ `backend/bin/create_admin.php` ตามขั้นตอนด้านบน หลังติดตั้งแล้ว ตั้ง HTTPS และปิดตัวติดตั้งตาม [คู่มืออัปเดต](INSTALL_UPDATE.md) พร้อมเก็บ `.htaccess` ที่มากับโปรเจกต์

## การตรวจสอบ

เมนู **ผู้ดูแลระบบ → เทมเพลดเอกสารเวร** (`/vengg3/admin/document-templates`) ใช้อัปโหลด Word `.docx` ไม่เกิน 2 MB สำหรับใบเปลี่ยนเวร รายงานเวรเริ่มต้น และรายงานเฉพาะประเภทเวรหลักแต่ละรายการ ดาวน์โหลดไฟล์ปัจจุบันเพื่อปรับรูปแบบและคงแท็กตัวแปรตามคำแนะนำในหน้าเว็บ เมื่อออกรายงานจะเลือกไฟล์เฉพาะเวรก่อน แล้วใช้รายงานเริ่มต้นถ้ายังไม่ได้กำหนดไฟล์ อัปโหลดเก็บใน `backend/storage/document-templates/` ซึ่งถูก ignore จาก Git; Docker ใช้ volume `document_templates` เพื่อเก็บไฟล์นี้ข้ามการสร้าง container ใหม่

ผู้ดูแล (`role=9`) ใช้เมนู **ผู้ดูแลระบบ → อัปเดตโปรแกรม** ที่ `/vengg3/admin/program-update` เพื่อตรวจและอัปเดตจาก GitHub `e29ckg/vengg3` สาขา `main` ได้บน XAMPP/Windows ที่ติดตั้งจาก Git ต้องมี Git และ Composer ใน PATH ของ Apache และ checkout ต้องอยู่บน main โดยไม่มีไฟล์ tracked ที่แก้ค้างไว้ ระบบเตรียม dependencies ก่อนอัปเดตแบบ fast-forward และคงไฟล์ตั้งค่าฐานข้อมูล/ไฟล์อัปโหลดที่ถูก ignore ไว้ การอัปเดตนี้ไม่รัน SQL หรือ migration ฐานข้อมูล หากประวัติ Git แตกแขนงต้องให้ผู้ดูแลจัดการด้วยตนเอง หากขั้นตอนหลังเปลี่ยนไฟล์ล้มเหลวและไม่มีการแก้ไฟล์ระหว่างทาง ระบบจะคืน commit และ dependencies เดิม

- PHP: `php -l` สำหรับไฟล์ใน `backend/` และ `vendor/bin/phpunit` หลัง `composer install`
- Frontend: `npm ci` และ `npm run build`
- Docker: `docker compose config` และ `docker compose build`

## ข้อควรทำกับข้อมูลเดิม

ก่อนนำข้อมูลเดิมไปใช้ ให้ตรวจและเปลี่ยน credentials ที่เคยเปิดเผยหรือใช้ซ้ำ รวมถึง session และ integration tokens และทดสอบ restore จากชุดสำรองที่เข้ารหัส

## รายงานความปลอดภัยและแผนพัฒนา

รายงานตรวจความปลอดภัยฉบับละเอียดและหลักฐานการกู้คืนเก็บไว้กับผู้ดูแลระบบ การอัปเดตชุดนี้ยกเลิกการใช้งาน token แบบเดิม ทุกคนต้องเข้าสู่ระบบใหม่ และ session ใหม่มีอายุ 8 ชั่วโมง เมื่อเปลี่ยนรหัสผ่านหรือแอดมินเปลี่ยนสิทธิ์/สถานะ บัญชีจะต้องเข้าสู่ระบบใหม่

รหัสผ่านใหม่ต้องอยู่ระหว่าง 12-72 bytes; หากตั้งค่า frontend แยก origin ให้กำหนด `CORS_ALLOWED_ORIGINS` เป็นรายการ origin ที่เชื่อถือได้ คั่นด้วย comma (ไม่ใส่ slash ท้าย URL) ค่าเริ่มต้นไม่อนุญาต CORS ข้าม origin; ให้ใช้ same-origin หรือกำหนด allowlist เองสำหรับ development ส่วน XAMPP `/vengg3/api` และ Docker frontend proxy ใช้ origin เดียวกัน

ตรวจ regression ด้วย `php backend/vendor/phpunit/phpunit/phpunit -c backend/phpunit.xml`, `npm --prefix frontend run test:security` และ `powershell -NoProfile -ExecutionPolicy Bypass -File backend/tests/integration/run-security-tests.ps1` (ชุด HTTP ใช้ MariaDB ทดสอบแยกพอร์ต 33307 และ PHP พอร์ต 18099 และล้าง fixture หลังทดสอบ) อย่ารัน `database.sql` ซ้ำบนฐานข้อมูลใช้งานจริง
