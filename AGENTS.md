# Vengg3

- ใช้ [สกิลดูแลโปรเจกต์ Vengg3](skills/vengg3-maintenance/SKILL.md) สำหรับงานพัฒนา ทดสอบ ติดตั้ง และอัปเดตโปรเจกต์
- **ทุกครั้งที่ผู้ใช้สั่ง push ขึ้น GitHub ให้เปลี่ยนเวอร์ชัน footer ใน `frontend/src/App.vue` และ build ไฟล์สำหรับ XAMPP ให้ตรงกันก่อน push** ดู [ขั้นตอนอัปเดตเวอร์ชัน](skills/vengg3-maintenance/references/project-guide.md#github-release)
- ถ้าผู้ใช้ระบุเลขเวอร์ชันให้ใช้เลขนั้น ถ้าไม่ได้ระบุให้เพิ่มเลข patch จากเวอร์ชันบน branch ปลายทาง เช่น `3.0.2 → 3.0.3` ถ้าชุดงานปัจจุบันมีเลขใหม่สูงกว่าปลายทางอยู่แล้ว ให้ใช้เลขใหม่นั้น การลอง push commit เดิมซ้ำใช้เลขเดิม
- ให้ commit `frontend/src/App.vue` ตามที่มีการแก้ พร้อม `index.html` และไฟล์ build ใน `assets/` ที่เปลี่ยน ก่อน push ตรวจว่า `index.html` โหลด bundle ที่แสดงเลขเวอร์ชันใหม่
