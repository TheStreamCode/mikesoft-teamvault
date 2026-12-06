<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMFileVersionsTest extends TestCase
{
    private string $storagePath;
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/mstv-versions-storage-' . bin2hex(random_bytes(6));
        $this->tmpDir = sys_get_temp_dir() . '/mstv-versions-tmp-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath . '/docs', 0777, true);
        mkdir($this->tmpDir, 0777, true);
        file_put_contents($this->storagePath . '/.mstv-storage', 'marker');
        file_put_contents($this->storagePath . '/docs/report.pdf', "%PDF-1.4\nold content");

        $GLOBALS['pdm_test_options'] = [
            'mstv_storage_path' => $this->storagePath,
            'mstv_allowed_extensions' => 'pdf,txt,docx',
            'mstv_max_file_size' => 1048576,
            'mstv_versioning_enabled' => true,
            'mstv_versioning_retention' => 5,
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
        $this->deleteDirectory($this->tmpDir);
        $GLOBALS['pdm_test_options'] = [];
        $GLOBALS['pdm_test_transients'] = [];
    }

    public function test_versioning_is_disabled_by_default(): void
    {
        unset($GLOBALS['pdm_test_options']['mstv_versioning_enabled']);

        self::assertFalse($this->versions($this->versionsRepo(), $this->filesRepo())->is_enabled());
    }

    public function test_replace_snapshots_the_current_content_and_updates_the_file(): void
    {
        $newContent = "%PDF-1.4\nnew content";
        $tmpFile = $this->tmpDir . '/new.pdf';
        file_put_contents($tmpFile, $newContent);
        $created = [];
        $versionsRepo = $this->versionsRepo();
        $versionsRepo->method('next_version_no')->willReturn(1);
        $versionsRepo->method('find_by_file')->willReturn([]);
        $versionsRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 10;
        });

        $updated = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('update')->willReturnCallback(static function (int $id, array $data) use (&$updated): bool {
            $updated = $data;

            return true;
        });

        $result = $this->versions($versionsRepo, $filesRepo)->replace_with_version(1, $tmpFile, 'report.pdf', 7);

        self::assertIsArray($result);
        self::assertTrue($result['success']);
        self::assertSame(1, $created['file_id']);
        self::assertSame(md5("%PDF-1.4\nold content"), $created['checksum']);
        self::assertSame("%PDF-1.4\nnew content", file_get_contents($this->storagePath . '/docs/report.pdf'));
        self::assertSame(md5($newContent), $updated['checksum']);
        self::assertSame(strlen($newContent), $updated['file_size']);
        self::assertFileExists($this->storagePath . '/' . $created['relative_path']);
        self::assertDirectoryExists($this->storagePath . '/.mstv-versions/1');
    }

    public function test_replace_is_rejected_when_versioning_is_disabled(): void
    {
        $GLOBALS['pdm_test_options']['mstv_versioning_enabled'] = false;

        $result = $this->versions($this->versionsRepo(), $this->filesRepo())
            ->replace_with_version(1, $this->tmpDir . '/none.pdf', 'report.pdf', 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_versioning_disabled', $result->get_error_code());
    }

    public function test_replace_rejects_an_unknown_file(): void
    {
        $filesRepo = $this->filesRepo(false);

        $result = $this->versions($this->versionsRepo(), $filesRepo)->replace_with_version(99, '', 'x.pdf', 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('not_found', $result->get_error_code());
    }

    public function test_restore_writes_the_previous_version_over_the_current_binary(): void
    {
        $this->makeVersionsDir();
        file_put_contents($this->storagePath . '/.mstv-versions/1/previous.pdf', "%PDF-1.4\nprevious version");

        $version = (object) [
            'id' => 5,
            'file_id' => 1,
            'version_no' => 1,
            'relative_path' => '.mstv-versions/1/previous.pdf',
            'original_name' => 'report.pdf',
            'file_size' => 26,
            'checksum' => md5("%PDF-1.4\nprevious version"),
            'mime_type' => 'application/pdf',
            'created_at' => '2026-01-01 00:00:00',
        ];

        $created = [];
        $versionsRepo = $this->versionsRepo();
        $versionsRepo->method('find')->with(5)->willReturn($version);
        $versionsRepo->method('next_version_no')->willReturn(2);
        $versionsRepo->method('find_by_file')->willReturn([]);
        $versionsRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 20;
        });

        $filesRepo = $this->filesRepo();
        $filesRepo->method('update')->willReturn(true);

        $result = $this->versions($versionsRepo, $filesRepo)->restore(5, 7);

        self::assertIsArray($result);
        self::assertTrue($result['success']);
        self::assertSame("%PDF-1.4\nprevious version", file_get_contents($this->storagePath . '/docs/report.pdf'));
        self::assertSame(md5("%PDF-1.4\nold content"), $created['checksum']);
    }

    public function test_prune_keeps_only_the_retention_limit(): void
    {
        $GLOBALS['pdm_test_options']['mstv_versioning_retention'] = 1;

        $this->makeVersionsDir();
        file_put_contents($this->storagePath . '/.mstv-versions/1/previous.pdf', 'a');
        file_put_contents($this->storagePath . '/.mstv-versions/1/newer.pdf', 'b');
        file_put_contents($this->storagePath . '/.mstv-versions/1/older.pdf', 'c');

        $versions = [
            (object) ['id' => 1, 'relative_path' => '.mstv-versions/1/previous.pdf'],
            (object) ['id' => 2, 'relative_path' => '.mstv-versions/1/newer.pdf'],
            (object) ['id' => 3, 'relative_path' => '.mstv-versions/1/older.pdf'],
        ];

        $deletedIds = [];
        $versionsRepo = $this->versionsRepo();
        $versionsRepo->method('find_by_file')->willReturn($versions);
        $versionsRepo->method('delete')->willReturnCallback(static function (int $id) use (&$deletedIds): bool {
            $deletedIds[] = $id;

            return true;
        });

        $deleted = $this->versions($versionsRepo, $this->filesRepo())->prune(1);

        self::assertSame(2, $deleted);
        self::assertSame([2, 3], $deletedIds);
        self::assertFileExists($this->storagePath . '/.mstv-versions/1/previous.pdf');
        self::assertFileDoesNotExist($this->storagePath . '/.mstv-versions/1/newer.pdf');
    }

    public function test_delete_for_file_removes_binaries_and_rows(): void
    {
        $this->makeVersionsDir();
        file_put_contents($this->storagePath . '/.mstv-versions/1/previous.pdf', 'a');
        file_put_contents($this->storagePath . '/.mstv-versions/1/newer.pdf', 'b');

        $versionsRepo = $this->versionsRepo();
        $versionsRepo->method('find_by_file')->willReturn([
            (object) ['id' => 1, 'relative_path' => '.mstv-versions/1/previous.pdf'],
            (object) ['id' => 2, 'relative_path' => '.mstv-versions/1/newer.pdf'],
        ]);
        $versionsRepo->expects(self::once())->method('delete_by_file')->with(1)->willReturn(true);

        $this->versions($versionsRepo, $this->filesRepo())->delete_for_file(1);

        self::assertFileDoesNotExist($this->storagePath . '/.mstv-versions/1/previous.pdf');
        self::assertFileDoesNotExist($this->storagePath . '/.mstv-versions/1/newer.pdf');
    }

    public function test_quota_counts_version_bytes(): void
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('get_total_size_by_user')->with(7)->willReturn(100);

        $groupsRepo = $this->getMockBuilder(MSTV_Repository_Groups::class)->disableOriginalConstructor()->getMock();
        $groupsRepo->method('find_groups_for_user')->willReturn([]);

        $versionsRepo = $this->getMockBuilder(MSTV_Repository_File_Versions::class)->disableOriginalConstructor()->getMock();
        $versionsRepo->method('sum_size_for_users')->willReturn(25);

        $quota = new MSTV_Quota(new MSTV_Settings(), $filesRepo, $groupsRepo, null, $versionsRepo);

        self::assertSame(125, $quota->user_usage(7));
    }

    private function makeVersionsDir(): void
    {
        if (!is_dir($this->storagePath . '/.mstv-versions/1')) {
            mkdir($this->storagePath . '/.mstv-versions/1', 0777, true);
        }
    }

    private function versions(
        MSTV_Repository_File_Versions $versionsRepo,
        MSTV_Repository_Files $filesRepo
    ): MSTV_File_Versions {
        $settings = new MSTV_Settings();

        return new MSTV_File_Versions(
            $settings,
            new MSTV_Storage($settings),
            $filesRepo,
            $versionsRepo,
            new MSTV_Validator($settings)
        );
    }

    private function versionsRepo(): MSTV_Repository_File_Versions
    {
        return $this->getMockBuilder(MSTV_Repository_File_Versions::class)->disableOriginalConstructor()->getMock();
    }

    private function filesRepo(bool $exists = true): MSTV_Repository_Files
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find')->willReturn($exists ? (object) [
            'id' => 1,
            'original_name' => 'report.pdf',
            'stored_name' => 'report.pdf',
            'display_name' => 'Report',
            'relative_path' => 'docs/report.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 26,
            'checksum' => md5("%PDF-1.4\nold content"),
            'created_by' => 2,
        ] : null);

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
