# คู่มือทักษะและขั้นตอนทำงาน Vengg3

## ทักษะที่ใช้ตามลักษณะงาน

| ทักษะ | ใช้ทำอะไร | จุดเริ่มตรวจในโปรเจกต์ |
| --- | --- | --- |
| Vue 3, Vite, Vue Router และ Bootstrap | แก้หน้าตารางเวร หน้าอนุมัติ หน้าตั้งค่า ฟอร์ม และ footer | [App.vue](../../../frontend/src/App.vue), [router](../../../frontend/src/router/index.js), `frontend/src/views/`, `frontend/src/components/` |
| JavaScript, Axios และ FullCalendar | โหลดปฏิทินตามช่วงเดือน คำนวณคำเตือน และเชื่อมหน้าเว็บกับ API | [api.js](../../../frontend/src/services/api.js), [calendarData.mjs](../../../frontend/src/services/calendarData.mjs), [shiftWarnings.mjs](../../../frontend/src/services/shiftWarnings.mjs) |
| PHP, Composer และ PDO | ติดตาม HTTP route ตรวจข้อมูลเข้า จัดการสิทธิ์ และใช้ prepared statements ใน SQL | [จุดเข้า API](../../../backend/public/index.php), `backend/src/Controllers/`, `Models/`, `Services/`, [composer.json](../../../backend/composer.json) |
| MySQL/MariaDB และ SQL migration | ปรับ schema ตรวจข้อมูลเดิม สำรองและกู้คืน ย้ายข้อมูลจากระบบเก่า | [schema เริ่มต้น](../../../database.sql), `deploy/migrations/`, [คู่มือย้ายข้อมูล](../../../deploy/legacy-migration/README.md) |
| การจัดเวรและรายงาน | ตรวจช่วงเวลาข้ามวัน เวรซ้ำ การสลับเวร สถานะอนุมัติ และยอดเบิก | `VenTimeModel.php`, `VenTransferModel.php`, `VenApproveModel.php`, `FinanceModel.php`, `backend/tests/` |
| Word DOCX และ Excel XLSX | แก้เทมเพลตรายงาน/ใบเปลี่ยนเวร ตรวจแท็กใน Word หรือคอลัมน์และยอดใน Excel | [wordService.js](../../../frontend/src/services/wordService.js), [DocumentTemplateService.php](../../../backend/src/Services/DocumentTemplateService.php), `backend/resources/templates/`, `FinanceReportView.vue` |
| Telegram, Google Calendar และ Windows Task Scheduler | ตั้งค่าการแจ้งเตือน จำลองการส่งตามเวลา และตรวจการซิงค์ปฏิทิน | [daily_notify.php](../../../backend/cron/daily_notify.php), [run_notify.bat](../../../run_notify.bat), [register-telegram-task.ps1](../../../deploy/register-telegram-task.ps1), `GoogleCalendarService.php` |
| Apache, PowerShell, Docker และ GitHub Actions | ติดตั้ง ตรวจ routing สร้างชุด ZIP อัปเดต build ที่ใช้จริง และอ่านผล CI | คู่มือติดตั้งด้านล่าง, [security.yml](../../../.github/workflows/security.yml) |

เมื่อต้องแก้ไฟล์ Word หรือ Excel โดยตรง ให้ใช้สกิล `documents:documents` หรือ `spreadsheets:Spreadsheets` ตามชนิดไฟล์หากมีในเซสชัน งานแก้โค้ดสร้างรายงานให้เริ่มที่ services และ tests ใน repo ใช้ `computer-use:computer-use` เมื่อจำเป็นต้องตรวจหน้าจอ Windows จริงและเครื่องมือโครงการตรวจแทนไม่ได้

## ตารางเวร API และข้อมูล

- ไล่จากหน้าที่มีปัญหาไปที่ service Axios, route ใน PHP และ Model ที่อ่านหรือเขียนข้อมูล ตรวจความหมายของเวลาเริ่ม/สิ้นสุด ช่วงข้ามวัน การซ้อนเวร และสถานะอนุมัติเทียบกับกฎเดิม
- ตรวจสิทธิ์ที่ API ด้วย `AuthMiddleware.php` และ `ApiSecurity.php` โดยเฉพาะงานผู้ดูแล `role=9`, endpoint ที่แก้ข้อมูล และการตรวจเจ้าของรายการ ตรวจ regression ของผู้ใช้ที่มีสิทธิ์ต่างกันสำหรับงานที่แก้การเข้าถึง
- ใช้ `database.sql` สำหรับฐานใหม่ งานปรับฐานเดิมให้ใช้ migration และทดสอบบนสำเนาก่อน อ้างชื่อ config จาก [database.example.php](../../../backend/src/config/database.example.php) และเก็บไฟล์ค่าฐานจริง ฐานสำรอง token และ credentials ไว้นอกสิ่งที่จะ commit
- เทมเพลต Word มีทั้งไฟล์ที่มากับระบบและไฟล์อัปโหลดใต้ `backend/storage/document-templates/` รายงานใช้เทมเพลตเฉพาะเวรก่อนเทมเพลตเริ่มต้น คงแท็กตัวแปรและตรวจเอกสารที่สร้างจากข้อมูลตัวอย่างหลังแก้
- Telegram ใช้เวลา `Asia/Bangkok` และตาราง `telegram_delivery_log` ป้องกันการส่งซ้ำ บน XAMPP ใช้ `.\run_notify.bat --dry-run --at=2026-10-09T06:00 --preview` สำหรับตรวจตามเวลา เลือกเวลาที่ตรงกับข้อมูลทดสอบ ใช้ `--send-test` เฉพาะเมื่อผู้ใช้ให้ส่งจริง

## วิธีติดตั้งและแผนทดสอบ

| สภาพแวดล้อม | ตรวจอย่างไร |
| --- | --- |
| Windows XAMPP | ใช้ [คู่มือ XAMPP](../../../README_WINDOWS_XAMPP.md) เริ่มด้วย `.\deploy-xampp.ps1 -PreflightOnly` เมื่อจะตรวจเครื่องปลายทาง ตรวจ Apache rewrite, PHP CLI จาก XAMPP และ API ที่ `/vengg3/api/` |
| Apache + PHP + MySQL แยกบน Windows | ใช้ [คู่มือติดตั้งผ่านเว็บ](../../../README_WINDOWS_NATIVE_WEB.md) เปิด `/vengg3/install-native.php` จากเซิร์ฟเวอร์ หลังติดตั้งให้ตรวจว่าตัวติดตั้งถูกล็อก |
| Docker / Windows standalone | ใช้ [คู่มือ standalone](../../../README_WINDOWS_STANDALONE.md) และเลือกไฟล์ compose ให้ตรงกับการติดตั้ง เริ่มด้วย `docker compose config` ก่อนทดสอบ build หรือรันในสภาพแวดล้อมทดสอบ |

รันจากราก repo และเลือกเฉพาะส่วนที่เกี่ยวข้องกับงาน:

```powershell
npm ci --prefix frontend
npm test --prefix frontend
composer install --working-dir=backend
php backend/vendor/phpunit/phpunit/phpunit -c backend/phpunit.xml
pwsh -NoProfile -File deploy/tests/native.test.ps1
php deploy/tests/native-web-test.php
```

ใช้ `php -l` กับไฟล์ PHP ที่แก้ งาน installer ZIP ให้ตรวจ archive ด้วย `deploy/tests/native.test.ps1 -Archive <zip>` ชุดทดสอบ HTTP ของ XAMPP ใน `backend/tests/integration/run-security-tests.ps1` ใช้ฐานชั่วคราวพอร์ต 33307 และ HTTP พอร์ต 18099 อ่านเงื่อนไขก่อนรัน งานที่แก้ dependencies ให้ดูทั้ง lockfile และรายการ audit ที่ CI ใช้

<a id="github-release"></a>

## เปลี่ยนเวอร์ชัน footer และ push ขึ้น GitHub

1. ตรวจ `git status --short`, remote และ branch ปลายทาง โปรเจกต์ใช้ `e29ckg/vengg3` และหน้าอัปเดตโปรแกรมของ XAMPP อ่าน `main` ถ้าปลายทางเดินหน้า ให้รวมงานตามวิธีของ branch ก่อนกำหนดเลขเวอร์ชัน
2. เปลี่ยนเลข `Version X.Y.Z` ใน [frontend/src/App.vue](../../../frontend/src/App.vue) ตาม [AGENTS.md](../../../AGENTS.md) ตรวจเวอร์ชันที่ปลายทางหลัง fetch เช่น `git show origin/main:frontend/src/App.vue` เมื่อจะ push ไป `main`
3. Build ด้วยค่าเดียวกับ XAMPP จากราก repo โดยใช้ Node.js 22.13 ขึ้นไป และติดตั้ง dependencies ด้วย `npm ci --prefix frontend` ถ้ายังไม่ได้ติดตั้งตาม lockfile

   ```powershell
   $env:VITE_API_BASE_URL = '/vengg3/api/'
   npm.cmd --prefix frontend run build -- --base=/vengg3/
   ```

4. นำ `frontend/dist/index.html` ไปแทน `index.html` ที่ราก repo และนำชุด `frontend/dist/assets/` ไปไว้ใน `assets/` ตรวจ diff แล้วลบเฉพาะ asset ที่ build รอบเดิมสร้างไว้และรอบใหม่ไม่ใช้ ตรวจว่า URL JavaScript/CSS ใน `index.html` ชี้ไปที่ไฟล์ที่มีจริง และ JavaScript entry มีเลขเวอร์ชันใหม่ การแก้ซอร์สอย่างเดียวจะยังแสดงเลขเก่าบน XAMPP ที่อัปเดตจาก Git
5. รันชุดทดสอบที่เกี่ยวข้องและ `git diff --check` แล้ว commit งานพร้อมไฟล์ build ตรวจรายชื่อ staged files ก่อน push ตามที่ผู้ใช้อนุญาต ตรวจผลว่า branch ปลายทางชี้ไปที่ commit ที่ส่ง และรายงานเลขเวอร์ชันกับ commit
