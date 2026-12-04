<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/Services/LoginRateLimiter.php';
if (PHP_SAPI !== 'cli' || count($argv) !== 4) exit(2);
[$script, $directory, $worker, $mode] = $argv;
$deadline = microtime(true) + 10;
while (!is_file($directory . '/start')) {
    if (microtime(true) > $deadline) exit(3);
    clearstatcache(true, $directory . '/start');
    usleep(1000);
}
$limiter = new LoginRateLimiter($directory);
$accepted = 0;
for ($i = 0; $i < 20; $i++) {
    $account = $mode === 'account' ? 'shared-account' : 'worker-' . $worker . '-' . $i;
    $ip = $mode === 'account' ? '192.0.2.' . ((int)$worker + 1) : '192.0.2.10';
    $accepted += (int)$limiter->attempt($ip, $account);
}
echo json_encode(['accepted' => $accepted], JSON_THROW_ON_ERROR);
