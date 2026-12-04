<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/LogModel.php';
require_once __DIR__ . '/ClientIp.php';

final class SecurityAudit
{
    private static ?PDO $db = null;
    private static ?string $actor = null;
    private static string $requestId = '';

    public static function initialize(?PDO $db): void
    {
        self::$db = $db;
        self::$actor = null;
        self::$requestId = bin2hex(random_bytes(16));
        if (!headers_sent()) header('X-Request-ID: ' . self::$requestId);
    }

    public static function setActor($id): void
    {
        self::$actor = is_scalar($id) ? substr((string)$id, 0, 36) : null;
    }

    public static function record(string $event, string $module, string $outcome, $target = null, array $details = []): void
    {
        if (self::$db === null) return;
        // Record an allowlist, never raw request bodies, exception messages or headers.
        $safe = [];
        foreach (['role', 'status'] as $key) {
            if (isset($details[$key]) && is_scalar($details[$key]) && preg_match('/\A[0-9]{1,2}\z/', (string)$details[$key])) $safe[$key] = (int)$details[$key];
        }
        if (in_array($details['format'] ?? null, ['sql', 'zip'], true)) $safe['format'] = $details['format'];
        if (is_string($details['expected_commit'] ?? null) && preg_match('/\A[a-f0-9]{40}\z/', $details['expected_commit'])) $safe['expected_commit'] = $details['expected_commit'];
        $target = is_scalar($target) && preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/', (string)$target) ? (string)$target : null;
        $metadata = ['outcome' => $outcome, 'target_id' => $target, 'request_id' => self::$requestId,
            'client_ip' => ClientIp::resolve($_SERVER, getenv('TRUSTED_PROXIES') ?: ''),
            'occurred_at' => gmdate(DATE_ATOM), 'details' => $safe];
        $description = $event . ' ' . $outcome . ($target !== null ? ' target=' . $target : '') . ' request=' . self::$requestId;
        try {
            if (!(new LogModel(self::$db))->addLog(self::$actor, $event, $module, $description, null, $metadata)) throw new RuntimeException('Audit write failed');
        } catch (Throwable $error) {
            // Keep the operation's result intact; make the audit outage visible.
            error_log('Security audit unavailable: ' . $event . ' request=' . self::$requestId);
        }
    }
}
