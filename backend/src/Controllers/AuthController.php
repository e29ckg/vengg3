<?php
// backend/src/Controllers/AuthController.php

require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Services/LoginRateLimiter.php';
require_once __DIR__ . '/../Services/ClientIp.php';
require_once __DIR__ . '/../Models/LogModel.php'; // นำเข้า LogModel ไว้ด้านบน

class AuthController {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    // ฟังก์ชันรับข้อมูลล็อกอิน
    public function login() {
        if (!TransportSecurity::allowed($_SERVER) || !TransportSecurity::writeOriginAllowed($_SERVER)) {
            http_response_code(403);
            echo json_encode(['error' => 'Secure same-origin request required']);
            return;
        }
        // รับข้อมูล JSON จาก Frontend (เช่น Vue, Axios)
        $data = json_decode(file_get_contents("php://input"));

        // ตรวจสอบว่าส่ง username และ password มาหรือไม่
        if (is_string($data->username ?? null) && is_string($data->password ?? null) && strlen($data->username) <= 128 && strlen($data->password) <= 72 && $data->username !== '' && $data->password !== '') {
            $limiter = new LoginRateLimiter(getenv('LOGIN_RATE_DIR') ?: dirname(__DIR__, 2) . '/storage/security');
            $ip = ClientIp::resolve($_SERVER, getenv('TRUSTED_PROXIES') ?: '');
            $userModel = new User($this->db);
            $bucket = $userModel->loginThrottleKey($data->username);
            if (!$limiter->attempt($ip, $bucket)) {
                if ($limiter->shouldAuditRejection()) SecurityAudit::record('LOGIN_LIMITED', 'AUTH', 'denied', 'account:' . hash('sha256', $bucket));
                http_response_code(429); header('Retry-After: 900');
                echo json_encode(['error' => 'ลองเข้าสู่ระบบหลายครั้งเกินไป กรุณารอแล้วลองใหม่']); return;
            }
            $result = $userModel->login($data->username, $data->password);

            if ($result['success']) {
                $limiter->succeeded($ip, $bucket);
                $user = $result['user'];
                // 🌟 เช็คสถานะระบบก่อนให้เข้าใช้งาน
                $stmt = $this->db->prepare("SELECT maintenance_mode FROM system_settings WHERE id = 1");
                $stmt->execute();
                $setting = $stmt->fetch(PDO::FETCH_ASSOC);

                // ถ้า maintenance_mode = 1 (เปิดโหมดปรับปรุง) และไม่ใช่ Admin (role != 9)
                if ($setting && $setting['maintenance_mode'] == 1 && $user['role'] != 9) {
                    SecurityAudit::record('LOGIN', 'AUTH', 'maintenance_denied', $user['id']);
                    http_response_code(403); // ส่ง HTTP 403 Forbidden
                    echo json_encode([
                        "error" => "MAINTENANCE", 
                        "message" => "ระบบกำลังปิดปรับปรุงชั่วคราว (Maintenance Mode) ผู้ดูแลระบบกำลังดำเนินการแก้ไข โปรดเข้าใช้งานใหม่ในภายหลัง"
                    ]);
                    exit;
                }

                SecurityAudit::setActor($user['id']);
                SecurityAudit::record('LOGIN', 'AUTH', 'success', $user['id']);
                CookieSession::issue($result['token']);
 
                http_response_code(200);
                echo json_encode([
                    "message" => "Login successful.",
                    "user" => $result['user'],
                    "csrf_token" => CookieSession::csrf($result['token'])
                ]);
            } else {
                SecurityAudit::record('LOGIN_FAILED', 'AUTH', 'failure', 'account:' . hash('sha256', $bucket));
                http_response_code(401); // 401 Unauthorized
                echo json_encode(["error" => $result['message']]);
            }
        } else {
            http_response_code(400); // 400 Bad Request
            echo json_encode(["error" => "Incomplete data. Please provide username and password."]);
        }
    }

    // ฟังก์ชันดึงข้อมูลผู้ใช้ปัจจุบัน (ใช้ Token)
    public function getMe() {
        // ใช้ Middleware ตรวจสอบ Token และรับข้อมูลที่ถอดรหัสออกมา
        $userData = AuthMiddleware::checkToken($this->db);
        
        // ถ้าผ่านการตรวจสอบ Token จะได้ข้อมูลผู้ใช้กลับมาใน $userData
        if ($userData) {
            http_response_code(200);
            
            // ตรวจสอบว่า $userData เป็น Array หรือ Object แล้วดึงค่าให้ถูกต้อง
            if (is_array($userData)) {
                $user_id = $userData['id'] ?? null;
                $username = $userData['username'] ?? null;
                $role = $userData['role'] ?? null;
            } else {
                $user_id = $userData->id ?? null;
                $username = $userData->username ?? null;
                $role = $userData->role ?? null;
            }

            $profile = (new User($this->db))->getSessionProfile($user_id) ?: [];
            $fullname = trim(($profile['prefix_name'] ?? '') . ($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')) ?: $username;
            echo json_encode([
                "success" => true,
                "user_id" => $user_id,
                "username" => $username,
                "role" => $role,
                "csrf_token" => CookieSession::csrf($_COOKIE[CookieSession::NAME]),
                "user" => ["id" => $user_id, "username" => $username, "role" => $role,
                    "avatar" => $userData['avatar'] ?? null,
                    "fullname" => $fullname]
            ]);
        }
        exit;
    }
}
?>
