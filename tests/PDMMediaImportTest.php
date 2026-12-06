<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMMediaImportTest extends TestCase
{
    private string $storagePath;
    private string $mediaPath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/mstv-media-storage-' . bin2hex(random_bytes(6));
        $this->mediaPath = sys_get_temp_dir() . '/mstv-media-source-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath, 0777, true);
        mkdir($this->mediaPath, 0777, true);
        file_put_contents($this->storagePath . '/.mstv-storage', 'marker');
        file_put_contents($this->mediaPath . '/report.pdf', "%PDF-1.4\nattachment");

        $GLOBALS['pdm_test_options'] = [
            'mstv_storage_path' => $this->storagePath,
            'mstv_allowed_extensions' => 'pdf,txt,docx',
            'mstv_max_file_size' => 1048576,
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
        $this->deleteDirectory($this->mediaPath);
        $GLOBALS['pdm_test_options'] = [];
        $GLOBALS['pdm_test_transients'] = [];
    }

    public function test_import_copies_a_valid_attachment(): void
    {
        $created = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 5;
        });

        $import = $this->import($filesRepo, $this->resolver());
        $result = $import->import_attachments([1], null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['restored']);
        self::assertSame('Attachment title', $created['display_name']);
        self::assertSame('pdf', $created['extension']);
        self::assertSame(md5_file($this->mediaPath . '/report.pdf'), $created['checksum']);
        self::assertFileExists($this->storagePath . '/' . $created['relative_path']);
        self::assertFileExists($this->mediaPath . '/report.pdf');
    }

    public function test_import_skips_a_disallowed_extension(): void
    {
        file_put_contents($this->mediaPath . '/tool.exe', 'MZ');

        $filesRepo = $this->filesRepo();
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $this->resolver([
            2 => [
                'path' => $this->mediaPath . '/tool.exe',
                'mime' => 'application/octet-stream',
                'title' => 'Tool',
            ],
        ]));

        $result = $import->import_attachments([2], null, 7);

        self::assertIsArray($result);
        self::assertSame(0, $result['restored']);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_skips_a_mime_mismatch(): void
    {
        $filesRepo = $this->filesRepo();
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $this->resolver([
            1 => [
                'path' => $this->mediaPath . '/report.pdf',
                'mime' => 'text/plain',
                'title' => 'Report',
            ],
        ]));

        $result = $import->import_attachments([1], null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_skips_duplicate_checksums(): void
    {
        $filesRepo = $this->filesRepo([
            (object) ['checksum' => md5_file($this->mediaPath . '/report.pdf')],
        ]);
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $this->resolver());
        $result = $import->import_attachments([1], null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_skips_files_over_the_quota(): void
    {
        $filesRepo = $this->filesRepo();
        $filesRepo->expects(self::never())->method('create');

        $quota = $this->getMockBuilder(MSTV_Quota::class)->disableOriginalConstructor()->getMock();
        $quota->method('check_upload')->willReturn(new WP_Error('quota_exceeded', 'Quota exceeded'));

        $import = $this->import($filesRepo, $this->resolver(), $quota);
        $result = $import->import_attachments([1], null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_skips_files_over_the_size_limit(): void
    {
        $GLOBALS['pdm_test_options']['mstv_max_file_size'] = 1;
        file_put_contents($this->mediaPath . '/big.pdf', "%PDF-1.4\nthis is larger than one byte");

        $filesRepo = $this->filesRepo();
        $filesRepo->expects(self::never())->method('create');

        $import = $this->import($filesRepo, $this->resolver([
            3 => [
                'path' => $this->mediaPath . '/big.pdf',
                'mime' => 'application/pdf',
                'title' => 'Big',
            ],
        ]));

        $result = $import->import_attachments([3], null, 7);

        self::assertIsArray($result);
        self::assertSame(1, $result['skipped']);
    }

    public function test_import_rejects_an_empty_selection(): void
    {
        $result = $this->import($this->filesRepo(), $this->resolver())->import_attachments([], null, 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_media_empty', $result->get_error_code());
    }

    public function test_import_rejects_an_unknown_target_folder(): void
    {
        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find')->with(404)->willReturn(null);

        $result = $this->import($this->filesRepo(), $this->resolver(), null, $folderRepo)->import_attachments([1], 404, 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_target_missing', $result->get_error_code());
    }

    private function import(
        MSTV_Repository_Files $filesRepo,
        callable $resolver,
        ?MSTV_Quota $quota = null,
        ?MSTV_Repository_Folders $folderRepo = null
    ): MSTV_Media_Import {
        $settings = new MSTV_Settings();
        $folderRepo = $folderRepo ?? $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();

        return new MSTV_Media_Import(
            $settings,
            new MSTV_Storage($settings),
            $folderRepo,
            $filesRepo,
            new MSTV_Validator($settings),
            $quota,
            $resolver
        );
    }

    /**
     * @param array<int,array<string,mixed>> $overrides
     */
    private function resolver(array $overrides = []): callable
    {
        $defaultPath = $this->mediaPath . '/report.pdf';

        return static function (int $id) use ($overrides, $defaultPath): array {
            if (isset($overrides[$id])) {
                return $overrides[$id];
            }

            return [
                'path' => $defaultPath,
                'mime' => 'application/pdf',
                'title' => 'Attachment title',
            ];
        };
    }

    /**
     * @param array<int,object> $existingFiles
     */
    private function filesRepo(array $existingFiles = []): MSTV_Repository_Files
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_by_folder')->willReturn($existingFiles);
        $filesRepo->method('create')->willReturn(5);

        return $filesRepo;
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
