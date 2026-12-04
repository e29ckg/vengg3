<?php
class BackupModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function getDatabaseBackupSql() {
        $sql = "-- Backup Date: " . date('Y-m-d H:i:s') . "\n\n";
        
        $tables = [];
        $stmt = $this->conn->query('SHOW TABLES');
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }

        foreach ($tables as $table) {
            $stmt = $this->conn->query("SHOW CREATE TABLE `$table`");
            $row = $stmt->fetch(PDO::FETCH_NUM);
            $sql .= "\nDROP TABLE IF EXISTS `$table`;\n";
            $sql .= $row[1] . ";\n\n";

            $stmt = $this->conn->query("SELECT * FROM `$table`");
            $numCols = $stmt->columnCount();

            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                $sql .= "INSERT INTO `$table` VALUES(";
                for ($j = 0; $j < $numCols; $j++) {
                    if ($row[$j] === null) {
                        $sql .= "NULL";
                    } else {
                        $sql .= $this->conn->quote($row[$j]);
                    }
                    
                    if ($j < ($numCols - 1)) {
                        $sql .= ",";
                    }
                }
                $sql .= ");\n";
            }
            $sql .= "\n";
        }
        
        return $sql;
    }

    // 🌟 สำหรับสร้างไฟล์ ZIP รูปภาพ
    public function createImagesZipBackup($sourceDir, $backupDir) {
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0750, true) && !is_dir($backupDir)) throw new RuntimeException('Backup storage unavailable');
        $directory = realpath($backupDir);
        $zipFilePath = tempnam($backupDir, 'images-');
        // tempnam may fall back to the system temp directory. Reject that case.
        if (!$zipFilePath || realpath(dirname($zipFilePath)) !== $directory) {
            if ($zipFilePath && is_file($zipFilePath)) unlink($zipFilePath);
            throw new RuntimeException('Backup storage unavailable');
        }
        $zip = new ZipArchive();
        $opened = false;
        $completed = false;
        try {
            $zipFileName = 'images_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.zip';
            if ($zip->open($zipFilePath, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Backup archive unavailable');
            $opened = true;
            $hasFiles = false;

            if (is_dir($sourceDir)) {
                $sourceDir = realpath($sourceDir);
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::LEAVES_ONLY
                );

                foreach ($files as $name => $file) {
                    if (!$file->isDir() && !$file->isLink()) {
                        $filePath = $file->getRealPath();
                        // ตัด Path ให้เหลือแค่โฟลเดอร์ avatars/... ข้างใน ZIP
                        $relativePath = 'avatars/' . str_replace('\\', '/', substr($filePath, strlen($sourceDir) + 1));
                        if (!$zip->addFile($filePath, $relativePath)) throw new RuntimeException('Backup source unavailable');
                        $hasFiles = true;
                    }
                }
            }

            // ถ้าไม่มีไฟล์รูปภาพเลย ให้สร้างไฟล์ text แจ้งเตือน
            if (!$hasFiles) {
                if (!$zip->addFromString('empty_note.txt', 'ยังไม่มีรูปภาพในระบบ')) throw new RuntimeException('Backup archive unavailable');
            }

            if (!$zip->close()) throw new RuntimeException('Backup archive unavailable');
            $opened = false;
            $completed = true;
            
            // ส่งคืนข้อมูล Path และชื่อไฟล์กลับไปให้ Controller
            return [
                'path' => $zipFilePath,
                'name' => $zipFileName
            ];
        } finally {
            try { if ($opened) @$zip->close(); }
            finally { if (!$completed && is_file($zipFilePath)) unlink($zipFilePath); }
        }
    }
}
