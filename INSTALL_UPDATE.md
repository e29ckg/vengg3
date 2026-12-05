# วิธีติดตั้งและปรับปรุง Vengg3

คู่มือนี้ใช้กับชุดที่ยืนยันตัวตนด้วย cookie session v2 และ CSRF ข้อมูลผู้ใช้และฐานเดิมไม่ต้องเปลี่ยน schema สำหรับชุดความปลอดภัยนี้ ต้องอัปเดต frontend และ backend พร้อมกัน แล้วให้ผู้ใช้เข้าสู่ระบบใหม่ เพราะ Bearer token และ session v1 เดิมใช้ต่อไม่ได้

## เลือกวิธีติดตั้ง

| สภาพแวดล้อม | คู่มือและสิ่งที่ต้องมี |
| --- | --- |
| Windows XAMPP | [คู่มือ XAMPP](README_WINDOWS_XAMPP.md), Apache/PHP 8.2 ขึ้นไป, MySQL/MariaDB และ Composer; Node.js 22.13 ขึ้นไปเมื่อ build หรือใช้ deploy script |
| Apache และ PHP แยกบน Windows | [Native ZIP และติดตั้งผ่านเว็บ](README_WINDOWS_NATIVE_WEB.md); ZIP รวม vendor และ frontend ที่ build แล้ว |
| Windows Docker Desktop | [Standalone ZIP](README_WINDOWS_STANDALONE.md); Docker Linux containers และ Compose v2 |

ตัวอย่าง HTTPS สำหรับใช้งานเฉพาะเครื่องคือ **https://localhost/vengg3/** ต้องตั้ง certificate และความเชื่อถือบนเครื่องปลายทางตามขั้นตอนด้านล่างก่อน จึงจะเข้าได้โดยไม่มีคำเตือน ตัวติดตั้งไม่ได้ตั้ง HTTPS ให้อัตโนมัติ หากจะเปิด LAN/Internet ต้องใช้ชื่อจริง certificate ที่ผู้ใช้เชื่อถือ และ access control ของเครื่องปลายทาง

## ติดตั้งใหม่บน XAMPP ด้วย Git

1. เปิด Apache และ MySQL ตรวจ `php -v`, `php -m` และ `httpd.exe -t` ต้องมี `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip`, `openssl` เปิด `mod_rewrite`, `mod_headers`, `mod_ssl`, `mod_env`, `mod_setenvif` และ `AllowOverride All` สำหรับโปรเจกต์
2. โฟลเดอร์ปลายทางต้องเป็นโฟลเดอร์ใหม่ หากมีระบบหรือข้อมูลเดิมให้ใช้หัวข้ออัปเดตแทน:

   ```powershell
   git clone --branch main https://github.com/e29ckg/vengg3.git C:\xampp\htdocs\vengg3
   cd C:\xampp\htdocs\vengg3
   composer install --working-dir=backend --no-dev --no-interaction --prefer-dist --no-scripts --no-plugins
   ```

   Git มี `index.html` และ `assets/` สำหรับ `/vengg3/` แล้ว จึงเปิดเว็บได้โดยไม่ต้อง build frontend ซ้ำ การใช้ `deploy-xampp.ps1` หรืองานพัฒนายังต้องมี Node.js/npm
3. เปิด `http://localhost/vengg3/install.php` จากเบราว์เซอร์บนเซิร์ฟเวอร์ ตรวจความพร้อม เลือก **สร้างฐานใหม่** เฉพาะฐานว่างและตั้งรหัส admin 12–72 UTF-8 bytes ระบบจะสร้างค่าฐานข้อมูลและบัญชีแอป โดยไม่เก็บรหัสผู้ดูแล MySQL ไว้ใน Git ขั้นตอนนี้อาจเรียก build และ Composer จึงต้องมีเครื่องมือที่ตัวติดตั้งระบุ
4. หากมีฐานอยู่แล้ว เลือก **เชื่อมฐานเดิม** และตรวจบัญชีผู้ดูแลเดิม ห้าม import `database.sql` ทับฐานเดิม เพราะมีคำสั่ง DROP TABLE รายละเอียดกรณีติดตั้งผ่าน CLI อยู่ใน [คู่มือ XAMPP](README_WINDOWS_XAMPP.md)
5. ตั้ง HTTPS ตามหัวข้อถัดไป ตรวจไฟล์ส่วนตัวว่าเปิดผ่านเว็บไม่ได้ และปิดตัวติดตั้งตามขั้นตอนในหน้าเว็บก่อนให้ผู้ใช้เข้าใช้งาน

`database.local.php`, `.env`, credentials, token, SQL dump และไฟล์สำรองเป็นข้อมูลเฉพาะเครื่อง ไม่อยู่ใน GitHub อย่าแก้ค่า root ให้เป็นบัญชี runtime ของแอป

## เปิด HTTPS localhost

### ใช้ certificate ที่มีอยู่

Certificate ต้องยังไม่หมดอายุและมี SAN ของ `localhost` สำหรับ URL ที่ใช้จริง เช่น `127.0.0.1` และ `::1` ด้วย คู่มือ helper นี้ใช้กับ XAMPP และกำหนด `/vengg3/` กับ origin `https://localhost`:

```powershell
cd C:\xampp\htdocs\vengg3
powershell -NoProfile -ExecutionPolicy Bypass -File deploy/enable-local-https.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File deploy/enable-local-https.ps1 -Apply -TrustCertificate
C:\xampp\apache\bin\httpd.exe -t
```

คำสั่งแรกแสดง configuration โดยไม่แก้เครื่อง คำสั่งที่มี Apply สำรอง Apache config และเพิ่มไฟล์ `apache/conf/extra/vengg3-local-https.conf` ตัวเลือก TrustCertificate นำเข้า certificate localhost เดิมเฉพาะ CurrentUser Root; เจ้าของเครื่องต้องตรวจและยืนยันหน้าต่าง Security Warning ด้วยตัวเอง ไม่ใช้การข้ามคำเตือน browser

หาก certificate ออกโดย CA ที่เครื่องเชื่อถืออยู่แล้ว ให้ใช้ `-Apply` โดยไม่ใส่ `-TrustCertificate` และจัด certificate chain ให้ถูกต้อง

เมื่อ syntax ผ่าน ให้ Stop/Start เฉพาะ Apache ผ่าน XAMPP Control Panel เพื่อโหลด config ใหม่ ไม่ต้องหยุดหรือล้าง MySQL ตรวจ `https://localhost/vengg3/` และ HTTP redirect หลังเริ่มใหม่

### สร้าง certificate localhost สำหรับเครื่องใหม่

หากไม่มี certificate ที่ใช้ได้ ให้สร้างไฟล์แยกจาก `server.crt/server.key` เพื่อไม่เขียนทับของแอปอื่น ตัวอย่างต่อไปนี้เป็น self-signed สำหรับเครื่องเดียว เก็บ private key ไว้นอก web root และให้บัญชี Apache อ่านได้เท่านั้น:

```powershell
$certConfig = 'C:\xampp\tmp\vengg3-cert.cnf'
@'
[req]
prompt = no
distinguished_name = dn
x509_extensions = server
[dn]
CN = localhost
[server]
subjectAltName = DNS:localhost,IP:127.0.0.1,IP:::1
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
'@ | Set-Content -LiteralPath $certConfig -Encoding ASCII
C:\xampp\apache\bin\openssl.exe req -x509 -newkey rsa:3072 -sha256 -nodes -days 365 -config $certConfig -keyout C:\xampp\apache\conf\ssl.key\vengg3-local.key -out C:\xampp\apache\conf\ssl.crt\vengg3-local.crt
powershell -NoProfile -ExecutionPolicy Bypass -File deploy/enable-local-https.ps1 -CertificatePath C:\xampp\apache\conf\ssl.crt\vengg3-local.crt -PrivateKeyPath C:\xampp\apache\conf\ssl.key\vengg3-local.key
```

ตรวจ subject, SAN, อายุ และ thumbprint ก่อนเรียกคำสั่ง helper เดิมเพิ่ม `-Apply -TrustCertificate` แล้ว restart Apache ห้ามรันคำสั่งสร้างซ้ำทับ certificate/key ที่ใช้งานอยู่ ให้สำรองและวางแผนเปลี่ยนพร้อมกันหากต้องต่ออายุ บัญชี Windows อื่นต้องเชื่อถือ certificate แยกกัน

## สำรองก่อนอัปเดตฐานเดิม

เครื่องมือสำรองเข้ารหัสและซ้อมกู้คืน: [deploy/backup/README.md](deploy/backup/README.md) ตั้งค่าจริงและกุญแจภายนอก repo ก่อนใช้งาน

1. กำหนดช่วงหยุดใช้งานและแจ้งให้ผู้ใช้ออกจากระบบ โดยเฉพาะการอัปเดตจาก Bearer/v1 ไป cookie v2 ต้องไม่ปล่อย PHP worker รุ่นเก่าทำงานพร้อมรุ่นใหม่
2. สำรองฐานข้อมูล และทดลอง restore ลงฐานแยก สำรอง `backend/src/config/database.local.php`, `backend/src/Config/credentials.json`, `backend/public/uploads/avatars/`, `backend/storage/document-templates/`, `backend/storage/install/` และข้อมูล integration ที่เกี่ยวข้องด้วย
3. สำรองโค้ด/bundle, `backend/vendor`, `.env` ที่ใช้จริง, Apache config และ certificate/private key ในที่เก็บจำกัดสิทธิ์นอก web root อย่าอัปโหลดชุดนี้เข้า GitHub
4. บันทึก commit และเลขเวอร์ชันเดิม แยกไฟล์ที่แก้เฉพาะเครื่องออกจาก release อย่าใช้ `git reset --hard`, `git clean` หรือลบ Docker volumes เพื่อแก้ปัญหา checkout ไม่สะอาด

## อัปเดต XAMPP ที่เป็น Git checkout

ใช้เมื่อ checkout เป็น `main` และไม่มีไฟล์ tracked ที่แก้ค้างไว้:

```powershell
cd C:\xampp\htdocs\vengg3
git status --short
git branch --show-current
git fetch origin
git log --oneline HEAD..origin/main
```

ถ้ามี local changes ให้หยุดและเก็บงานก่อน ไม่ใช้เมนูอัปเดตฝืนทับ สำหรับการย้ายจากรุ่นเก่าสู่ cookie v2 ให้ใช้วิธีอัปเดตด้วยมือใน maintenance window: หยุด Apache, รันคำสั่งด้านล่าง, แล้วเริ่ม Apache ใหม่หลังเตรียมไฟล์ครบ เพื่อให้ frontend/backend และวิธีล็อก login limiter เปลี่ยนพร้อมกัน:

```powershell
git pull --ff-only origin main
composer install --working-dir=backend --no-dev --no-interaction --prefer-dist --no-scripts --no-plugins
C:\xampp\apache\bin\httpd.exe -t
```

`git pull --ff-only` ต้องสำเร็จก่อนทำต่อ ถ้า history แตกแขนงให้ตรวจ merge/release กับผู้ดูแล ไม่ต้อง build บนเครื่องปลายทางอีกเมื่อใช้ `index.html/assets` ที่มากับ commit เดียวกัน หากรุ่นนั้นมี migration ให้รันเฉพาะ migration ที่ระบุหลังทดสอบกับสำเนาฐาน ห้ามรัน `database.sql` ซ้ำ

เมนู **ผู้ดูแลระบบ → อัปเดตโปรแกรม** ใช้ได้กับ XAMPP ที่เป็น Git main สะอาด และเปิด `proc_open` ให้ PHP/ติดตั้ง Git กับ Composer ตามข้อกำหนด updater เมนูนี้ไม่รัน migration และไม่แทนขั้นตอนหยุด worker สำหรับการย้าย cookie v2 รอบแรก เครื่องที่ตั้งใจปิด `proc_open` ใน Apache ให้ใช้ CLI/manual update แทน

### เมื่อเว็บจริงมี local changes หรือไม่ได้ติดตั้งด้วย Git

ใช้ clean checkout ของ release ในพื้นที่เตรียมที่อยู่นอก web root เช่น `C:\xampp\tmp\vengg3-release` สำรองข้อมูลและหยุด Apache แล้วคัดลอกเฉพาะโค้ด, `backend/vendor`, `.htaccess`, `index.html`, `assets/` และ resource ที่เปลี่ยน โดยคง config/credentials/uploads/storage เดิมไว้ เมื่อติดตั้ง helper หรือเอกสารเพิ่ม ให้คงไว้กับ checkout ที่ใช้ดูแลระบบด้วย

`deploy-xampp.ps1` เป็นทางเลือกสำหรับเครื่องมือพร้อม โดยใช้ `-PreflightOnly` ก่อน สคริปต์ต้องติดต่อ Apache ระหว่าง preflight และตรวจ HTTP หลัง deploy จึง **ไม่ใช่ตัวสลับไฟล์แบบ atomic** และไม่ควรใช้เป็นขั้นตอนหยุด worker สำหรับ migration cookie v2 บนเครื่องที่มีผู้ใช้อยู่ ให้เตรียม build/vendor ก่อนใน staging แล้วสลับไฟล์ช่วง maintenance ตามข้างต้น

หาก PHP CLI ถูกจำกัด `open_basedir` หรือ `disable_functions` เช่นเดียวกับ Apache ให้จัด `php.ini` สำหรับ CLI แยกต่างหากและกำหนด `PHPRC` เฉพาะ PowerShell process ที่ใช้ build/Composer จากนั้นคืนค่าหลังเสร็จ อย่าเปิดฟังก์ชันอันตรายใน web PHP เพียงเพื่อให้ Composer ทำงาน ดู [Session และ HTTPS](backend/SESSION_HTTPS.md) สำหรับค่าที่ API ใช้

## Native ZIP และ Docker

**Native:** ใช้ release ZIP ใหม่ เตรียม vendor ที่มากับ ZIP, หยุด Apache เฉพาะช่วงคัดลอก payload, คงไฟล์ runtime เดิม และเริ่มใหม่หลัง `httpd -t` ผ่าน Native ที่ไม่มี XAMPP ให้กำหนด TLS virtual host/certificate/canonical origin ตาม Apache ของเครื่องนั้น ไม่ใช้ helper ที่คาดโครงสร้าง XAMPP โดยไม่ปรับพาธ

**Standalone Docker:** สำรองฐานและ named volumes คง `.env.standalone` และ Compose project เดิม นำ source ใน ZIP ใหม่มาแทนเฉพาะไฟล์โปรแกรม แล้วรัน `Install.cmd` เพื่อ rebuild/recreate ตาม [คู่มือ Standalone](README_WINDOWS_STANDALONE.md) ห้ามใช้ `down -v`, factory reset หรือสร้างรหัสฐานใหม่กับ volume เดิม ควรหยุดใช้งานระหว่างเปลี่ยน frontend/backend เป็น v2

Compose เริ่มต้นเปิด HTTP เฉพาะ loopback หากจะใช้ผ่านเครือข่าย ต้องตั้ง TLS/redirect ที่ edge, `APP_PUBLIC_ORIGIN` เป็น HTTPS origin จริง, ปิด `ALLOW_LOCAL_HTTP_PROXY` และกำหนด trusted proxy อย่างเจาะจง ไม่แก้ CORS เป็น wildcard หรือเชื่อ X-Forwarded-For/Proto จากทุกแหล่ง

## ตรวจรับและแก้ปัญหา

| ตรวจ | ผลที่ต้องได้ |
| --- | --- |
| HTTP URL ของ app ที่ตั้ง production HTTPS | 308 ไป canonical HTTPS |
| HTTPS บน Chrome/Edge ของผู้ใช้ | ไม่มี certificate warning; หน้า login โหลดได้และ footer ตรงกับ release ที่ติดตั้ง |
| `/vengg3/api/?route=test` | HTTP 200 และ status success |
| `auth/me` ก่อน login | HTTP 401 |
| Cookie หลัง login | Secure บน HTTPS, HttpOnly, SameSite=Strict และ Path ตรง app; JSON ไม่มี session credential |
| Reload/logout/เปลี่ยนรหัส | reload กู้ session ได้; logout/เปลี่ยนรหัสเพิกถอน session เดิม |
| CSRF ที่ขาดหรือไม่ตรง | HTTP 403 โดยไม่เปลี่ยนข้อมูล; frontend รุ่นเดียวกันแนบ header ให้อัตโนมัติ |
| Source/config/SQL dump ผ่านเว็บ | HTTP 403 หรือตอบ redirect แล้วถูกปฏิเสธบน HTTPS |
| Backup SQL/ZIP | เฉพาะ admin, no-store, ZIP แยกไฟล์ต่อคำขอและล้างหลังส่ง |
| เวร/สิทธิ์/เอกสาร/integration | ทดสอบด้วยบัญชีที่ได้รับอนุญาตและโหมดจำลองก่อนเปิดผู้ใช้จริง |

ถ้า 401 หลังอัปเดต ให้ปิดแท็บเก่า เปิด HTTPS URL และ login ใหม่ ถ้า 403 CSRF ให้ reload และตรวจว่า frontend/backend มาจาก release เดียวกัน ถ้า certificate warning ให้ตรวจ hostname, SAN, อายุ และ trust store ของ browser/บัญชี Windows นั้น ไม่ใช้การปิด validation; browser ภายในแอปอาจมี trust context ต่างจาก Chrome

ถ้า cookie ไม่ถูกส่ง ให้ตรวจ Path, Secure, URL origin, proxy scheme และ canonical origin ถ้า login ได้ 429 ให้รอตามหน้าต่าง rate limit และตรวจ trusted proxy ห้ามแก้โดยลบ `limiter.lock` ขณะ PHP ทำงาน

## ย้อนกลับ

หยุดใช้งานและหยุด Apache/containers ก่อนคืนโค้ด **ทั้ง frontend และ backend พร้อม dependencies** จากชุดที่สำรองไว้ คืน config เฉพาะส่วนที่เปลี่ยนและทดสอบ syntax ก่อนเริ่มระบบ หากมีการเปลี่ยน schema ให้ใช้แผน rollback/restore ที่ทดสอบไว้กับ migration นั้น ไม่คืน SQL ทับ production โดยไม่มีแผน

การย้อนโค้ดจาก v2 ไป v1 อาจกลับไปยอมรับ session credential รุ่นเก่าที่ไม่ควรใช้แล้ว จึงต้องให้ผู้ดูแลเพิกถอน session และตรวจความเสี่ยงก่อนเปิดใช้งานอีกครั้ง คง HTTPS และข้อจำกัดการเข้าถึงไว้ระหว่างแก้ปัญหา

รายละเอียดเพิ่มเติม: [Login limiter และ proxy](backend/LOGIN_SECURITY.md), [Audit และ backup](backend/SECURITY_OPERATIONS.md), [Cookie session และ HTTPS](backend/SESSION_HTTPS.md)
