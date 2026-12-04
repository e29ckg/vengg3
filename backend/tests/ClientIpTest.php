<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/Services/ClientIp.php';
require_once __DIR__ . '/../src/Services/LoginRateLimiter.php';

final class ClientIpTest extends TestCase
{
    public function testDirectClientsCannotSpoofHeaders(): void
    {
        $server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1'];
        self::assertSame('192.0.2.10', ClientIp::resolve($server));
        self::assertSame('192.0.2.10', ClientIp::resolve($server, '192.0.2.11'));
        self::assertSame('192.0.2.10', ClientIp::resolve($server, '*'));
    }

    public function testOnlyOneValidAddressFromTrustedPeerIsAccepted(): void
    {
        $server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1'];
        self::assertSame('198.51.100.1', ClientIp::resolve($server, '192.0.2.11, 192.0.2.10'));
        foreach (['198.51.100.1, 203.0.113.1', 'unknown', '198.51.100.1:80', "198.51.100.1\r\n", ['198.51.100.1'], ''] as $invalid) {
            $server['HTTP_X_FORWARDED_FOR'] = $invalid;
            self::assertSame('192.0.2.10', ClientIp::resolve($server, '192.0.2.10'));
        }
        self::assertSame('unknown', ClientIp::resolve(['HTTP_X_FORWARDED_FOR' => '198.51.100.1'], '192.0.2.10'));
    }

    public function testDockerDnsTrustFollowsRecreatedProxyAndFailsClosed(): void
    {
        $server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1'];
        $lookup = static function (string $host): array {
            self::assertSame('frontend', $host);
            return ['192.0.2.10'];
        };
        self::assertSame('198.51.100.1', ClientIp::resolve($server, 'frontend', $lookup));
        self::assertSame('192.0.2.10', ClientIp::resolve($server, 'frontend', static fn() => ['192.0.2.11']));
        self::assertSame('192.0.2.10', ClientIp::resolve($server, 'frontend', static fn() => false));
    }

    public function testIpv6AndMappedAddressesHaveCanonicalBuckets(): void
    {
        self::assertSame('2001:db8::1', ClientIp::resolve(['REMOTE_ADDR' => '2001:0db8:0:0:0:0:0:1']));
        self::assertSame('192.0.2.10', ClientIp::resolve(['REMOTE_ADDR' => '::ffff:192.0.2.10']));
        self::assertSame('198.51.100.1', ClientIp::resolve([
            'REMOTE_ADDR' => '::ffff:192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '::ffff:198.51.100.1',
        ], '192.0.2.10'));
    }

    public function testOneProxiedClientCannotExhaustAnotherClientsIpQuota(): void
    {
        $directory = sys_get_temp_dir() . '/vengg-client-ip-' . bin2hex(random_bytes(8));
        $limiter = new LoginRateLimiter($directory);
        $server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1'];
        try {
            $ip = ClientIp::resolve($server, '192.0.2.10');
            for ($i = 0; $i < 60; $i++) self::assertTrue($limiter->attempt($ip, 'unknown-' . $i));
            self::assertFalse($limiter->attempt($ip, 'other'));
            $server['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
            self::assertTrue($limiter->attempt(ClientIp::resolve($server, '192.0.2.10'), 'legitimate'));
        } finally {
            foreach (glob($directory . '/*') as $file) unlink($file);
            rmdir($directory);
        }
    }
}
