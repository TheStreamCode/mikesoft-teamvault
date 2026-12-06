<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMStorageTest extends TestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir() . '/mstv-storage-test-' . bin2hex(random_bytes(6));
        mkdir($this->storagePath, 0777, true);

        file_put_contents($this->storagePath . '/contract.pdf', "%PDF-1.4\nabc");
        mkdir($this->storagePath . '/nested', 0777, true);
        file_put_contents($this->storagePath . '/nested/brief.txt', str_repeat('b', 5));

        file_put_contents($this->storagePath . '/.htaccess', str_repeat('x', 50));
        file_put_contents($this->storagePath . '/web.config', str_repeat('y', 50));
        file_put_contents($this->storagePath . '/index.php', str_repeat('z', 50));
        file_put_contents($this->storagePath . '/.mstv-storage', str_repeat('m', 50));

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

    private function unavailableHostQuota(): MSTV_Hosting_Quota
    {
        $quota = $this->createMock(MSTV_Hosting_Quota::class);
        $quota->method('detect')->willReturn([
            'available' => false,
            'source' => 'host',
            'total_bytes' => 0,
            'free_bytes' => 0,
            'used_bytes' => 0,
            'free_percentage' => 0,
        ]);

        return $quota;
    }

    public function test_get_storage_stats_uses_real_teamvault_storage_usage(): void
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['relative_path' => 'contract.pdf', 'file_size' => 999],
            (object) ['relative_path' => 'nested/brief.txt', 'file_size' => 999],
        ]);

        $storage = new MSTV_Storage(new MSTV_Settings(), null, $this->unavailableHostQuota());
        $filesystemProperty = new ReflectionProperty(MSTV_Storage::class, 'filesystem');
        $filesystemProperty->setValue($storage, new class($this->storagePath) extends MSTV_Filesystem {
            public function get_disk_stats(): array
            {
                return [
                    'available' => true,
                    'total_bytes' => 1000,
                    'free_bytes' => 400,
                    'used_bytes' => 600,
                    'free_percentage' => 40.0,
                ];
            }
        });

        $stats = $storage->get_storage_stats($filesRepo);

        self::assertSame(17, $stats['plugin_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(17), $stats['plugin_used_formatted']);
        self::assertTrue($stats['disk']['available']);
        self::assertSame('volume', $stats['disk']['source']);
        self::assertSame(583, $stats['other_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(583), $stats['other_used_formatted']);
        self::assertSame(MSTV_Helpers::format_filesize(1000), $stats['disk_total_formatted']);
        self::assertSame(MSTV_Helpers::format_filesize(400), $stats['disk_free_formatted']);
        self::assertSame(MSTV_Helpers::format_filesize(600), $stats['disk_used_formatted']);
    }

    public function test_get_storage_stats_uses_registered_files_when_directory_listing_is_unavailable(): void
    {
        $filesystem = $this->createMock(MSTV_Filesystem::class);
        $filesystem->method('get_base_path')->willReturn('/home/example/private-documents');
        $filesystem->method('get_disk_stats')->willReturn([
            'available' => false,
            'total_bytes' => 0,
            'free_bytes' => 0,
            'used_bytes' => 0,
            'free_percentage' => 0,
        ]);
        $filesystem->expects(self::never())->method('list_directory');
        $filesystem->method('is_file')->willReturnMap([
            ['contracts/quote.pdf', true],
            ['contracts/spec.txt', true],
            ['contracts/missing.pdf', false],
        ]);
        $filesystem->method('get_file_size')->willReturnMap([
            ['contracts/quote.pdf', 12],
            ['contracts/spec.txt', 5],
        ]);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['relative_path' => 'contracts/quote.pdf', 'file_size' => 999],
            (object) ['relative_path' => 'contracts/spec.txt', 'file_size' => 999],
            (object) ['relative_path' => 'contracts/missing.pdf', 'file_size' => 999],
        ]);

        $storage = new MSTV_Storage(new MSTV_Settings(), null, $this->unavailableHostQuota());
        $filesystemProperty = new ReflectionProperty(MSTV_Storage::class, 'filesystem');
        $filesystemProperty->setValue($storage, $filesystem);

        $stats = $storage->get_storage_stats($filesRepo);

        self::assertSame(17, $stats['plugin_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(17), $stats['plugin_used_formatted']);
        self::assertFalse($stats['disk']['available']);
        self::assertSame(0, $stats['other_used_bytes']);
        self::assertSame('', $stats['other_used_formatted']);
        self::assertSame('', $stats['disk_total_formatted']);
        self::assertSame('', $stats['disk_free_formatted']);
        self::assertSame('', $stats['disk_used_formatted']);
    }

    public function test_get_storage_stats_computes_other_usage_from_volume(): void
    {
        $filesystem = $this->createMock(MSTV_Filesystem::class);
        $filesystem->method('get_base_path')->willReturn('/home/example/private-documents');
        $filesystem->method('get_disk_stats')->willReturn([
            'available' => true,
            'total_bytes' => 1000,
            'free_bytes' => 400,
            'used_bytes' => 600,
            'free_percentage' => 40.0,
        ]);
        $filesystem->method('is_file')->willReturnMap([
            ['contracts/quote.pdf', true],
        ]);
        $filesystem->method('get_file_size')->willReturnMap([
            ['contracts/quote.pdf', 100],
        ]);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['relative_path' => 'contracts/quote.pdf', 'file_size' => 999],
        ]);

        $storage = new MSTV_Storage(new MSTV_Settings(), null, $this->unavailableHostQuota());
        $filesystemProperty = new ReflectionProperty(MSTV_Storage::class, 'filesystem');
        $filesystemProperty->setValue($storage, $filesystem);

        $stats = $storage->get_storage_stats($filesRepo);

        self::assertSame(100, $stats['plugin_used_bytes']);
        self::assertSame(500, $stats['other_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(500), $stats['other_used_formatted']);
    }

    public function test_get_storage_stats_prefers_host_account_quota(): void
    {
        $hostQuota = $this->createMock(MSTV_Hosting_Quota::class);
        $hostQuota->method('detect')->willReturn([
            'available' => true,
            'source' => 'cpanel',
            'total_bytes' => 1000,
            'free_bytes' => 400,
            'used_bytes' => 600,
            'free_percentage' => 40.0,
        ]);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['relative_path' => 'contract.pdf', 'file_size' => 999],
            (object) ['relative_path' => 'nested/brief.txt', 'file_size' => 999],
        ]);

        $storage = new MSTV_Storage(new MSTV_Settings(), null, $hostQuota);
        $stats = $storage->get_storage_stats($filesRepo);

        self::assertSame('cpanel', $stats['disk']['source']);
        self::assertSame(17, $stats['plugin_used_bytes']);
        self::assertSame(583, $stats['other_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(583), $stats['other_used_formatted']);
    }

    public function test_get_storage_stats_deduplicates_same_relative_path(): void
    {
        $filesystem = $this->createMock(MSTV_Filesystem::class);
        $filesystem->method('get_base_path')->willReturn('/home/example/private-documents');
        $filesystem->method('get_disk_stats')->willReturn([
            'available' => false,
            'total_bytes' => 0,
            'free_bytes' => 0,
            'used_bytes' => 0,
            'free_percentage' => 0,
        ]);
        $filesystem->method('is_file')->willReturnMap([
            ['contracts/quote.pdf', true],
        ]);
        $filesystem->expects(self::once())->method('get_file_size')->with('contracts/quote.pdf')->willReturn(12);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([
            (object) ['relative_path' => 'contracts/quote.pdf'],
            (object) ['relative_path' => 'contracts/quote.pdf'],
        ]);

        $storage = new MSTV_Storage(new MSTV_Settings(), null, $this->unavailableHostQuota());
        $filesystemProperty = new ReflectionProperty(MSTV_Storage::class, 'filesystem');
        $filesystemProperty->setValue($storage, $filesystem);

        $stats = $storage->get_storage_stats($filesRepo);

        self::assertSame(12, $stats['plugin_used_bytes']);
        self::assertSame(MSTV_Helpers::format_filesize(12), $stats['plugin_used_formatted']);
    }

    public function test_reindex_skips_files_that_violate_upload_policy(): void
    {
        file_put_contents($this->storagePath . '/shell.php', '<?php echo "bad";');
        file_put_contents($this->storagePath . '/mislabeled.pdf', 'plain text');

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_all')->willReturn([]);
        $folderRepo->method('create')->willReturn(1);

        $createdFiles = [];
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([]);
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$createdFiles): int {
            $createdFiles[] = $data;

            return count($createdFiles);
        });

        $storage = new MSTV_Storage(new MSTV_Settings());
        $result = $storage->reindex_storage_records($folderRepo, $filesRepo, 7);

        self::assertTrue($result['success']);
        self::assertSame(2, $result['files_created']);
        self::assertSame(2, $result['files_skipped']);
        self::assertSame(['contract.pdf', 'nested/brief.txt'], array_column($createdFiles, 'relative_path'));
    }

    public function test_reindex_skips_internal_version_and_trash_directories(): void
    {
        mkdir($this->storagePath . '/.mstv-versions/12', 0777, true);
        file_put_contents($this->storagePath . '/.mstv-versions/12/abcdef.pdf', "%PDF-1.4\nv1");
        mkdir($this->storagePath . '/.mstv-trash', 0777, true);
        file_put_contents($this->storagePath . '/.mstv-trash/staged.pdf', "%PDF-1.4\nstaged");

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_all')->willReturn([]);

        $createdFolders = [];
        $folderRepo->method('create')->willReturnCallback(static function (array $data) use (&$createdFolders): int {
            $createdFolders[] = (string) $data['relative_path'];

            return count($createdFolders);
        });

        $createdFiles = [];
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([]);
        $filesRepo->method('create')->willReturnCallback(static function (array $data) use (&$createdFiles): int {
            $createdFiles[] = (string) $data['relative_path'];

            return count($createdFiles);
        });

        $result = (new MSTV_Storage(new MSTV_Settings()))->reindex_storage_records($folderRepo, $filesRepo, 7);

        self::assertTrue($result['success']);
        self::assertSame(['nested'], $createdFolders, 'Only real folders may be imported; internal storage directories must stay out.');
        self::assertNotContains('.mstv-versions', $createdFolders);
        self::assertNotContains('.mstv-versions/12', $createdFolders);
        self::assertSame(
            ['contract.pdf', 'nested/brief.txt'],
            array_values(array_intersect($createdFiles, ['contract.pdf', 'nested/brief.txt']))
        );
        self::assertNotContains('.mstv-versions/12/abcdef.pdf', $createdFiles);
        self::assertNotContains('.mstv-trash/staged.pdf', $createdFiles);
    }

    public function test_reindex_reports_metadata_insert_failure(): void
    {
        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find_all')->willReturn([]);
        $folderRepo->method('create')->willReturn(1);

        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find_all')->willReturn([]);
        $filesRepo->method('create')->willReturn(0);

        $result = (new MSTV_Storage(new MSTV_Settings()))->reindex_storage_records($folderRepo, $filesRepo, 7);

        self::assertFalse($result['success']);
        self::assertSame('Unable to save the changes. Please try again.', $result['error']);
        self::assertSame(0, $result['files_created']);
    }

    public function test_upload_rejects_a_destination_that_fails_verified_path_checks(): void
    {
        $filesystem = $this->createMock(MSTV_Filesystem::class);
        $filesystem->method('get_base_path')->willReturn($this->storagePath);
        $filesystem->method('is_writable')->willReturn(true);
        $filesystem->expects(self::once())
            ->method('get_verified_path')
            ->with(self::callback(static fn (string $path): bool => str_starts_with($path, 'linked/')), true)
            ->willReturn(false);
        $filesystem->expects(self::never())->method('resolve');

        $folderRepo = $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
        $folderRepo->method('find')->with(9)->willReturn((object) ['relative_path' => 'linked']);

        $storage = new MSTV_Storage(new MSTV_Settings());
        $filesystemProperty = new ReflectionProperty(MSTV_Storage::class, 'filesystem');
        $filesystemProperty->setValue($storage, $filesystem);

        $result = $storage->store_uploaded_file([
            'name' => 'contract.pdf',
            'tmp_name' => $this->storagePath . '/contract.pdf',
        ], 9, $folderRepo);

        self::assertFalse($result['success']);
        self::assertSame('Invalid destination path.', $result['error']);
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
