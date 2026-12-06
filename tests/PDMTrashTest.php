<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMTrashTest extends TestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/mstv-trash-test-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath, 0777, true);
        mkdir($this->storagePath . '/docs', 0777, true);
        mkdir($this->storagePath . '/.mstv-trash', 0777, true);
        file_put_contents($this->storagePath . '/.mstv-storage', 'marker');

        $GLOBALS['pdm_test_options'] = [
            'mstv_storage_path' => $this->storagePath,
            'mstv_trash_enabled' => true,
            'mstv_trash_retention_days' => 30,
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
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wp_filesystem']);
        $this->deleteDirectory($this->storagePath);
        $GLOBALS['pdm_test_options'] = [];
        $GLOBALS['pdm_test_transients'] = [];
    }

    public function test_trash_keeps_the_staged_binary_and_removes_the_file_record(): void
    {
        $staged = '.mstv-trash/staged-1.trash';
        file_put_contents($this->storagePath . '/' . $staged, 'payload');

        $filesRepo = $this->filesRepo();
        $filesRepo->expects(self::once())->method('delete')->with(5)->willReturn(true);

        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->with(3)->willReturn((object) ['id' => 3, 'relative_path' => 'docs']);

        $created = [];
        $trashRepo = $this->trashRepo();
        $trashRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 42;
        });

        $trash = $this->trash($filesRepo, $folderRepo, $trashRepo);
        $result = $trash->finalize_into_trash($this->file(), $staged, 7);

        self::assertTrue($result['success']);
        self::assertSame(42, $result['trash_id']);
        self::assertSame($staged, $created['trash_relative_path']);
        self::assertSame('docs/report.pdf', $created['original_relative_path']);
        self::assertSame(7, $created['deleted_by']);
        self::assertNotNull($created['expires_at']);
        self::assertFileExists($this->storagePath . '/' . $staged);
    }

    public function test_trash_with_zero_retention_never_expires(): void
    {
        $GLOBALS['pdm_test_options']['mstv_trash_retention_days'] = 0;
        file_put_contents($this->storagePath . '/.mstv-trash/staged-2.trash', 'payload');

        $created = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('delete')->willReturn(true);
        $trashRepo = $this->trashRepo();
        $trashRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 1;
        });

        $trash = $this->trash($filesRepo, $this->folderRepo(), $trashRepo);
        $result = $trash->finalize_into_trash($this->file(), '.mstv-trash/staged-2.trash', 7);

        self::assertTrue($result['success']);
        self::assertNull($created['expires_at']);
    }

    public function test_trash_restores_the_binary_when_the_file_record_cannot_be_deleted(): void
    {
        $staged = '.mstv-trash/staged-3.trash';
        file_put_contents($this->storagePath . '/' . $staged, 'payload');

        $filesRepo = $this->filesRepo();
        $filesRepo->method('delete')->willReturn(false);

        $trashRepo = $this->trashRepo();
        $trashRepo->method('create')->willReturn(11);
        $trashRepo->expects(self::once())->method('delete')->with(11)->willReturn(true);

        $trash = $this->trash($filesRepo, $this->folderRepo(), $trashRepo);
        $result = $trash->finalize_into_trash($this->file(), $staged, 7);

        self::assertFalse($result['success']);
        self::assertFileExists($this->storagePath . '/docs/report.pdf');
        self::assertFileDoesNotExist($this->storagePath . '/' . $staged);
    }

    public function test_trash_restores_the_binary_when_the_trash_row_cannot_be_created(): void
    {
        $staged = '.mstv-trash/staged-4.trash';
        file_put_contents($this->storagePath . '/' . $staged, 'payload');

        $trashRepo = $this->trashRepo();
        $trashRepo->method('create')->willReturn(0);

        $trash = $this->trash($this->filesRepo(), $this->folderRepo(), $trashRepo);
        $result = $trash->finalize_into_trash($this->file(), $staged, 7);

        self::assertFalse($result['success']);
        self::assertFileExists($this->storagePath . '/docs/report.pdf');
    }

    public function test_restore_moves_the_binary_back_and_recreates_the_record(): void
    {
        file_put_contents($this->storagePath . '/.mstv-trash/restore-1.trash', 'payload');

        $created = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 9;
        });

        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->with(3)->willReturn((object) ['id' => 3, 'relative_path' => 'docs']);

        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->with(1)->willReturn($this->entry('.mstv-trash/restore-1.trash'));
        $trashRepo->expects(self::once())->method('delete')->with(1)->willReturn(true);

        $trash = $this->trash($filesRepo, $folderRepo, $trashRepo);
        $result = $trash->restore(1);

        self::assertTrue($result['success']);
        self::assertSame(9, $result['file_id']);
        self::assertSame(3, $result['folder_id']);
        self::assertSame('docs/report.pdf', $created['relative_path']);
        self::assertSame('report.pdf', $created['stored_name']);
        self::assertFileExists($this->storagePath . '/docs/report.pdf');
        self::assertFileDoesNotExist($this->storagePath . '/.mstv-trash/restore-1.trash');
    }

    public function test_restore_falls_back_to_the_root_when_the_original_folder_is_gone(): void
    {
        file_put_contents($this->storagePath . '/.mstv-trash/restore-2.trash', 'payload');

        $created = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 10;
        });

        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->willReturn(null);

        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->willReturn($this->entry('.mstv-trash/restore-2.trash'));
        $trashRepo->method('delete')->willReturn(true);

        $trash = $this->trash($filesRepo, $folderRepo, $trashRepo);
        $result = $trash->restore(2);

        self::assertTrue($result['success']);
        self::assertNull($result['folder_id']);
        self::assertNull($created['folder_id']);
        self::assertSame('report.pdf', $created['relative_path']);
    }

    public function test_restore_avoids_overwriting_an_existing_binary(): void
    {
        file_put_contents($this->storagePath . '/.mstv-trash/restore-3.trash', 'payload');
        file_put_contents($this->storagePath . '/docs/report.pdf', 'existing');
        file_put_contents($this->storagePath . '/docs/report-restored-2.pdf', 'existing');

        $created = [];
        $filesRepo = $this->filesRepo();
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$created): int {
            $created = $data;

            return 11;
        });

        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->willReturn((object) ['id' => 3, 'relative_path' => 'docs']);

        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->willReturn($this->entry('.mstv-trash/restore-3.trash'));
        $trashRepo->method('delete')->willReturn(true);

        $trash = $this->trash($filesRepo, $folderRepo, $trashRepo);
        $result = $trash->restore(3);

        self::assertTrue($result['success']);
        self::assertSame('docs/report-restored-3.pdf', $created['relative_path']);
        self::assertSame('existing', file_get_contents($this->storagePath . '/docs/report-restored-2.pdf'));
    }

    public function test_restore_returns_not_found_for_an_unknown_entry(): void
    {
        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->willReturn(null);

        $trash = $this->trash($this->filesRepo(), $this->folderRepo(), $trashRepo);
        $result = $trash->restore(404);

        self::assertFalse($result['success']);
        self::assertSame(404, $result['status']);
    }

    public function test_purge_deletes_the_binary_and_the_row(): void
    {
        file_put_contents($this->storagePath . '/.mstv-trash/purge-1.trash', 'payload');

        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->willReturn($this->entry('.mstv-trash/purge-1.trash'));
        $trashRepo->expects(self::once())->method('delete')->with(1)->willReturn(true);

        $trash = $this->trash($this->filesRepo(), $this->folderRepo(), $trashRepo);
        $result = $trash->purge(1);

        self::assertTrue($result['success']);
        self::assertFileDoesNotExist($this->storagePath . '/.mstv-trash/purge-1.trash');
    }

    public function test_purge_treats_a_missing_binary_as_deleted(): void
    {
        $trashRepo = $this->trashRepo();
        $trashRepo->method('find')->willReturn($this->entry('.mstv-trash/already-gone.trash'));
        $trashRepo->method('delete')->willReturn(true);

        $trash = $this->trash($this->filesRepo(), $this->folderRepo(), $trashRepo);
        $result = $trash->purge(1);

        self::assertTrue($result['success']);
    }

    public function test_purge_expired_only_removes_expired_entries(): void
    {
        file_put_contents($this->storagePath . '/.mstv-trash/expired.trash', 'payload');

        $expired = $this->entry('.mstv-trash/expired.trash');
        $expired->id = 21;

        $trashRepo = $this->trashRepo();
        $trashRepo->method('find_expired')->willReturn([$expired]);
        $trashRepo->method('find')->with(21)->willReturn($expired);
        $trashRepo->method('delete')->with(21)->willReturn(true);

        $trash = $this->trash($this->filesRepo(), $this->folderRepo(), $trashRepo);

        self::assertSame(1, $trash->purge_expired());
        self::assertFileDoesNotExist($this->storagePath . '/.mstv-trash/expired.trash');
    }

    public function test_quota_counts_trashed_bytes(): void
    {
        $filesRepo = $this->filesRepo();
        $filesRepo->method('get_total_size_by_user')->with(7)->willReturn(100);

        $groupsRepo = $this->getMockBuilder(MSTV_Repository_Groups::class)->disableOriginalConstructor()->getMock();
        $groupsRepo->method('find_groups_for_user')->willReturn([]);

        $trashRepo = $this->trashRepo();
        $trashRepo->method('sum_size_for_users')->willReturnCallback(static function (array $ids): int {
            return in_array(7, $ids, true) ? 50 : 0;
        });

        $GLOBALS['pdm_test_options']['mstv_quotas_enabled'] = true;
        $GLOBALS['pdm_test_options']['mstv_quotas'] = ['user:7' => 120];

        $quota = new MSTV_Quota(new MSTV_Settings(), $filesRepo, $groupsRepo, $trashRepo);

        self::assertNotNull($quota->check_upload(7, 10));
        self::assertSame(150, $quota->user_usage(7));
    }

    private function trash(
        MSTV_Repository_Files $filesRepo,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Repository_Trash $trashRepo
    ): MSTV_Trash {
        return new MSTV_Trash(
            new MSTV_Settings(),
            new MSTV_Storage(new MSTV_Settings()),
            $filesRepo,
            $folderRepo,
            $trashRepo
        );
    }

    private function file(): object
    {
        return (object) [
            'id' => 5,
            'folder_id' => 3,
            'original_name' => 'report.pdf',
            'stored_name' => 'report.pdf',
            'display_name' => 'Report',
            'relative_path' => 'docs/report.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 120,
            'checksum' => md5('payload'),
            'created_by' => 2,
        ];
    }

    private function entry(string $trashRelativePath): object
    {
        return (object) [
            'id' => 1,
            'original_file_id' => 5,
            'folder_id' => 3,
            'folder_path' => 'docs',
            'original_name' => 'report.pdf',
            'stored_name' => 'report.pdf',
            'display_name' => 'Report',
            'original_relative_path' => 'docs/report.pdf',
            'trash_relative_path' => $trashRelativePath,
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 120,
            'checksum' => md5('payload'),
            'created_by' => 2,
            'deleted_by' => 7,
            'deleted_at' => '2026-01-01 00:00:00',
            'expires_at' => '2026-01-31 00:00:00',
        ];
    }

    private function filesRepo(): MSTV_Repository_Files
    {
        return $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
    }

    private function folderRepo(): MSTV_Repository_Folders
    {
        return $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
    }

    private function trashRepo(): MSTV_Repository_Trash
    {
        return $this->getMockBuilder(MSTV_Repository_Trash::class)->disableOriginalConstructor()->getMock();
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
