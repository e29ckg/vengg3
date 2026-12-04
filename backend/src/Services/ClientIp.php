<?php
declare(strict_types=1);

final class ClientIp
{
    public static function resolve(array $server, string $trustedProxies = '', ?callable $lookup = null): string
    {
        $peer = self::normalize($server['REMOTE_ADDR'] ?? null);
        if ($peer === null) return 'unknown';
        // The edge must overwrite X-Forwarded-For with one validated client IP.
        // Never interpret a client-supplied chain or trust headers by default.
        $forwarded = self::normalize($server['HTTP_X_FORWARDED_FOR'] ?? null);
        if ($forwarded === null) return $peer;
        return self::isTrustedPeer($peer, $trustedProxies, $lookup) ? $forwarded : $peer;
    }

    public static function isTrustedPeer(string $peer, string $trustedProxies, ?callable $lookup = null): bool
    {
        $peer = self::normalize($peer);
        if ($peer === null) return false;
        foreach (explode(',', $trustedProxies) as $entry) {
            $entry = trim($entry);
            $address = self::normalize($entry);
            if ($address !== null) {
                if ($address === $peer) return true;
                continue;
            }
            // DNS names are administrator configuration, never request input.
            // Docker service DNS tracks the frontend IP after recreation.
            if ($entry === '' || strlen($entry) > 253 || !filter_var($entry, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) continue;
            $addresses = $lookup !== null ? $lookup($entry) : @gethostbynamel($entry);
            foreach (is_array($addresses) ? $addresses : [] as $candidate) {
                if (self::normalize($candidate) === $peer) return true;
            }
        }
        return false;
    }

    private static function normalize($value): ?string
    {
        if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_IP)) return null;
        $packed = inet_pton($value);
        // IPv4-mapped IPv6 must share a bucket with the corresponding IPv4.
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $packed = substr($packed, 12);
        }
        return inet_ntop($packed);
    }
}
