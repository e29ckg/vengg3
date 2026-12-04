<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../src/Models/BackupModel.php';

final class BackupModelTest extends TestCase
{
    private string $directory;
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/vengg-backup-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory . '/avatars', 0750, true);
    }
    protected function tearDown(): void
    {
        $resolved = realpath($this->directory);
        if ($resolved === false || dirname($resolved) !== realpath(sys_get_temp_dir()) || !str_starts_with(basename($resolved), 'vengg-backup-test-')) throw new RuntimeException('Unexpected fixture path');
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($this->directory);
    }
    public function testOverlappingBackupsHaveIndependentFilesAndPortableEntryNames(): void
    {
        file_put_contents($this->directory . '/avatars/avatar.png', 'fixture-image');
        $model = new BackupModel(null);
        $first = $model->createImagesZipBackup($this->directory . '/avatars/', $this->directory . '/private');
        $second = $model->createImagesZipBackup($this->directory . '/avatars/', $this->directory . '/private');
        self::assertNotSame($first['path'], $second['path']);
        self::assertNotSame($first['name'], $second['name']);
        foreach ([$first, $second] as $info) {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($info['path']));
            self::assertSame('fixture-image', $zip->getFromName('avatars/avatar.png'));
            self::assertSame('avatars/avatar.png', $zip->getNameIndex(0));
            $zip->close();
        }
        unlink($first['path']);
        self::assertFileExists($second['path']);
    }
    public function testEmptyDirectoryStillProducesValidArchive(): void
    {
        $info = (new BackupModel(null))->createImagesZipBackup($this->directory . '/avatars/', $this->directory . '/private');
        $zip = new ZipArchive();
        self::assertTrue($zip->open($info['path']));
        self::assertNotFalse($zip->getFromName('empty_note.txt'));
        $zip->close();
    }
    public function testInvalidStorageFailsWithoutWritingAnArchiveElsewhere(): void
    {
        file_put_contents($this->directory . '/blocked', 'not-a-directory');
        $this->expectException(RuntimeException::class);
        (new BackupModel(null))->createImagesZipBackup($this->directory . '/avatars/', $this->directory . '/blocked/private');
    }
}
