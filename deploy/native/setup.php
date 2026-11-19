<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(2);
}
require_once __DIR__ . '/../setup-database.php';
try {
    $input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input)) {
        throw new RuntimeException('Invalid setup input');
    }
    setupDatabase($input, $argv[1]);
    fwrite(STDOUT, "Database and administrator are ready.\n");
} catch (Throwable $error) {
    // setupDatabase supplies useful validation messages without credentials.
    fwrite(STDERR, "Database setup failed: " . $error->getMessage() . "\n");
    exit(1);
}
