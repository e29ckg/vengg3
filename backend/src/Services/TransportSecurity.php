<?php
declare(strict_types=1);
require_once __DIR__ . '/ClientIp.php';

final class TransportSecurity
{
    public static function https(array $server): bool
    {
        if (($server['HTTPS'] ?? '') === 'on') return true;
        return ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' &&
            ClientIp::isTrustedPeer($server['REMOTE_ADDR'] ?? '', getenv('TRUSTED_PROXIES') ?: '');
    }

    public static function origin(array $server): string
    {
        $configured = getenv('APP_PUBLIC_ORIGIN') ?: '';
        if ($configured !== '') {
            if (!preg_match('~\Ahttps://(?:[a-zA-Z0-9.-]+|\[[a-fA-F0-9:]+\])(?::[0-9]{1,5})?\z~', $configured)) throw new RuntimeException('Invalid APP_PUBLIC_ORIGIN');
            return strtolower($configured);
        }
        $host = $server['HTTP_HOST'] ?? '';
        if (!is_string($host) || !preg_match('/\A(?:[a-zA-Z0-9.-]+|\[[a-fA-F0-9:]+\])(?::[0-9]{1,5})?\z/', $host)) throw new RuntimeException('Invalid HTTP host');
        return (self::https($server) ? 'https://' : 'http://') . strtolower($host);
    }

    public static function allowed(array $server): bool
    {
        if (self::https($server)) return true;
        if (getenv('APP_PUBLIC_ORIGIN')) return false;
        // Plain HTTP is restricted to local development. Docker also binds its
        // published HTTP port to loopback and explicitly opts into this case.
        $host = parse_url(self::origin($server), PHP_URL_HOST);
        if (!in_array(trim($host ?? '', '[]'), ['localhost','127.0.0.1','::1'], true)) return false;
        $peer = $server['REMOTE_ADDR'] ?? '';
        return in_array($peer, ['127.0.0.1','::1','::ffff:127.0.0.1'], true) ||
            (getenv('ALLOW_LOCAL_HTTP_PROXY') === '1' && ClientIp::isTrustedPeer($peer, getenv('TRUSTED_PROXIES') ?: ''));
    }

    public static function writeOriginAllowed(array $server): bool
    {
        $origin = $server['HTTP_ORIGIN'] ?? null;
        if ($origin !== null) {
            if (!is_string($origin)) return false;
            $allowed = array_filter(array_map('trim', explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: '')));
            return $origin === self::origin($server) || in_array($origin, $allowed, true);
        }
        if (($server['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') return false;
        return ($server['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' ||
            ($server['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }
}
