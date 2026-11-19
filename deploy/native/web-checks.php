<?php
declare(strict_types=1);

function nativeInstallerDatabaseReady(string $root): bool
{
    $path = $root . '/backend/src/config/database.local.php';
    if (!is_file($path)) return false;
    try {
        $config = require $path;
        if (!is_array($config)) return false;
        $db = new PDO(
            'mysql:host=' . ($config['DB_HOST'] ?? '') . ';port=' . ($config['DB_PORT'] ?? '3306') .
            ';dbname=' . ($config['DB_NAME'] ?? '') . ';charset=utf8mb4',
            $config['DB_USER'] ?? '', $config['DB_PASS'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        return (int)$db->query('SELECT COUNT(*) FROM user WHERE role = 9 AND status = 10')->fetchColumn() > 0;
    } catch (Throwable $error) { return false; }
}

function nativeInstallerWritable(string $path): bool
{
    while (!is_dir($path)) {
        $parent = dirname($path);
        if ($parent === $path) return false;
        $path = $parent;
    }
    return is_writable($path);
}

function nativeInstallerChecks(string $root): array
{
    $checks = [];
    $add = static function (string $label, bool $ok, string $hint = '') use (&$checks): void {
        $checks[] = ['label' => $label, 'ok' => $ok, 'hint' => $ok ? '' : $hint];
    };
    $add('PHP 8.2 ขึ้นไป', version_compare(PHP_VERSION, '8.2.0', '>='), 'เปลี่ยน PHP เป็นรุ่น 8.2 ขึ้นไป');
    foreach (['pdo_mysql', 'curl', 'mbstring', 'fileinfo', 'zip'] as $extension) {
        $add('PHP: ' . $extension, extension_loaded($extension), 'เปิด extension ใน php.ini แล้วรีสตาร์ต Apache');
    }
    $apache = PHP_SAPI === 'apache2handler';
    $add('PHP ทำงานผ่าน Apache module', $apache, 'ตั้ง LoadModule php_module และ PHP handler ตามคู่มือ');
    $modules = function_exists('apache_get_modules') ? apache_get_modules() : [];
    $add('Apache mod_rewrite', in_array('mod_rewrite', $modules, true), 'เปิด LoadModule rewrite_module ใน httpd.conf');
    $add('หน้าเว็บที่ build แล้ว', is_file($root . '/index.html') && is_dir($root . '/assets'), 'คัดลอกไฟล์ทั้งหมดใน payload จาก Native ZIP');
    $add('PHP dependencies', is_file($root . '/backend/vendor/autoload.php'), 'ใช้ Native ZIP ที่รวม vendor แล้ว');
    $add('ไฟล์โครงสร้างและ rewrite', is_file($root . '/database.sql') && is_file($root . '/.htaccess'), 'คัดลอก database.sql และ .htaccess ให้ครบ');
    foreach (['backend/src/config', 'backend/storage', 'backend/public/uploads'] as $directory) {
        $add('สิทธิ์เขียน ' . $directory, nativeInstallerWritable($root . '/' . $directory), 'ให้บัญชี Apache service เขียนโฟลเดอร์นี้ได้');
    }
    return ['ok' => !in_array(false, array_column($checks, 'ok'), true), 'checks' => $checks,
        'database_ready' => nativeInstallerDatabaseReady($root),
        'configured' => is_file($root . '/backend/src/config/database.local.php'),
        'php_ini' => php_ini_loaded_file() ?: 'ไม่พบ php.ini'];
}
