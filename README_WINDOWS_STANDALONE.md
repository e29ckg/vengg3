# ติดตั้ง Windows โดยไม่ใช้ XAMPP

การอัปเดตชุดความปลอดภัย 3.0.4 และ cookie session v2: [คู่มือติดตั้งและปรับปรุง](INSTALL_UPDATE.md)

การตั้งค่าหลัง reverse proxy และขั้นตอนอัปเดตตัวจำกัด login: [การจำกัด login และ trusted proxy](backend/LOGIN_SECURITY.md)

ชุดติดตั้งนี้เป็น ZIP พร้อมตัวติดตั้ง PowerShell ใช้ Docker Desktop (Linux containers) เพื่อรัน PHP/Apache, MySQL, Vue/Nginx และงานแจ้งเตือน Telegram โดยไม่ต้องติดตั้ง XAMPP, PHP, MySQL, Node.js หรือ Composer บนเครื่องปลายทาง ไม่ใช่ไฟล์ EXE และยังต้องใช้อินเทอร์เน็ตตอนติดตั้งครั้งแรกเพื่อดาวน์โหลด images และ dependencies

## สร้างไฟล์ติดตั้งสำหรับแจก

ใน checkout ของโปรเจกต์ รันจาก PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\deploy\build-standalone.ps1
```

ได้ไฟล์ `dist\vengg3-standalone-windows.zip` พร้อม `.sha256` สำหรับตรวจความครบถ้วน ใช้ `-Force` เมื่อต้องการสร้างทับไฟล์เดิม หรือ `-OutputDirectory C:\packages` เพื่อเลือกปลายทาง เครื่องสร้าง ZIP ต้องมี Git และ PowerShell เท่านั้น ชุดติดตั้งคัดเลือก source สำหรับ Docker build และไม่รวม `.env`, ค่าฐานข้อมูลเฉพาะเครื่อง, Google credentials, vendor, node_modules, ฐานข้อมูลจริง หรือไฟล์อัปโหลด

## ติดตั้งบนเครื่องปลายทาง

1. ติดตั้ง [Docker Desktop สำหรับ Windows](https://docs.docker.com/desktop/setup/install/windows-install/) ตามข้อกำหนดระบบ เปิด virtualization/WSL 2 ตามที่ตัวติดตั้งแนะนำ แล้วเปิด Docker Desktop ให้พร้อมใช้ **Linux containers** และ Docker Compose v2 ที่รองรับ `up --wait`
2. แตก ZIP ไปยังโฟลเดอร์ที่เขียนไฟล์ได้ เช่น `%USERPROFILE%\vengg3` อย่ารันจากภายใน ZIP
3. ดับเบิลคลิก `Install.cmd` ตัวติดตั้งจะตรวจ Docker สร้างรหัสฐานข้อมูลแบบสุ่มใน `.env.standalone`, build ระบบ และรอ MySQL พร้อมใช้งาน
4. เมื่อถามรหัสผ่าน ให้ตั้งและยืนยันรหัสของผู้ดูแล `admin` ความยาว 12–72 UTF-8 bytes (ตัวอักษรไทยอาจใช้หลาย bytes) ระบบไม่แสดงรหัสบนจอหรือบันทึกรหัสผู้ดูแลในไฟล์ รหัสถูกส่งเข้าคอนเทนเนอร์ผ่าน stdin และเก็บเป็น hash ในฐานข้อมูล
5. หลังตรวจหน้าเว็บและ API สำเร็จ เบราว์เซอร์จะเปิด `http://localhost:8080` เข้าสู่ระบบด้วย `admin` และรหัสที่ตั้งไว้

เลือกพอร์ตอื่นสำหรับการติดตั้งครั้งแรกได้จาก PowerShell:

```powershell
.\Install.cmd -Port 8090
```

รันซ้ำจะใช้ `.env.standalone` และข้อมูลเดิม พร้อมคงบัญชีผู้ดูแลเดิม ไม่รีเซ็ตรหัสผ่าน หากต้องการเปลี่ยนพอร์ตหลังติดตั้ง ให้แก้ `HTTP_PORT` ใน `.env.standalone` แล้วรัน `Start.cmd` เว็บเปิดรับเฉพาะเครื่องนี้ (`127.0.0.1`); การเปิดใช้ในเครือข่ายต้องตั้งค่า reverse proxy/HTTPS และสิทธิ์เข้าถึงเพิ่มเติม

## เริ่ม หยุด และตรวจปัญหา

- `Start.cmd`: เปิดระบบและเบราว์เซอร์หลังตรวจ HTTP สำเร็จ
- `Stop.cmd`: หยุดคอนเทนเนอร์ โดยคงฐานข้อมูล รูปผู้ใช้ เทมเพลดเอกสาร และ Google credentials
- เปิด Docker Desktop หลังเปิดเครื่องก่อนใช้ระบบ; เมื่อ Docker engine เริ่ม ระบบใช้ restart policy `unless-stopped`
- รหัสฐานข้อมูลอยู่ใน `.env.standalone` เก็บไฟล์นี้เป็นความลับและสำรองแยกจากชุดติดตั้ง ห้ามลบหรือสร้างรหัสใหม่ขณะใช้ volume ฐานเดิม เพราะ MySQL ไม่เปลี่ยนรหัสตามไฟล์นี้หลังสร้างฐานแล้ว
- ชุดนี้ใช้ Compose project `vengg3-standalone` แยกจาก Compose ปกติ ใช้หนึ่งชุดต่อเครื่อง และไม่มี phpMyAdmin หรือพอร์ตฐานข้อมูล/API เปิดออกมาที่เครื่องโฮสต์

คำสั่งตรวจสถานะและ logs จากโฟลเดอร์ที่แตก ZIP:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\deploy\standalone\manage.ps1 -Action Status
docker compose --project-name vengg3-standalone --env-file .env.standalone -f docker-compose.standalone.yml logs --tail 100
```

ถ้า Docker ยังไม่เปิดหรืออยู่ในโหมด Windows containers ตัวติดตั้งจะแจ้งให้แก้แล้วรันใหม่ หากพอร์ตซ้ำให้เปลี่ยน `HTTP_PORT` หากดาวน์โหลด/build ไม่สำเร็จให้ตรวจอินเทอร์เน็ตและรัน `Install.cmd` อีกครั้ง หากตั้งรหัสผู้ดูแลไม่สำเร็จให้รัน `Install.cmd` อีกครั้ง ระบบจะถามเฉพาะเมื่อยังไม่มีผู้ดูแล

## ข้อมูลและการอัปเดต

ข้อมูลเก็บใน Docker named volumes ของ project นี้ `database.sql` ถูกนำเข้าเฉพาะตอนสร้างฐานใหม่ การลบคอนเทนเนอร์กับการลบ volume มีผลต่างกัน: อย่าใช้ `down -v`, ลบ volumes หรือ Docker factory reset หากยังไม่ได้สำรองและทดสอบกู้คืนฐานข้อมูลและไฟล์ประกอบ

การติดตั้งนี้ไม่ย้ายข้อมูลจาก XAMPP อัตโนมัติ หากจะย้ายฐานเดิม ให้สำรองและกู้คืนด้วยขั้นตอนย้ายข้อมูลที่ตรวจสอบแล้วก่อนเปิดใช้งานจริง สำหรับอัปเดต ให้สำรองฐานและ volumes แล้วนำ source จาก ZIP ใหม่มาทับในโฟลเดอร์เดิมโดยคง `.env.standalone` จากนั้นรัน `Install.cmd` อีกครั้ง ตัวติดตั้งไม่รัน migrations ของฐานเดิม และเมนูอัปเดตผ่าน Git ภายในแอปสำหรับ XAMPP ใช้กับชุด ZIP นี้ไม่ได้
