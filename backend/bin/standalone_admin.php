<?php
declare(strict_types=1);

// Installer-only CLI: passwords arrive over stdin, never in process arguments.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require_once __DIR__ . '/../src/config/database.php';
require_once __DIR__ . '/../src/Services/AdminBootstrap.php';

try {
    $db = (new Database())->getConnection();
    $exists = (int)$db->query('SELECT COUNT(*) FROM user WHERE role = 9')->fetchColumn() > 0;
    if (($argv[1] ?? '') === '--check') {
        exit($exists ? 0 : 3);
    }
    if (($argv[1] ?? '') !== '--password-stdin') {
        fwrite(STDERR, "Use --check or --password-stdin.\n");
        exit(1);
    }
    if ($exists) {
        fwrite(STDOUT, "Existing administrator preserved.\n");
        exit(0);
    }
    $password = rtrim((string)fgets(STDIN, 256), "\r\n");
    bootstrapAdministrator($db, $password);
    fwrite(STDOUT, "Administrator created: admin\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Administrator setup failed. Check the database and password (12-72 bytes).\n");
    exit(1);
}
