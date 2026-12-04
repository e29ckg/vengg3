<?php
declare(strict_types=1);
require_once __DIR__ . '/SessionSecurity.php';
require_once __DIR__ . '/TransportSecurity.php';

final class CookieSession
{
    public const NAME = 'vengg3_session';
    public static function csrf(string $session): string
    {
        return hash_hmac('sha256', 'vengg3-csrf-v1', $session);
    }
    public static function csrfValid(array $server, string $session): bool
    {
        if (in_array($server['REQUEST_METHOD'] ?? 'GET', ['GET','HEAD','OPTIONS'], true)) return true;
        $header = $server['HTTP_X_CSRF_TOKEN'] ?? null;
        return TransportSecurity::writeOriginAllowed($server) && is_string($header) && hash_equals(self::csrf($session), $header);
    }
    public static function options(array $server): array
    {
        $configured = getenv('SESSION_COOKIE_PATH') ?: '';
        $uri = parse_url($server['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $position = strpos($uri, '/api');
        $path = $configured !== '' ? $configured : ($position === false ? '/' : substr($uri, 0, $position) . '/');
        if (!preg_match('~\A/[a-zA-Z0-9/_-]*\z~', $path) || !str_ends_with($path, '/')) throw new RuntimeException('Invalid session cookie path');
        return ['path' => $path, 'secure' => TransportSecurity::https($server), 'httponly' => true, 'samesite' => 'Strict'];
    }
    public static function issue(string $session): void
    {
        if (!TransportSecurity::allowed($_SERVER)) throw new RuntimeException('HTTPS required');
        if (!setcookie(self::NAME, $session, self::options($_SERVER) + ['expires' => time() + SessionSecurity::TTL])) throw new RuntimeException('Session cookie unavailable');
    }
    public static function clear(): void
    {
        setcookie(self::NAME, '', self::options($_SERVER) + ['expires' => 1]);
    }
}
