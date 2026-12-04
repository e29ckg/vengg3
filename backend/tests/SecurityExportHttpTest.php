<?php
use PHPUnit\Framework\TestCase;

final class SecurityExportHttpTest extends TestCase
{
    public function testBackupHeadersCleanupAndUserAuditThroughHttp(): void
    {
        $root = sys_get_temp_dir() . '/vengg-export-http-' . bin2hex(random_bytes(8));
        mkdir($root . '/backend/public/uploads/avatars', 0750, true);
        file_put_contents($root . '/backend/public/uploads/avatars/avatar.png', 'fixture-image');
        $socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
        self::assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $environment = getenv();
        $environment['SECURITY_EXPORT_FIXTURE'] = $root;
        $process = proc_open([PHP_BINARY, '-d', 'open_basedir=' . ini_get('open_basedir'),
            '-d', 'sys_temp_dir=' . sys_get_temp_dir(), '-d', 'display_errors=0', '-S', $address,
            '-t', $root . '/backend/public', __DIR__ . '/fixtures/security-export-router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']],
            $pipes, null, $environment, ['bypass_shell' => true]);
        self::assertIsResource($process);
        fclose($pipes[0]);
        try {
            $ready = false;
            for ($i = 0; $i < 100; $i++) {
                $connection = @stream_socket_client('tcp://' . $address, $error, $message, 0.1);
                if ($connection) { fclose($connection); $ready = true; break; }
                usleep(50000);
            }
            self::assertTrue($ready, 'Fixture server did not start');
            $request = static function (string $action, ?array $body = null, ?string $token = null, $csrf = true, ?string $origin = null) use ($address): array {
                $curl = curl_init('http://' . $address . '/?action=' . $action);
                curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
                $requestHeaders = ['Content-Type: application/json', 'X-Requested-With: XMLHttpRequest'];
                if ($origin !== null) $requestHeaders[] = 'Origin: ' . $origin;
                if ($token !== null) {
                    $requestHeaders[] = 'Cookie: vengg3_session=' . rawurlencode($token);
                    if ($csrf !== false) $requestHeaders[] = 'X-CSRF-Token: ' . ($csrf === true ? hash_hmac('sha256', 'vengg3-csrf-v1', $token) : $csrf);
                }
                curl_setopt($curl, CURLOPT_HTTPHEADER, $requestHeaders);
                if ($body !== null) curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)]);
                $raw = curl_exec($curl);
                self::assertNotFalse($raw, curl_error($curl));
                $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
                $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
                unset($curl);
                return [$status, strtolower(substr($raw, 0, $size)), substr($raw, $size)];
            };
            [$status, $headers, $body] = $request('sql');
            self::assertSame(200, $status);
            self::assertStringContainsString('cache-control: no-store, private', $headers);
            self::assertSame('-- fixture SQL only', $body);
            [$status, $headers, $body] = $request('zip');
            self::assertSame(200, $status);
            self::assertStringContainsString('content-type: application/zip', $headers);
            self::assertStringContainsString('cache-control: no-store, private', $headers);
            self::assertStringStartsWith('PK', $body);
            self::assertSame([], glob($root . '/backend/storage/backups/*'));
            self::assertDirectoryDoesNotExist($root . '/backend/public/uploads/backups');
            [$status, $headers, $body] = $request('fail-stream');
            self::assertSame(500, $status);
            self::assertStringContainsString('content-type: application/json', $headers);
            self::assertStringContainsString('cache-control: no-store, private', $headers);
            self::assertArrayHasKey('error', json_decode($body, true));
            self::assertSame([], glob($root . '/backend/storage/backups/*'));
            self::assertSame(200, $request('user-status', ['id' => 'user', 'status' => 0, 'password' => 'do-not-log'])[0]);
            self::assertSame(409, $request('user-status', ['id' => 'last-admin', 'status' => 0])[0]);
            $db = new PDO('sqlite:' . $root . '/audit.sqlite');
            $rows = $db->query('SELECT * FROM system_logs')->fetchAll(PDO::FETCH_ASSOC);
            self::assertCount(8, $rows);
            $outcomes = array_map(static fn($row) => json_decode($row['new_data'], true)['outcome'], $rows);
            self::assertSame(['started', 'streamed', 'started', 'streamed', 'started', 'failure', 'success', 'denied'], $outcomes);
            self::assertSame('fixture-admin', $rows[6]['user_id']);
            self::assertStringNotContainsString('do-not-log', json_encode($rows));
            self::assertSame('USER_STATUS', $rows[7]['action']);
            self::assertSame(201, $request('user-create', ['username' => 'fixture', 'password' => 'do-not-log', 'first_name' => 'Fixture', 'role' => 1])[0]);
            self::assertSame(200, $request('user-update', ['id' => 'user', 'first_name' => 'Fixture', 'role' => 9, 'bank_account' => 'do-not-log'])[0]);
            self::assertSame(200, $request('user-delete', ['id' => 'user'])[0]);
            self::assertSame(409, $request('user-delete', ['id' => 'last-admin'])[0]);
            self::assertSame(400, $request('update-invalid', ['latest' => 'do-not-log'])[0]);
            [$status, $headers, $body] = $request('login', ['username' => 'fixture-user', 'password' => 'wrong-do-not-log']);
            self::assertSame(401, $status);
            [$status, $headers, $body] = $request('login', ['username' => 'fixture-user', 'password' => 'Fixture-login-password!']);
            self::assertSame(200, $status);
            self::assertMatchesRegularExpression('/x-request-id: [a-f0-9]{32}/', $headers);
            self::assertArrayNotHasKey('token', json_decode($body, true));
            self::assertMatchesRegularExpression('/set-cookie: vengg3_session=[^;]+;[^\r\n]*httponly[^\r\n]*samesite=strict/', $headers);
            preg_match('/set-cookie: vengg3_session=([^;]*)/', $headers, $cookie);
            $token = rawurldecode($cookie[1]);
            self::assertSame(403, $request('protected', [], $token, false)[0]);
            self::assertSame(403, $request('protected', [], $token, 'wrong-csrf')[0]);
            self::assertSame(403, $request('protected', [], $token, true, 'https://attacker.invalid')[0]);
            self::assertSame(200, $request('protected', [], $token)[0]);
            self::assertSame(200, $request('me', null, $token)[0]);
            self::assertSame(200, $request('logout', [], $token)[0]);
            self::assertSame(401, $request('logout', [], $token)[0]);
            for ($i = 0; $i < 10; $i++) self::assertSame(401, $request('login', ['username' => 'fixture-user', 'password' => 'wrong-do-not-log'])[0]);
            for ($i = 0; $i < 3; $i++) self::assertSame(429, $request('login', ['username' => 'fixture-user', 'password' => 'wrong-do-not-log'])[0]);
            $rows = $db->query('SELECT * FROM system_logs')->fetchAll(PDO::FETCH_ASSOC);
            self::assertSame(1, count(array_filter($rows, static fn($row) => $row['action'] === 'LOGIN_LIMITED')));
            $login = array_values(array_filter($rows, static fn($row) => $row['action'] === 'LOGIN'));
            self::assertSame('fixture-user', $login[0]['user_id']);
            self::assertStringNotContainsString('do-not-log', json_encode($rows));
            self::assertStringNotContainsString('Fixture-login-password!', json_encode($rows));
            self::assertStringNotContainsString($token, json_encode($rows));
            $events = array_column($rows, 'action');
            foreach (['USER_CREATE', 'USER_UPDATE', 'USER_DELETE', 'PROGRAM_UPDATE', 'LOGIN_FAILED', 'LOGIN', 'LOGOUT'] as $event) self::assertContains($event, $events);
            $db = null;
        } finally {
            $db = null;
            proc_terminate($process);
            proc_close($process);
            $resolved = realpath($root);
            if ($resolved === false || dirname($resolved) !== realpath(sys_get_temp_dir()) || !str_starts_with(basename($resolved), 'vengg-export-http-')) throw new RuntimeException('Unexpected fixture path');
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            rmdir($root);
        }
    }
}
