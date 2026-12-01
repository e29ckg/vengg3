---
name: vengg3-maintenance
description: พัฒนา ทดสอบ ติดตั้ง และอัปเดตระบบจัดเวร Vengg3 ใน repo นี้ ใช้กับ Vue, PHP/PDO, MySQL/MariaDB, XAMPP, Docker, รายงานเวร และการเปลี่ยนเวอร์ชัน footer ก่อน push ขึ้น GitHub
---

# ดูแลระบบ Vengg3

อ่าน [คู่มือทักษะและขั้นตอนทำงาน](references/project-guide.md) เฉพาะหัวข้อที่เกี่ยวข้องกับงาน และใช้ไฟล์ต้นทางใน repo เป็นหลักเมื่อคู่มือกับโค้ดไม่ตรงกัน

- หน้าเว็บและตารางเวรอยู่ใน `frontend/src/` ส่วน HTTP API เริ่มจาก `backend/public/index.php` แล้วเรียก Controllers, Models และ Services ใน `backend/src/` ตรวจทั้งสองฝั่งเมื่อแก้ข้อมูลที่ส่งผ่าน API หรือเปลี่ยนสิทธิ์ผู้ใช้
- แยกวิธีติดตั้ง XAMPP, Apache/PHP/MySQL แบบแยก และ Docker ก่อนเลือกคำสั่ง เพราะใช้ตัวติดตั้งและค่าพาธต่างกัน
- เลือกทดสอบตามส่วนที่แก้ ใช้ฐานข้อมูลทดสอบสำหรับงาน SQL และใช้โหมดจำลองสำหรับการแจ้งเตือนเมื่อยังไม่ต้องการส่ง Telegram
- ก่อน push ที่ผู้ใช้สั่ง ให้ทำตาม [กติกาใน AGENTS.md](../../AGENTS.md) และตรวจทั้งซอร์ส footer กับ bundle ที่ XAMPP โหลด
