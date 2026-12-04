<?php
require_once __DIR__ . '/../Services/SecurityAudit.php';

class BackupController
{
    public function __construct(private $backupModel) {}

    private function downloadHeaders(string $name, string $type, ?int $size = null): void
    {
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        if ($size !== null) header('Content-Length: ' . $size);
    }

    private function failed(string $format): void
    {
        SecurityAudit::record('BACKUP_EXPORT', 'BACKUP', 'failure', null, ['format' => $format]);
        error_log('Backup export failed: ' . $format);
        if (!headers_sent()) {
            header_remove('Content-Length');
            header_remove('Content-Disposition');
            http_response_code(500);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store, private');
            echo json_encode(['error' => 'สร้างหรือส่งไฟล์สำรองไม่สำเร็จ กรุณาติดต่อผู้ดูแล']);
        }
    }

    public function downloadSql(): void
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');
        SecurityAudit::record('BACKUP_EXPORT', 'BACKUP', 'started', null, ['format' => 'sql']);
        try {
            // Prepare before headers so generation failures cannot look like valid SQL.
            $sql = $this->backupModel->getDatabaseBackupSql();
            $this->downloadHeaders('database_' . date('Ymd_His') . '.sql', 'application/sql');
            echo $sql;
            SecurityAudit::record('BACKUP_EXPORT', 'BACKUP', 'streamed', null, ['format' => 'sql']);
        } catch (Throwable $error) {
            $this->failed('sql');
        }
    }

    protected function streamFile(string $path): int|false
    {
        return @readfile($path);
    }

    public function downloadImages($baseDir): void
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');
        $path = null;
        // Finish cleanup even when the browser disconnects during the response.
        $previousAbort = ignore_user_abort(true);
        SecurityAudit::record('BACKUP_EXPORT', 'BACKUP', 'started', null, ['format' => 'zip']);
        try {
            $zipInfo = $this->backupModel->createImagesZipBackup($baseDir . '/uploads/avatars/', dirname($baseDir) . '/storage/backups/');
            $path = $zipInfo['path'] ?? null;
            if (!$path || !is_file($path)) throw new RuntimeException('Backup archive unavailable');
            $size = filesize($path);
            if ($size === false) throw new RuntimeException('Backup archive unavailable');
            $this->downloadHeaders($zipInfo['name'], 'application/zip', $size);
            if ($this->streamFile($path) !== $size) throw new RuntimeException('Backup stream failed');
            SecurityAudit::record('BACKUP_EXPORT', 'BACKUP', 'streamed', null, ['format' => 'zip']);
        } catch (Throwable $error) {
            $this->failed('zip');
        } finally {
            if ($path && is_file($path) && !@unlink($path)) error_log('Backup temporary cleanup incomplete');
            ignore_user_abort((bool)$previousAbort);
        }
    }
}
