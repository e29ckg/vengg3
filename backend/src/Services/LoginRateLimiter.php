<?php
declare(strict_types=1);

final class LoginRateLimiter
{
    private $clock;
    private bool $auditRejection = false;
    public function shouldAuditRejection(): bool { return $this->auditRejection; }
    public function __construct(private string $directory, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn(): int => time();
    }

    private function readState($handle, int $window, int $now): array
    {
        rewind($handle);
        $stored = json_decode(stream_get_contents($handle, 2048), true);
        return is_array($stored) && is_int($stored['until'] ?? null) && $stored['until'] > $now &&
            is_int($stored['count'] ?? null) && $stored['count'] >= 0
            ? $stored : ['count' => 0, 'until' => $now + $window];
    }

    private function writeState($handle, array $state): void
    {
        $json = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Login limiter write failed');
        }
    }

    private function cleanupExpired(int $now): void
    {
        foreach (new DirectoryIterator($this->directory) as $file) {
            if ($file->isLink() || !$file->isFile() || !preg_match('/\A(?:account|ip)-[a-f0-9]{64}\.json\z/', $file->getFilename())) continue;
            $stored = json_decode(file_get_contents($file->getPathname(), false, null, 0, 2048), true);
            $expired = is_array($stored) && is_int($stored['until'] ?? null)
                ? $stored['until'] <= $now : $file->getMTime() <= $now - 900;
            if ($expired && !@unlink($file->getPathname())) error_log('Login limiter cleanup incomplete');
        }
    }

    private function mutate(string $ip, string $username, bool $success): bool
    {
        $this->auditRejection = false;
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) throw new RuntimeException('Login limiter storage unavailable');
        // All operations, including cleanup, use this permanent directory lock.
        // Never unlink it: deleting a locked bucket can split active counters.
        $lock = @fopen($this->directory . '/limiter.lock', 'c+');
        if (!$lock) throw new RuntimeException('Login limiter storage unavailable');
        $handles = [];
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Login limiter lock unavailable');
            $now = ($this->clock)();
            rewind($lock);
            $lastCleanup = stream_get_contents($lock, 32);
            if ($lastCleanup === '' || (int)$lastCleanup + 60 <= $now || (int)$lastCleanup > $now) {
                $this->cleanupExpired($now);
                rewind($lock);
                $stamp = (string)$now;
                if (!ftruncate($lock, 0) || fwrite($lock, $stamp) !== strlen($stamp) || !fflush($lock)) throw new RuntimeException('Login limiter write failed');
            }
            $ipHandle = @fopen($this->directory . '/ip-' . hash('sha256', $ip) . '.json', 'c+');
            if (!$ipHandle) throw new RuntimeException('Login limiter storage unavailable');
            $handles[] = $ipHandle;
            $ipState = $this->readState($ipHandle, 300, $now);
            // Reject before creating account files, even for previously unseen names.
            if (!$success && $ipState['count'] >= 60) {
                if (empty($ipState['rejection_logged'])) {
                    $ipState['rejection_logged'] = true;
                    $this->writeState($ipHandle, $ipState);
                    $this->auditRejection = true;
                }
                return false;
            }
            $ipState['count'] = $success ? max(0, $ipState['count'] - 1) : $ipState['count'] + 1;
            $this->writeState($ipHandle, $ipState);

            $accountHandle = @fopen($this->directory . '/account-' . hash('sha256', strtolower($username)) . '.json', 'c+');
            if (!$accountHandle) throw new RuntimeException('Login limiter storage unavailable');
            $handles[] = $accountHandle;
            $accountState = $this->readState($accountHandle, 900, $now);
            if (!$success && $accountState['count'] >= 10) {
                if (empty($accountState['rejection_logged'])) {
                    $accountState['rejection_logged'] = true;
                    $this->writeState($accountHandle, $accountState);
                    $this->auditRejection = true;
                }
                return false;
            }
            $accountState['count'] = $success ? 0 : $accountState['count'] + 1;
            if ($success) $accountState['rejection_logged'] = false;
            $this->writeState($accountHandle, $accountState);
            return true;
        } finally {
            foreach ($handles as $handle) fclose($handle);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    public function attempt(string $ip, string $username): bool { return $this->mutate($ip, $username, false); }
    public function succeeded(string $ip, string $username): void { $this->mutate($ip, $username, true); }
}
