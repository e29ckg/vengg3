# Cookie session และ HTTPS

## การยืนยันตัวตนและ CSRF

ระบบใช้ cookie `vengg3_session` แบบ host-only, HttpOnly และ SameSite=Strict พร้อม Secure เมื่อใช้ HTTPS อายุสูงสุด 8 ชั่วโมงตาม session เดิม ฐานข้อมูลเก็บเฉพาะ fingerprint ของ session credential และยังเพิกถอนเมื่อ logout เปลี่ยนรหัสผ่าน ระงับหรือลบบัญชี

API login ไม่ส่ง session credential กลับใน JSON อีก และไม่รับ Authorization Bearer เดิม ผู้ใช้ต้อง login ใหม่หลังอัปเดต frontend และ backend พร้อมกัน หน้าเว็บลบ token เดิมออกจาก localStorage และเก็บ CSRF token เฉพาะในหน่วยความจำ ส่วน localStorage คงเฉพาะข้อมูลแสดงผล ผู้ดูแลต้องใช้สิทธิ์ที่ backend ตรวจ ไม่เชื่อ role ที่แก้ใน browser

Session รุ่นใหม่ใช้รูปแบบ v2 และปฏิเสธ v1 เดิม แม้นำ credential เดิมมาใส่ใน cookie เอง จึงยกเลิก session ก่อนย้ายระบบได้โดยไม่เขียนทับข้อมูลผู้ใช้หรือแก้ schema

`auth/me` ใช้ cookie เพื่อคืนข้อมูลผู้ใช้และ CSRF token ใหม่เมื่อ reload หน้า ทุกคำขอเปลี่ยนข้อมูลต้องแนบ `X-CSRF-Token` ซึ่งผูกกับ session นั้น พร้อมตรวจ Origin การ login ตรวจ Origin หรือ custom request header เพื่อป้องกัน login CSRF ด้วย ดูหลักการใน [OWASP CSRF Prevention](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html)

การตั้งค่า cookie อ้างอิง [PHP setcookie](https://www.php.net/manual/en/function.setcookie.php) ค่า Path แยกตาม application เช่น `/vengg3/` หรือ `/` สำหรับ Docker ปรับได้ด้วย `SESSION_COOKIE_PATH` โดยไม่ตั้ง Domain เพื่อไม่ขยายสิทธิ์ไป subdomain อื่น

## บน XAMPP เครื่องนี้

URL ที่กำหนดคือ `https://localhost/vengg3/` ใช้ certificate localhost ที่มีอยู่ใน Apache ซึ่งมี SAN สำหรับ localhost และ loopback IP จำกัดการเข้าถึงโปรเจกต์ไว้ที่เครื่องนี้ด้วย `Require local` ไม่ใช่การเปิด production ผ่าน LAN หรือ Internet

สคริปต์ `deploy/enable-local-https.ps1` แสดง configuration โดยไม่แก้เครื่องเมื่อไม่ใส่ `-Apply` เมื่อติดตั้งจะสำรอง configuration, กำหนด TLS 1.2/1.3, ตั้ง canonical origin และ cookie Path, เพิ่ม HSTS บน HTTPS และให้ `.htaccess` เปลี่ยน HTTP เป็น HTTPS การยืนยัน certificate ใน Windows ต้องทำโดยเจ้าของเครื่อง

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File deploy/enable-local-https.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File deploy/enable-local-https.ps1 -Apply -TrustCertificate
```

ตัวเลือก TrustCertificate เพิ่มความเชื่อถือเฉพาะ certificate localhost เดิมใน CurrentUser Root ของ Windows ไม่สร้าง CA ใหม่หรือเปลี่ยน private key หลัง Apache syntax ผ่านแล้วให้ reload Apache และตรวจ browser โดยไม่ข้ามคำเตือน certificate ผู้ใช้ Windows บัญชีอื่นต้องจัดการความเชื่อถือสำหรับบัญชีนั้นแยกกัน

หากจะให้เครื่องอื่นใช้งาน ต้องกำหนดชื่อจริงและ certificate ที่เครื่องผู้ใช้เชื่อถือ ปรับ access control และ `APP_PUBLIC_ORIGIN=https://ชื่อจริง` พร้อม redirect ที่ TLS terminator ห้ามใช้ certificate localhost หรือเปิด HTTP เป็นทางแก้ปัญหา login

## Native และ Docker

Native Apache ใช้หลักการเดียวกัน โดยต้องตั้ง TLS และ canonical origin ให้ตรง URL จริง Docker Compose เริ่มต้นผูก HTTP ไว้เฉพาะ `127.0.0.1` และอนุญาต local HTTP ผ่าน frontend proxy อย่างชัดเจนเพื่อรองรับ installer เดิม ไม่เปิด HTTP ทุก network interface

สำหรับ Docker ที่ใช้ HTTPS ให้ตั้ง TLS ที่ frontend/edge, ตั้ง `APP_PUBLIC_ORIGIN` เป็น origin จริง และปิด `ALLOW_LOCAL_HTTP_PROXY` ต้องให้ peer ที่ backend เชื่อถือเขียนทับ `X-Forwarded-Proto` ด้วย scheme ที่ตรวจแล้ว การส่ง header https จาก peer ที่ไม่อยู่ใน TRUSTED_PROXIES ไม่ทำให้ backend เชื่อว่าเป็น HTTPS ดู [trusted proxy](LOGIN_SECURITY.md) และ [Nginx HTTPS](https://nginx.org/en/docs/http/configuring_https_servers.html)

`CORS_ALLOWED_ORIGINS` ว่างโดยค่าเริ่มต้น ใช้ same-origin เป็นหลัก หากพัฒนาแยก origin ต้องกำหนดรายการเฉพาะที่เชื่อถือได้ API จึงยอมให้ credentials และ CSRF header ห้ามใช้ wildcard ตัวอย่าง frontend ใช้ Vite proxy `/api/` และปรับ Path ของ cookie สำหรับ development; backend ที่บังคับ production HTTPS ไม่ควรเปิดข้อยกเว้น HTTP เพื่อใช้ Vite

## การตรวจรับ

- หน้าเว็บ redirect จาก HTTP ไป HTTPS และเปิด HTTPS โดยไม่มี certificate error
- login ส่ง Set-Cookie ที่มี Secure/HttpOnly/SameSite=Strict และ JSON ไม่มี session credential
- reload กู้ session ได้; token หรือ CSRF ไม่ถูกเก็บใน localStorage/sessionStorage
- POST/PUT/DELETE และ multipart upload ที่ขาด CSRF, ใช้ CSRF ของ session อื่น หรือมาจาก Origin อื่นถูกปฏิเสธ
- logout และเปลี่ยนรหัสผ่านทำให้ cookie/session เดิมใช้ต่อไม่ได้; ถ้า server ติดต่อไม่ได้หน้าเว็บไม่กล่าวว่า logout สำเร็จ
- รายงาน/ไฟล์ดาวน์โหลดและ streaming program update ใช้ cookie กับ CSRF เช่นเดียวกับ API ปกติ

การทดสอบอัตโนมัติใช้ข้อมูลจำลองและไม่อัปเดตโปรแกรมหรือเปลี่ยนรหัสผู้ใช้จริง การนำขึ้นใช้งานไม่ต้องเปลี่ยน schema ฐานข้อมูล
