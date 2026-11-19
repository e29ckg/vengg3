<?php
declare(strict_types=1);
// Isolated HTTP tests: no MySQL connection, system services or production files.
$root = dirname(__DIR__, 2);
$fixture = sys_get_temp_dir() . '/vengg3-web-test-' . bin2hex(random_bytes(6));
mkdir($fixture . '/deploy/native', 0750, true);
mkdir($fixture . '/backend/src/config', 0750, true);
mkdir($fixture . '/backend/storage/install', 0750, true);
mkdir($fixture . '/backend/public/uploads', 0750, true);
copy($root . '/install-native.php', $fixture . '/install-native.php');
copy($root . '/deploy/native/web-checks.php', $fixture . '/deploy/native/web-checks.php');
file_put_contents($fixture . '/router.php', '<?php require __DIR__ . "/install-native.php";');
$socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
if (!$socket) throw new RuntimeException('Cannot allocate test port');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$server = proc_open([PHP_BINARY, '-S', $address, $fixture . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $fixture . '/server.log', 'a'], 2 => ['file', $fixture . '/server.log', 'a']], $pipes, $fixture);
if (!is_resource($server)) throw new RuntimeException('Cannot start fixture server');
fclose($pipes[0]);
$cookie = '';
function webRequest(string $query = '', ?array $data = null, string $host = ''): array
{
    global $address, $cookie;
    $headers = ['Host: ' . ($host ?: $address)];
    if ($cookie !== '') $headers[] = 'Cookie: ' . $cookie;
    if ($data !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    $context = stream_context_create(['http' => ['method' => $data === null ? 'GET' : 'POST',
        'header' => implode("\r\n", $headers), 'content' => $data === null ? '' : http_build_query($data),
        'ignore_errors' => true, 'timeout' => 5]]);
    $body = file_get_contents('http://' . $address . '/vengg3/install-native.php' . $query, false, $context);
    $responseHeaders = $http_response_header ?? [];
    preg_match('/\s(\d{3})\s/', $responseHeaders[0] ?? '', $matches);
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie: ([^;]+)/i', $header, $matchesCookie)) $cookie = $matchesCookie[1];
    }
    return ['status' => (int)($matches[1] ?? 0), 'body' => $body, 'headers' => $responseHeaders];
}
function webAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
try {
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $error, $message, 0.1);
        if ($connection) { fclose($connection); break; }
        usleep(100000);
    }
    webAssert(webRequest('', null, 'untrusted.invalid')['status'] === 403, 'Untrusted Host accepted');
    $page = webRequest();
    webAssert($page['status'] === 200, 'Installer did not render');
    webAssert(str_contains(implode("\n", $page['headers']), 'no-store'), 'Missing no-store header');
    preg_match('/const token="([a-f0-9]{64})"/', $page['body'], $matches);
    $token = $matches[1] ?? '';
    webAssert($token !== '', 'Missing CSRF token');
    webAssert(webRequest('?action=database', ['token' => 'wrong'])['status'] === 403, 'CSRF bypass');
    webAssert(webRequest('?action=database', ['token' => ['array']])['status'] === 403, 'Malformed CSRF token accepted');
    webAssert(webRequest('?action=finish')['status'] === 403, 'GET mutates installer');
    $report = json_decode(webRequest('?action=check')['body'], true, 512, JSON_THROW_ON_ERROR);
    webAssert($report['ok'] === false && $report['database_ready'] === false, 'Missing prerequisites incorrectly passed');
    $lock = fopen($fixture . '/backend/storage/install/setup.lock', 'c');
    flock($lock, LOCK_EX);
    try { webAssert(webRequest('?action=finish', ['token' => $token])['status'] === 409, 'Concurrent install was accepted'); }
    finally { flock($lock, LOCK_UN); fclose($lock); }
    webAssert(webRequest('?action=database', ['token' => $token])['status'] === 400, 'Installation proceeded without Apache prerequisites');
    webAssert(!is_file($fixture . '/backend/src/config/database.local.php'), 'Unexpected database configuration write');
    webAssert(!is_file($fixture . '/backend/storage/install/installed.lock'), 'Installer finalized without prerequisites');
    // Inject a ready report to test finalization without using a real database.
    file_put_contents($fixture . '/deploy/native/web-checks.php', '<?php function nativeInstallerChecks(string $root): array { return ["ok"=>true,"checks"=>[],"configured"=>true,"database_ready"=>true]; }');
    $existingConfig = '<?php return ["test_fixture" => true];';
    file_put_contents($fixture . '/backend/src/config/database.local.php', $existingConfig);
    webAssert(webRequest('?action=database', ['token' => $token])['status'] === 400, 'Existing configuration was accepted for overwrite');
    webAssert(file_get_contents($fixture . '/backend/src/config/database.local.php') === $existingConfig, 'Existing config changed');
    webAssert(webRequest('?action=finish', ['token' => $token])['status'] === 200, 'Ready installer failed to finish');
    webAssert(is_file($fixture . '/backend/storage/install/installed.lock'), 'Completion lock was not persisted');
    webAssert(webRequest()['status'] === 410, 'Completed installer reopened');
    webAssert(webRequest('?action=database', ['token' => $token])['status'] === 410, 'Completed installer allowed mutation');
    echo "PASS: native installer HTTP, Host/CSRF, prerequisites, concurrent lock and persistent completion lock.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    $resolvedFixture = realpath($fixture);
    $resolvedTemp = realpath(sys_get_temp_dir());
    if ($resolvedFixture === false || $resolvedTemp === false ||
        dirname($resolvedFixture) !== $resolvedTemp || !str_starts_with(basename($resolvedFixture), 'vengg3-web-test-')) {
        throw new RuntimeException('Refusing cleanup outside the test fixture');
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($fixture);
}
