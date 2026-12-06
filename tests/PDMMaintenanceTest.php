<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMMaintenanceTest extends TestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/mstv-maintenance-test-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath, 0777, true);
        file_put_contents($this->storagePath . '/.mstv-storage', 'marker');
        file_put_contents($this->storagePath . '/present.pdf', "%PDF-1.4\nabc");

        $GLOBALS['pdm_test_options'] = [
            'mstv_storage_path' => $this->storagePath,
        ];
        $GLOBALS['pdm_test_transients'] = [];
        $GLOBALS['wp_filesystem'] = new class {
            public function is_writable($path): bool
            {
                return is_writable($path);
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

    public function test_count_orphaned_files_counts_records_without_a_binary(): void
    {
        $filesRepo = $this->filesRepo([
            (object) ['id' => 1, 'relative_path' => 'present.pdf'],
            (object) ['id' => 2, 'relative_path' => 'missing.pdf'],
        ]);

        $maintenance = new MSTV_Maintenance(new MSTV_Settings(), null, $filesRepo, $this->folderRepo());

        self::assertSame(1, $maintenance->count_orphaned_files());
    }

    public function test_count_orphaned_files_uses_the_cached_value(): void
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->expects(self::once())->method('find_all')->willReturn([
            (object) ['id' => 1, 'relative_path' => 'present.pdf'],
        ]);

        $maintenance = new MSTV_Maintenance(new MSTV_Settings(), null, $filesRepo, $this->folderRepo());

        self::assertSame(0, $maintenance->count_orphaned_files());
        self::assertSame(0, $maintenance->count_orphaned_files());
    }

    public function test_cleanup_orphans_deletes_only_records_without_a_binary(): void
    {
        $deleted = [];
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['id' => 1, 'relative_path' => 'present.pdf'],
            (object) ['id' => 2, 'relative_path' => 'missing.pdf'],
        ]);
        $filesRepo->method('delete')->willReturnCallback(static function (int $id) use (&$deleted): bool {
            $deleted[] = $id;

            return true;
        });

        $maintenance = new MSTV_Maintenance(new MSTV_Settings(), null, $filesRepo, $this->folderRepo());

        self::assertSame(1, $maintenance->cleanup_orphans());
        self::assertSame([2], $deleted);
    }

    public function test_cleanup_orphans_reports_the_successful_deletions_only(): void
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['id' => 2, 'relative_path' => 'missing.pdf'],
            (object) ['id' => 3, 'relative_path' => 'also-missing.pdf'],
        ]);
        $filesRepo->method('delete')->willReturnCallback(static function (int $id): bool {
            return $id === 2;
        });

        $maintenance = new MSTV_Maintenance(new MSTV_Settings(), null, $filesRepo, $this->folderRepo());

        self::assertSame(1, $maintenance->cleanup_orphans());
    }

    public function test_reindex_storage_delegates_to_the_storage_service(): void
    {
        $expected = [
            'success' => true,
            'folders_created' => 1,
            'files_created' => 2,
            'files_skipped' => 0,
        ];

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $storage = $this->getMockBuilder(MSTV_Storage::class)->disableOriginalConstructor()->getMock();
        $storage->expects(self::once())
            ->method('reindex_storage_records')
            ->with($folderRepo, $filesRepo, 7)
            ->willReturn($expected);

        $maintenance = new MSTV_Maintenance(new MSTV_Settings(), $storage, $filesRepo, $folderRepo);

        self::assertSame($expected, $maintenance->reindex_storage(7));
    }

    /**
     * @param array<int,object> $rows
     */
    private function filesRepo(array $rows): MSTV_Repository_Files
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn($rows);

        return $filesRepo;
    }

    private function folderRepo(): MSTV_Repository_Folders
    {
        return $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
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
