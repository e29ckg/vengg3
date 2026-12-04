<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/Services/CookieSession.php';

final class CookieSessionTest extends TestCase
{
    private array $environment;
    protected function setUp(): void
    {
        foreach (['TRUSTED_PROXIES','APP_PUBLIC_ORIGIN','ALLOW_LOCAL_HTTP_PROXY','SESSION_COOKIE_PATH','CORS_ALLOWED_ORIGINS'] as $key) {
            $this->environment[$key] = getenv($key); putenv($key);
        }
    }
    protected function tearDown(): void
    {
        foreach ($this->environment as $key => $value) $value === false ? putenv($key) : putenv($key . '=' . $value);
    }
    public function testHttpsIsRequiredOutsideLoopbackAndForwardedProtoNeedsTrustedPeer(): void
    {
        $server = ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_HOST' => 'example.test', 'HTTP_X_FORWARDED_PROTO' => 'https'];
        self::assertFalse(TransportSecurity::allowed($server));
        putenv('TRUSTED_PROXIES=192.0.2.10');
        self::assertTrue(TransportSecurity::allowed($server));
        self::assertTrue(CookieSession::options($server)['secure']);
        $server['HTTP_X_FORWARDED_PROTO'] = 'https,http';
        self::assertFalse(TransportSecurity::https($server));
        $server = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost'];
        self::assertTrue(TransportSecurity::allowed($server));
        putenv('APP_PUBLIC_ORIGIN=https://localhost');
        self::assertFalse(TransportSecurity::allowed($server));
        $server['HTTPS'] = 'on';
        self::assertTrue(TransportSecurity::allowed($server));
    }
    public function testCookieIsHostOnlyHttpOnlyStrictAndScopedToApplication(): void
    {
        $options = CookieSession::options(['HTTPS' => 'on', 'REQUEST_URI' => '/vengg3/api/?route=auth/me']);
        self::assertSame('/vengg3/', $options['path']);
        self::assertTrue($options['secure']);
        self::assertTrue($options['httponly']);
        self::assertSame('Strict', $options['samesite']);
        self::assertArrayNotHasKey('domain', $options);
        self::assertSame('/', CookieSession::options(['REQUEST_URI' => '/api/'])['path']);
    }
    public function testLegacyCredentialCannotBeReusedAsCookieAfterMigration(): void
    {
        $legacy = 'v1.' . time() . '.' . bin2hex(random_bytes(32));
        self::assertFalse(SessionSecurity::valid($legacy));
        self::assertTrue(SessionSecurity::valid(SessionSecurity::issue()));
    }
    public function testCsrfBoundToSessionAndOriginAndReadRequestsDoNotMutate(): void
    {
        $first = SessionSecurity::issue(); $second = SessionSecurity::issue();
        $server = ['REQUEST_METHOD' => 'POST', 'HTTPS' => 'on', 'HTTP_HOST' => 'localhost', 'HTTP_ORIGIN' => 'https://localhost'];
        self::assertFalse(CookieSession::csrfValid($server, $first));
        $server['HTTP_X_CSRF_TOKEN'] = CookieSession::csrf($second);
        self::assertFalse(CookieSession::csrfValid($server, $first));
        $server['HTTP_X_CSRF_TOKEN'] = CookieSession::csrf($first);
        self::assertTrue(CookieSession::csrfValid($server, $first));
        $server['HTTP_ORIGIN'] = 'https://attacker.invalid';
        self::assertFalse(CookieSession::csrfValid($server, $first));
        $server['REQUEST_METHOD'] = 'GET';
        self::assertTrue(CookieSession::csrfValid($server, $first));
    }
    public function testLoginOriginCannotBeBypassedWithNullOriginOrCrossSiteMetadata(): void
    {
        $server = ['HTTP_HOST' => 'localhost', 'HTTPS' => 'on', 'HTTP_ORIGIN' => 'null'];
        self::assertFalse(TransportSecurity::writeOriginAllowed($server));
        unset($server['HTTP_ORIGIN']);
        self::assertFalse(TransportSecurity::writeOriginAllowed($server));
        $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        self::assertTrue(TransportSecurity::writeOriginAllowed($server));
        $server['HTTP_SEC_FETCH_SITE'] = 'cross-site';
        self::assertFalse(TransportSecurity::writeOriginAllowed($server));
    }
}
