<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMImportTest extends TestCase
{
    private string $storagePath;
    private string $tempDir;

    protected function setUp(): void
    {
        if (!class_exists('ZipArchive')) {
            self::markTestSkipped('ZipArchive is required for import tests.');
        }

        $this->storagePath = sys_get_temp_dir() . '/mstv-import-storage-' . bin2hex(random_bytes(6));
        $this->tempDir = sys_get_temp_dir() . '/mstv-import-zip-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath, 0777, true);
        mkdir($this->tempDir, 0777, true);
        file_put_contents($this->storagePath . '/.mstv-storage', 'marker');

        $GLOBALS['pdm_test_options'] = [
            'mstv_storage_path' => $this->storagePath,
            'mstv_allowed_extensions' => 'pdf,txt,docx',
        ];
        $GLOBALS['pdm_test_transients'] = [];
        $GLOBALS['wp_filesystem'] = new class {
            public function is_writable($path): bool
            {
                return is_writable($path);
            }

            public function delete($path, $recursive = false, $type = ''): bool
            {
                return is_file($path) ? unlink($path) : false;
            }

            public function mkdir($path, $permissions = false, $recursive = false): bool
            {
                return is_dir($path) || mkdir($path, 0777, true);
            }
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wp_filesystem']);
        $this->deleteDirectory($this->storagePath);
        $this->deleteDirectory($this->tempDir);
        $GLOBALS['pdm_test_options'] = [];
        $GLOBALS['pdm_test_transients'] = [];
    }

    public function test_safe_entry_names_reject_traversal_and_absolute_paths(): void
    {
        self::assertTrue(MSTV_Archive_Guard::is_safe_entry_name('docs/report.pdf'));
        self::assertTrue(MSTV_Archive_Guard::is_safe_entry_name('report.pdf'));
        self::assertFalse(MSTV_Archive_Guard::is_safe_entry_name('../evil.pdf'));
        self::assertFalse(MSTV_Archive_Guard::is_safe_entry_name('docs/../../evil.pdf'));
        self::assertFalse(MSTV_Archive_Guard::is_safe_entry_name('/etc/passwd'));
        self::assertFalse(MSTV_Archive_Guard::is_safe_entry_name('C:/Windows/system.ini'));
        self::assertFalse(MSTV_Archive_Guard::is_safe_entry_name("docs/report\0.pdf"));
    }

    public function test_archive_guard_reports_entries_and_size(): void
    {
        $zipPath = $this->createZip([
            'docs/report.pdf' => str_repeat('a', 100),
        ]);

        $result = MSTV_Archive_Guard::inspect($zipPath);

        self::assertIsArray($result);
        self::assertSame(1, $result['entries']);
        self::assertSame(100, $result['uncompressed_bytes']);
    }

    public function test_archive_guard_rejects_a_suspicious_compression_ratio(): void
    {
        $zipPath = $this->createZip([
            'docs/bomb.txt' => str_repeat('0', 200000),
        ]);

        $result = MSTV_Archive_Guard::inspect($zipPath);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_zip_ratio', $result->get_error_code());
    }

    public function test_archive_guard_rejects_archives_over_the_size_limit(): void
    {
        $zipPath = $this->createZip([
            'docs/report.pdf' => str_repeat('a', 500),
        ]);

        $result = MSTV_Archive_Guard::inspect($zipPath, 100);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_zip_size', $result->get_error_code());
    }

    public function test_import_restores_files_into_recreated_folders(): void
    {
        $content = "%PDF-1.4\nimported report";
        $zipPath = $this->createZip([
            'teamvault-export.json' => $this->manifest([
                'docs/report.pdf' => [
                    'display_name' => 'Quarterly report',
                    'extension' => 'pdf',
                    'mime_type' => 'application/pdf',
                ],
            ]),
            'docs/report.pdf' => $content,
        ]);

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_by_parent')->willReturn([]);
        $folderRepo->method('create')->willReturn(10);

        $created = [];
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_by_folder')->willReturn([]);
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 55;
        });

        $import = $this->import($filesRepo, $folderRepo);
        $result = $import->import_zip($zipPath, null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['restored']);
        self::assertSame(1, $result['folders']);
        self::assertSame(0, $result['failed']);
        self::assertSame(10, $created['folder_id']);
        self::assertSame('Quarterly report', $created['display_name']);
        self::assertSame('pdf', $created['extension']);
        self::assertSame(md5($content), $created['checksum']);
        self::assertSame(strlen($content), $created['file_size']);
        self::assertFileExists($this->storagePath . '/' . $created['relative_path']);
    }

    public function test_import_skips_disallowed_extensions(): void
    {
        $zipPath = $this->createZip([
            'docs/tool.exe' => 'MZ fake binary',
        ]);

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_by_parent')->willReturn([]);
        $folderRepo->method('create')->willReturn(10);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_by_folder')->willReturn([]);
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $folderRepo);
        $result = $import->import_zip($zipPath, null, 7);

        self::assertIsArray($result);
        self::assertSame(0, $result['restored']);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_skips_duplicate_checksums(): void
    {
        $content = "%PDF-1.4\nduplicate";

        $zipPath = $this->createZip([
            'docs/report.pdf' => $content,
        ]);

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_by_parent')->willReturn([]);
        $folderRepo->method('create')->willReturn(10);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_by_folder')->willReturn([
            (object) ['checksum' => md5($content)],
        ]);
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $folderRepo);
        $result = $import->import_zip($zipPath, null, 7);

        self::assertIsArray($result);
        self::assertSame(0, $result['restored']);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_rejects_an_unknown_target_folder(): void
    {        $zipPath = $this->createZip([
            'docs/report.pdf' => "%PDF-1.4\nx",
        ]);

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find')->with(404)->willReturn(null);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();

        $result = $this->import($filesRepo, $folderRepo)->import_zip($zipPath, 404, 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_target_missing', $result->get_error_code());
    }

    public function test_build_export_archive_writes_files_and_manifest(): void
    {
        $content = "%PDF-1.4\nsource report";
        file_put_contents($this->storagePath . '/report.pdf', $content);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_by_folder')->with(null)->willReturn([
            (object) [
                'id' => 1,
                'display_name' => 'Report',
                'original_name' => 'report.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'file_size' => strlen($content),
                'checksum' => md5($content),
                'relative_path' => 'report.pdf',
            ],
        ]);

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_by_parent')->willReturn([]);

        $settings = new MSTV_Settings();
        $export = new MSTV_Export(
            new MSTV_Storage($settings),
            $filesRepo,
            $folderRepo,
            new MSTV_Auth($settings)
        );

        $destination = $this->tempDir . '/export.zip';
        $result = $export->build_export_archive(null, $destination);

        self::assertIsArray($result);
        self::assertSame(1, $result['files']);
        self::assertFileExists($destination);

        $zip = new ZipArchive();
        self::assertTrue($zip->open($destination));
        self::assertSame($content, $zip->getFromName('Report.pdf'));

        $manifest = $zip->getFromName('teamvault-export.json');
        self::assertIsString($manifest);
        $decoded = json_decode($manifest, true);
        self::assertIsArray($decoded);
        self::assertSame('teamvault-export', $decoded['kind']);
        self::assertSame('Report.pdf', $decoded['files'][0]['path']);
        $zip->close();
    }

    private function import(MSTV_Repository_Files $filesRepo, MSTV_Repository_Folders $folderRepo): MSTV_Import
    {
        $settings = new MSTV_Settings();

        return new MSTV_Import(
            $settings,
            new MSTV_Storage($settings),
            $folderRepo,
            $filesRepo,
            new MSTV_Validator($settings)
        );
    }

    /**
     * @param array<string,array<string,string>> $files
     */
    private function manifest(array $files): string
    {
        $entries = [];

        foreach ($files as $path => $meta) {
            $entries[] = array_merge(['path' => $path], $meta);
        }

        return (string) json_encode([
            'format' => 1,
            'kind' => 'teamvault-export',
            'folders' => [],
            'files' => $entries,
        ]);
    }

    /**
     * @param array<string,string> $entries
     */
    private function createZip(array $entries): string
    {
        $path = $this->tempDir . '/archive-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();

        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return $path;
    }

    private function deleteDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if (in_array($item, ['.', '..'], true)) {
                continue;
            }

            $itemPath = $path . DIRECTORY_SEPARATOR . $item;

            if (is_dir($itemPath)) {
                $this->deleteDirectory($itemPath);
                continue;
            }

            unlink($itemPath);
        }

        rmdir($path);
    }
}
