# การจำกัด login และ trusted proxy

API จำกัดรายบัญชีที่ 10 ครั้งต่อ 15 นาที และราย IP ที่ 60 ครั้งต่อ 5 นาที ชื่อบัญชีที่เทียบเป็นผู้ใช้เดียวกันยังใช้ตัวนับบัญชีร่วมกันข้าม IP คำขอที่ติด limit รายบัญชียังคงนับในโควตา IP และ login สำเร็จจะล้างตัวนับบัญชีพร้อมลดตัวนับ IP ลงหนึ่งครั้ง

การบันทึกเหตุการณ์ login และ backup อธิบายใน [Audit log และไฟล์สำรอง](SECURITY_OPERATIONS.md) เหตุการณ์ติด limit บันทึกครั้งแรกต่อ bucket/window โดยเก็บ marker ในไฟล์ตัวนับเดิม ไม่สร้างไฟล์ใหม่ต่อคำขอที่ถูกปฏิเสธ

การยืนยันตัวตนปัจจุบันใช้ [cookie session และ HTTPS](SESSION_HTTPS.md) และยกเลิก Bearer token เดิม

## เลือก IP ของผู้ใช้

- **XAMPP หรือ Apache ที่รับคำขอโดยตรง:** ไม่ต้องกำหนด `TRUSTED_PROXIES` ระบบใช้ `REMOTE_ADDR` และไม่เชื่อ forwarded headers จากผู้ใช้
- **Docker Compose ที่มากับโครงการ:** backend กำหนด `TRUSTED_PROXIES=frontend` และ resolve ชื่อ service นี้ผ่าน DNS ของ Docker ทุกคำขอที่ต้องอ่าน forwarded IP รองรับการสร้าง frontend container ใหม่โดย IP เปลี่ยนไป ทั้งสอง compose files ใช้ค่าเดียวกัน
- **Reverse proxy ที่ตั้งเพิ่มเอง:** ผู้ดูแลกำหนด environment `TRUSTED_PROXIES` ของ PHP เป็น IP หรือชื่อ DNS ที่ควบคุมเอง คั่นหลายรายการด้วย comma เช่น `127.0.0.1,::1` ห้ามกำหนดชื่อ DNS ที่บุคคลภายนอกควบคุม ไม่รองรับ wildcard หรือ CIDR

รับ `X-Forwarded-For` เฉพาะเมื่อ peer ตรงกับ proxy ที่เชื่อถือได้และ header เป็น IP เดียวที่ถูกต้อง ไม่รับ comma-separated chains, port, array หรือค่าผิดรูป ถ้า DNS ของ proxy ใช้ไม่ได้หรือ header ผิดรูป จะใช้ peer IP ตามเดิม ชื่อ DNS ของ proxy ตรวจ A records; หาก proxy ติดต่อ backend ด้วย IPv6 ให้ระบุ IPv6 ของ peer โดยตรง

Nginx ใน `frontend/nginx.conf` **เขียนทับ** `X-Forwarded-For` ด้วย `$remote_addr` แทนการต่อค่าที่ผู้ใช้ส่งมา ดู [เอกสาร proxy_set_header ของ Nginx](https://nginx.org/en/docs/http/ngx_http_proxy_module.html#proxy_set_header) ห้ามแก้ backend ให้เชื่อ forwarded header จากทุก peer

หากมี load balancer หรือ NAT อีกชั้นหน้า Nginx ต้องตรวจว่า `$remote_addr` ที่ edge เห็นยังแยกผู้ใช้ได้ หากจะใช้ Nginx real IP module ให้กำหนด trusted upstream อย่างเจาะจงก่อน แล้วทดสอบการปลอม header จากเส้นทางตรงด้วย การแก้ชุดนี้ไม่ได้เชื่อ chain จาก upstream เพิ่มให้อัตโนมัติ

Apache สามารถกำหนด environment ใน virtual host เช่น `SetEnv TRUSTED_PROXIES "127.0.0.1"` เฉพาะกรณี peer เป็น reverse proxy บนเครื่องเดียวกันจริง ไฟล์ `.env` ไม่ถูก PHP โหลดอัตโนมัติ และไม่ควรเปิดการเข้าถึง backend ที่ข้าม edge proxy

## การจัดเก็บและเก็บกวาดตัวนับ

ใช้ `backend/storage/security` หรือ directory ที่กำหนดด้วย `LOGIN_RATE_DIR` ซึ่งต้องให้บัญชี PHP เขียนได้ คำขอที่ครบโควตา IP จะถูกปฏิเสธก่อนสร้างไฟล์ account ใหม่

ไฟล์ `limiter.lock` เป็น lock กลางถาวรสำหรับอ่าน เขียน สร้าง และเก็บกวาดตัวนับ เพื่อไม่ให้เกิด counter แยกกันจากการลบไฟล์ขณะที่อีกคำขอยังใช้อยู่ ทุกโปรเซสต้องใช้ directory เดียวกันบน filesystem ที่รองรับ `flock` ดู [PHP flock](https://www.php.net/manual/en/function.flock.php)

เมื่อมีคำขอ login จะตรวจเก็บกวาดได้ไม่ถี่กว่า 60 วินาที ลบเฉพาะไฟล์ account/IP ตามรูปแบบที่ระบบสร้างและหมดอายุแล้ว ไฟล์เก่าที่ว่างหรือเสียหายจะลบเมื่ออายุอย่างน้อย 15 นาที ไม่ลบไฟล์อื่นหรือ symlink เมื่อไม่มี traffic จะไม่มีการกวาดจนกว่าจะมี login ครั้งถัดไป

อย่าลบ `limiter.lock` หรือ directory ขณะ PHP ทำงาน หากย้ายข้อมูลหรืออัปเดตจากรุ่นที่ล็อกแยกรายไฟล์ ให้หยุดรับ login/หยุด worker รุ่นเดิมก่อนเปลี่ยนโค้ด แล้วเริ่ม worker ใหม่พร้อมกัน เพื่อไม่ให้รูปแบบ lock สองรุ่นทำงานปะปนกัน ตัวนับ JSON เดิมที่ยังไม่หมดอายุอ่านต่อได้

## การนำขึ้นใช้งาน

- XAMPP: อัปเดต PHP source แล้ว restart Apache; ถ้าไม่ได้วางหลัง proxy ให้คง `TRUSTED_PROXIES` ว่าง
- Docker: rebuild และ recreate ทั้ง backend กับ frontend เพื่อใช้ PHP, environment และ Nginx configuration ชุดเดียวกัน อย่าอัปเดตเพียง container ฝั่งเดียว
- ตรวจ login ด้วย client สอง IP: client ที่ติด IP limit ต้องไม่บล็อกอีก client และปลอม X-Forwarded-For จาก peer ที่ไม่เชื่อถือแล้วต้องไม่หลบ limit ได้
- ตรวจพื้นที่/จำนวนไฟล์ใน security directory หลังช่วงอายุ 15 นาที โดยไม่ลบตัวนับที่ยังใช้งานเอง

## การทดสอบ

รัน `php backend/vendor/phpunit/phpunit/phpunit -c backend/phpunit.xml` จากรากโครงการ ชุด `ClientIpTest` ตรวจ trusted peer, header ผิดรูป, IPv6, DNS และการแยกโควตา; `LoginRateLimiterTest` ตรวจไฟล์หลัง limit, expiry/cleanup และการนับพร้อมกัน 4 โปรเซส โดยไม่เชื่อมฐานข้อมูลจริง ต้องเปิด `proc_open` ใน PHP CLI ที่ใช้ทดสอบเท่านั้น ไม่จำเป็นต้องเปิดให้เว็บเซิร์ฟเวอร์เพื่อใช้ login limiter
