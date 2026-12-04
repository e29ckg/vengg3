# Audit log และไฟล์สำรอง

การยืนยันตัวตนปัจจุบันใช้ [cookie session และ HTTPS](SESSION_HTTPS.md) แทน Bearer token

## เหตุการณ์ที่บันทึก

HTTP API เริ่มบริบท audit หลังเชื่อมฐานข้อมูล และกำหนดผู้ทำรายการจาก token ที่ backend ตรวจแล้ว ใช้ตาราง `system_logs` เดิมโดยไม่ต้องเพิ่ม schema พร้อมส่ง `X-Request-ID` ที่ระบบสุ่มเองกลับใน response

| Action | เหตุการณ์ |
| --- | --- |
| LOGIN / LOGIN_FAILED | เข้าสู่ระบบสำเร็จ รหัสผ่านผิด หรือถูกปฏิเสธเพราะ maintenance |
| LOGIN_LIMITED | การปฏิเสธครั้งแรกของ bucket ที่ครบโควตาในช่วงเวลานั้น |
| LOGOUT | เพิกถอน session สำเร็จ |
| USER_CREATE / USER_UPDATE / USER_STATUS / USER_DELETE | การจัดการผู้ใช้ ผลสำเร็จ ปฏิเสธ หรือข้อมูลไม่ถูกต้อง |
| BACKUP_EXPORT | เริ่มสร้าง backup และผลการส่ง response หรือความล้มเหลว แยก format SQL/ZIP |
| PROGRAM_UPDATE | การตรวจคำขออัปเดต เริ่มอัปเดต และผลลัพธ์ พร้อม commit ที่ร้องขอ |

`user_id` คือ actor ส่วน `new_data` เก็บ `outcome`, `target_id`, `request_id`, `client_ip`, `occurred_at` และ `details` ที่อนุญาต เช่น role/status หรือชนิด backup เวลาใน metadata ใช้ UTC; `created_at` ยังคงเป็นเวลาที่ฐานข้อมูลกำหนดตามเดิม IP ใช้นโยบาย [trusted proxy](LOGIN_SECURITY.md) เดียวกับ login limiter

ไม่เก็บ request body, Authorization, password, token, private key, เบอร์โทร หรือบัญชีธนาคารใน event ใหม่ ชื่อบัญชีที่ login ไม่ผ่านถูกแทนด้วย SHA-256 ของ throttle key เพื่อเชื่อมเหตุการณ์โดยไม่เก็บชื่อที่ผู้โจมตีกรอกลง log รายละเอียดใช้ allowlist เพิ่มจากตัวกรองเดิมใน `LogModel` ตามหลัก [OWASP Logging](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html)

คำขอ login ที่ติด rate limit ซ้ำจะไม่เพิ่ม event ทุกครั้ง เพื่อไม่ให้คำขอที่ปฏิเสธแล้วสร้าง log ได้ไม่จำกัด เก็บ marker ใน bucket เดิม ไม่มีไฟล์ audit ใหม่ต่อชื่อบัญชี คำขอ JSON ผิดรูปหรือขาดข้อมูล login ที่ถูกปฏิเสธก่อนตรวจ credentials ให้ตรวจร่วมกับ web-server access log

ถ้าตาราง log เขียนไม่ได้ ระบบคงผลของงานหลักและบันทึก `Security audit unavailable` พร้อม event/request ID ใน PHP error log ผู้ดูแลต้องติดตามข้อความนี้ด้วย เพราะรายการที่เขียนลงตารางไม่สำเร็จจะไม่ปรากฏในหน้า system logs ไม่มีการลบหรือ rotation ของ audit records อัตโนมัติในชุดแก้นี้ ให้กำหนด retention, สิทธิ์อ่าน และการเฝ้าระวังพื้นที่ตามนโยบายหน่วยงาน

## ไฟล์สำรอง

- SQL และ ZIP ตอบ `Cache-Control: no-store, private` และ `X-Content-Type-Options: nosniff` ช่วยห้าม cache response แต่ไม่ห้ามผู้ดูแลบันทึกไฟล์ดาวน์โหลดลงเครื่อง
- ZIP ชั่วคราวอยู่ที่ `backend/storage/backups/` นอก public directory ใช้ไฟล์ที่จองชื่อแยกต่อคำขอด้วย `tempnam` และตรวจว่าไม่ fallback ไป directory อื่น ไม่ใช้ชื่อ timestamp ร่วมกันเป็น path อีก
- ZIP ใช้ชื่อ entry แบบ `avatars/...` ที่เปิดข้าม Windows/Linux ได้ และไม่ตาม symbolic link ไปสำรองไฟล์นอกโฟลเดอร์ต้นทาง
- ล้างไฟล์ชั่วคราวใน `finally` ทั้งกรณีส่งสำเร็จและเกิดข้อผิดพลาด และเปิด `ignore_user_abort` เฉพาะช่วงส่ง ZIP เพื่อให้ cleanup ทำต่อเมื่อ browser ตัดการเชื่อมต่อ การ kill process หรือเครื่องดับยังอาจเหลือไฟล์ ต้องจัดการไฟล์ตกค้างขณะไม่มีงาน backup ทำอยู่
- outcome `streamed` หมายถึงเซิร์ฟเวอร์ส่ง response แล้ว ไม่ได้ยืนยันว่าผู้ใช้ได้รับหรือ restore ไฟล์สำเร็จ

บัญชี PHP ต้องเขียน `backend/storage/` ได้ สำหรับ Docker โฟลเดอร์นี้ได้รับสิทธิ์ใน Dockerfile เดิม ส่วน XAMPP/Native ให้ตรวจ Windows ACL ของบัญชี Apache อย่าย้าย backups กลับเข้า public เพื่อแก้ปัญหาสิทธิ์ Git และ Docker build context ไม่รวม `backend/storage/backups/`

การแก้นี้ไม่เปลี่ยนการตรวจสิทธิ์ backup ซึ่งยังต้องเป็น admin และไม่ได้เปลี่ยนวิธีทำ SQL snapshot ควรทดสอบ restore บนฐานแยกตามขั้นตอนสำรองข้อมูลเดิม

## ทดสอบก่อนนำขึ้นใช้งาน

รัน PHPUnit ของ backend รวม `SecurityAuditTest`, `BackupModelTest` และ `SecurityExportHttpTest` ชุด HTTP ใช้ PHP server บน localhost, SQLite และบัญชีจำลอง มีการทดสอบ backup headers, cleanup เมื่อ stream ล้มเหลว, user-management audit, login/logout, rate-limit sampling และการไม่รั่ว password/token โดยไม่เรียก updater จริง ไม่ส่ง Telegram และไม่เชื่อมฐาน production

หลังนำขึ้นเครื่องจริงให้ทดสอบสิทธิ์ admin กับ user, ตรวจ header ของ endpoint สำรองไฟล์, ตรวจว่า request ID ตรงกับ audit record และทดสอบ restore จากไฟล์ที่ดาวน์โหลด โดยไม่เปิดไฟล์ส่วนตัวผ่าน HTTP
