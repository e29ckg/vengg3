<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/Services/LoginRateLimiter.php';

final class LoginRateLimiterTest extends TestCase
{
    private string $directory;
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/vengg-rate-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0750);
    }
    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') as $file) unlink($file);
        rmdir($this->directory);
    }
    private function path(string $type, string $key): string
    {
        return $this->directory . '/' . $type . '-' . hash('sha256', $key) . '.json';
    }

    public function testBlockedIpCannotCreateMoreAccountFiles(): void
    {
        $limiter = new LoginRateLimiter($this->directory);
        for ($i = 0; $i < 60; $i++) self::assertTrue($limiter->attempt('192.0.2.10', 'unknown-' . $i));
        $before = count(glob($this->directory . '/*'));
        for ($i = 60; $i < 100; $i++) self::assertFalse($limiter->attempt('192.0.2.10', 'unknown-' . $i));
        self::assertSame($before, count(glob($this->directory . '/*')));
    }

    public function testBlockedAccountsStillConsumeIpQuota(): void
    {
        $limiter = new LoginRateLimiter($this->directory);
        for ($i = 0; $i < 10; $i++) self::assertTrue($limiter->attempt('192.0.2.10', 'alice'));
        for ($i = 10; $i < 60; $i++) self::assertFalse($limiter->attempt('192.0.2.10', 'alice'));
        self::assertFalse($limiter->attempt('192.0.2.10', 'new-account'));
        self::assertFileDoesNotExist($this->path('account', 'new-account'));
    }

    public function testExpiryCleanupPreservesLiveCountersAndUnrelatedFiles(): void
    {
        $now = time();
        $limiter = new LoginRateLimiter($this->directory, static function () use (&$now): int { return $now; });
        self::assertTrue($limiter->attempt('192.0.2.10', 'alice'));
        $expired = $this->path('account', 'expired');
        $oldEmpty = $this->path('account', 'legacy-empty');
        $newEmpty = $this->path('account', 'recent-empty');
        file_put_contents($expired, json_encode(['until' => $now, 'count' => 10]));
        file_put_contents($oldEmpty, ''); touch($oldEmpty, $now - 901);
        file_put_contents($newEmpty, '');
        file_put_contents($this->directory . '/unrelated.json', '{}');
        $now += 61;
        self::assertTrue($limiter->attempt('192.0.2.11', 'bob'));
        self::assertFileDoesNotExist($expired);
        self::assertFileDoesNotExist($oldEmpty);
        self::assertFileExists($newEmpty);
        self::assertFileExists($this->directory . '/unrelated.json');
        self::assertFileExists($this->path('account', 'alice'));
        for ($i = 1; $i < 10; $i++) self::assertTrue($limiter->attempt('192.0.2.10', 'alice'));
        self::assertFalse($limiter->attempt('192.0.2.10', 'alice'));
        $now += 900;
        self::assertTrue($limiter->attempt('192.0.2.10', 'alice'));
        self::assertFileDoesNotExist($this->path('account', 'bob'));
        self::assertFileDoesNotExist($newEmpty);
    }

    private function concurrentAttempts(string $mode): int
    {
        $processes = [];
        try {
            for ($i = 0; $i < 4; $i++) {
                $process = proc_open([PHP_BINARY, '-d', 'open_basedir=' . ini_get('open_basedir'),
                    '-d', 'disable_functions=' . ini_get('disable_functions'), '-d', 'sys_temp_dir=' . sys_get_temp_dir(),
                    __DIR__ . '/fixtures/login-rate-worker.php', $this->directory, (string)$i, $mode],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->directory . '/worker-' . $i . '.log', 'a']],
                    $pipes, null, null, ['bypass_shell' => true]);
                self::assertIsResource($process);
                fclose($pipes[0]);
                $processes[] = [$process, $pipes[1]];
            }
            file_put_contents($this->directory . '/start', 'go');
            $accepted = 0;
            foreach ($processes as [$process, $pipe]) {
                stream_set_timeout($pipe, 15);
                $output = stream_get_contents($pipe);
                self::assertFalse(stream_get_meta_data($pipe)['timed_out']);
                $accepted += json_decode($output, true, 512, JSON_THROW_ON_ERROR)['accepted'];
            }
            return $accepted;
        } finally {
            foreach ($processes as [$process, $pipe]) {
                fclose($pipe);
                if (proc_get_status($process)['running']) proc_terminate($process);
                proc_close($process);
            }
        }
    }

    public function testConcurrentRequestsKeepAccountLimitAcrossIps(): void
    {
        // The first worker also sweeps an expired bucket while peers are waiting.
        file_put_contents($this->path('account', 'expired'), '{"until":1,"count":10}');
        self::assertSame(10, $this->concurrentAttempts('account'));
        self::assertFileDoesNotExist($this->path('account', 'expired'));
    }

    public function testConcurrentRequestsKeepIpLimitWithoutCreatingRejectedNames(): void
    {
        self::assertSame(60, $this->concurrentAttempts('ip'));
        self::assertCount(60, glob($this->directory . '/account-*.json'));
    }
}
