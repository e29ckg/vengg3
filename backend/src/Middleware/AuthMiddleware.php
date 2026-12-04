<?php
// backend/src/Middleware/AuthMiddleware.php

require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/SecurityAudit.php';
require_once __DIR__ . '/../Services/CookieSession.php';

class AuthMiddleware {
    
    // ฟังก์ชันนี้จะถูกเรียกใช้ก่อนเข้าถึง API ที่สำคัญ
    public static function checkToken($db) {
        // Only the HttpOnly cookie authenticates requests; legacy Bearer is retired.
        $token = $_COOKIE[CookieSession::NAME] ?? null;
        if (!is_string($token) || !SessionSecurity::valid($token)) {
            CookieSession::clear();
            http_response_code(401);
            echo json_encode(['error' => 'Access denied. Invalid or expired session.']);
            exit;
        }

        // 4. เอา Token ไปเช็คในฐานข้อมูล
        $userModel = new User($db);
        $userData = $userModel->validateToken($token);

        if (!$userData) {
            CookieSession::clear();
            http_response_code(401);
            echo json_encode(["error" => "Access denied. Invalid or expired token."]);
            exit();
        }

        if (!CookieSession::csrfValid($_SERVER, $token)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF validation failed']);
            exit;
        }

        // 🌟 5. ตรวจสอบสถานะระบบ (Maintenance Mode)
        // ดึง Role ของผู้ใช้ออกมา (รองรับทั้งแบบ Array และ Object)
        $role = is_array($userData) ? ($userData['role'] ?? null) : ($userData->role ?? null);

        // ดึงสถานะระบบปัจจุบัน
        $stmt = $db->prepare("SELECT maintenance_mode FROM system_settings WHERE id = 1");
        $stmt->execute();
        $setting = $stmt->fetch(PDO::FETCH_ASSOC);

        // ถ้าสถานะ = 1 (เปิดโหมดซ่อมบำรุง) และไม่ใช่ Admin (role != 9) ให้เตะออกด้วยรหัส 403
        if ($setting && isset($setting['maintenance_mode']) && $setting['maintenance_mode'] == 1 && $role != 9) {
            http_response_code(403); 
            echo json_encode([
                "error" => "MAINTENANCE",
                "message" => "ระบบกำลังปิดปรับปรุงชั่วคราว ผู้ดูแลระบบกำลังดำเนินการแก้ไข โปรดเข้าใช้งานใหม่ในภายหลัง"
            ]);
            exit();
        }

        // ถ้าผ่านทุกด่าน คืนค่าข้อมูลผู้ใช้กลับไป
        SecurityAudit::setActor(is_array($userData) ? $userData['id'] : $userData->id);
        return $userData;
    }

    // 🔒 ยามระดับ VIP (เช็คว่าเป็น Admin เท่านั้น)
    public static function checkAdmin($db) {
        // 1. ให้ยามปกติเช็ค Token ก่อน
        $userData = self::checkToken($db);

        // ดึงค่าสิทธิ์แบบปลอดภัย (รองรับทั้ง Array และ Object)
        $role = is_array($userData) ? ($userData['role'] ?? null) : ($userData->role ?? null);

        // 2. เช็คว่ามีสิทธิ์เป็น Admin (role = 9) หรือไม่
        if ($role != 9) {
            http_response_code(403); // 403 Forbidden
            echo json_encode(["error" => "Access denied. Admin role required."]);
            exit();
        }

        return $userData;
    }

    // 🔒 ยามระดับผู้บริหาร (Director)
    public static function checkDirector($db) {
        // 1. ให้ยามปกติเช็ค Token ก่อน
        $userData = self::checkToken($db);

        // ดึงค่าสิทธิ์แบบปลอดภัย (รองรับทั้ง Array และ Object)
        $role = is_array($userData) ? ($userData['role'] ?? null) : ($userData->role ?? null);

        // 2. เช็คว่ามีสิทธิ์เป็น Director (role = 2) หรือ Admin (role = 9) หรือไม่
        if ($role != 2 && $role != 9) { 
            http_response_code(403); // 403 Forbidden
            echo json_encode(["error" => "Access denied. Director role required."]);
            exit();
        }

        return $userData;
    }

    // 🔒 ยามระดับผู้บริหาร (Finance)
    public static function checkFinance($db) {
        // 1. ให้ยามปกติเช็ค Token ก่อน
        $userData = self::checkToken($db);

        // ดึงค่าสิทธิ์แบบปลอดภัย (รองรับทั้ง Array และ Object)
        $role = is_array($userData) ? ($userData['role'] ?? null) : ($userData->role ?? null);

        // 2. เช็คว่ามีสิทธิ์เป็น Finance (role = 3) หรือ Admin (role = 9) หรือไม่
        if ($role != 3 && $role != 9) { 
            http_response_code(403); // 403 Forbidden
            echo json_encode(["error" => "Access denied. Finance role required."]);
            exit();
        }

        return $userData;
    }

    // 🌟 [เพิ่มใหม่] ฟังก์ชันสำหรับดึง User ID ของคนที่ล็อกอินอยู่โดยเฉพาะ
    public static function getUserIdFromToken($db) {
        // ให้เช็ค Token ให้ผ่านก่อน
        $userData = self::checkToken($db);
        
        // ดึง ID ออกมาส่งกลับไป (รองรับทั้งแบบ Array และ Object)
        return is_array($userData) ? ($userData['id'] ?? null) : ($userData->id ?? null);
    }
}
?>
