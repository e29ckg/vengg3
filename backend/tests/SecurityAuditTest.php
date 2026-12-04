<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/Services/SecurityAudit.php';
require_once __DIR__ . '/../src/Services/LoginRateLimiter.php';

final class SecurityAuditTest extends TestCase
{
    private PDO $db;
    private array $server;
    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE system_logs (user_id TEXT, action TEXT, module TEXT, description TEXT, old_data TEXT, new_data TEXT)');
        SecurityAudit::initialize($this->db);
    }
    protected function tearDown(): void
    {
        SecurityAudit::initialize(null);
        $_SERVER = $this->server;
    }
    public function testRecordsIdentityContextAndOnlyAllowedDetails(): void
    {
        SecurityAudit::setActor('admin-id');
        SecurityAudit::record('USER_UPDATE', 'USER', 'success', 'target-id', [
            'role' => '9', 'status' => 10, 'password' => 'secret-value', 'bot_token' => 'secret-token',
            'bank_account' => 'secret-bank', 'phone' => 'secret-phone', 'first_name' => 'secret-name',
            'nested' => ['private_key' => 'secret-key'],
        ]);
        $row = $this->db->query('SELECT * FROM system_logs')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('admin-id', $row['user_id']);
        $metadata = json_decode($row['new_data'], true);
        self::assertSame(['role' => 9, 'status' => 10], $metadata['details']);
        self::assertSame('target-id', $metadata['target_id']);
        self::assertSame('success', $metadata['outcome']);
        self::assertSame(ClientIp::resolve($_SERVER, getenv('TRUSTED_PROXIES') ?: ''), $metadata['client_ip']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $metadata['request_id']);
        self::assertStringContainsString($metadata['request_id'], $row['description']);
        self::assertStringNotContainsString('secret-', json_encode($row));
    }
    public function testNewRequestClearsActorAndGeneratesNewId(): void
    {
        SecurityAudit::setActor('admin');
        SecurityAudit::record('LOGOUT', 'AUTH', 'success', 'admin');
        SecurityAudit::initialize($this->db);
        SecurityAudit::record('LOGIN_FAILED', 'AUTH', 'failure', "injected\nsecret");
        $rows = $this->db->query('SELECT * FROM system_logs')->fetchAll(PDO::FETCH_ASSOC);
        self::assertNull($rows[1]['user_id']);
        $first = json_decode($rows[0]['new_data'], true);
        $second = json_decode($rows[1]['new_data'], true);
        self::assertNotSame($first['request_id'], $second['request_id']);
        self::assertNull($second['target_id']);
        self::assertStringNotContainsString('injected', $rows[1]['description']);
    }
    public function testAuditFailureDoesNotChangeOperationOutcome(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'audit-error-');
        $previous = ini_get('error_log');
        ini_set('error_log', $path);
        try {
            $this->db->exec('DROP TABLE system_logs');
            SecurityAudit::record('USER_DELETE', 'USER', 'success', 'user-id');
            $fallback = file_get_contents($path);
            self::assertStringContainsString('Security audit unavailable: USER_DELETE request=', $fallback);
            self::assertStringNotContainsString('SQLSTATE', $fallback);
        } finally { ini_set('error_log', $previous); unlink($path); }
    }
    public function testRateLimitRejectionIsAuditableOncePerWindow(): void
    {
        $directory = sys_get_temp_dir() . '/vengg-audit-limit-' . bin2hex(random_bytes(8));
        $now = time();
        $limiter = new LoginRateLimiter($directory, static function () use (&$now): int { return $now; });
        try {
            for ($i = 0; $i < 10; $i++) self::assertTrue($limiter->attempt('192.0.2.1', 'alice'));
            self::assertFalse($limiter->attempt('192.0.2.1', 'alice'));
            self::assertTrue($limiter->shouldAuditRejection());
            self::assertFalse($limiter->attempt('192.0.2.1', 'alice'));
            self::assertFalse($limiter->shouldAuditRejection());
            $now += 901;
            for ($i = 0; $i < 10; $i++) self::assertTrue($limiter->attempt('192.0.2.1', 'alice'));
            self::assertFalse($limiter->attempt('192.0.2.1', 'alice'));
            self::assertTrue($limiter->shouldAuditRejection());
        } finally {
            foreach (glob($directory . '/*') as $path) unlink($path);
            rmdir($directory);
        }
    }
}
