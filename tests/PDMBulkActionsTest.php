<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMBulkActionsTest extends TestCase
{
    public function test_bulk_rejects_an_unknown_action(): void
    {
        $response = $this->controller(null)->bulk_files(new WP_REST_Request([
            'action' => 'archive',
            'ids' => [1],
        ]));

        self::assertInstanceOf(WP_Error::class, $response);
        self::assertSame('mstv_bulk_action', $response->get_error_code());
    }

    public function test_bulk_rejects_an_empty_selection(): void
    {
        $response = $this->controller(null)->bulk_files(new WP_REST_Request([
            'action' => 'delete',
            'ids' => [],
        ]));

        self::assertInstanceOf(WP_Error::class, $response);
        self::assertSame('mstv_bulk_empty', $response->get_error_code());
    }

    public function test_bulk_rejects_a_selection_over_the_limit(): void
    {
        $response = $this->controller(null)->bulk_files(new WP_REST_Request([
            'action' => 'delete',
            'ids' => range(1, 201),
        ]));

        self::assertInstanceOf(WP_Error::class, $response);
        self::assertSame('mstv_bulk_limit', $response->get_error_code());
    }

    public function test_bulk_delete_reports_partial_results(): void
    {
        $filesRepo = $this->filesRepo([
            1 => $this->file(1),
            2 => $this->file(2),
        ]);
        $filesRepo->method('delete')->willReturn(true);

        $storage = $this->storage();
        $storage->method('delete_file')->willReturnCallback(static function (int $id): array {
            if ($id === 1) {
                return [
                    'success' => true,
                    'original_relative_path' => 'docs/one.pdf',
                    'staged_relative_path' => '.mstv-trash/one.trash',
                ];
            }

            return [
                'success' => false,
                'error' => 'Storage failure',
            ];
        });

        $response = $this->controller(null, $storage, $filesRepo)->bulk_files(new WP_REST_Request([
            'action' => 'delete',
            'ids' => [1, 2],
        ]));

        self::assertInstanceOf(WP_REST_Response::class, $response);
        $data = $response->data;

        self::assertSame(1, $data['succeeded']);
        self::assertSame(1, $data['failed']);
        self::assertTrue($data['results'][0]['success']);
        self::assertFalse($data['results'][1]['success']);
        self::assertSame('Storage failure', $data['results'][1]['error']);
    }

    public function test_bulk_move_reports_partial_results(): void
    {
        $filesRepo = $this->filesRepo([
            1 => $this->file(1),
            2 => $this->file(2),
        ]);
        $filesRepo->method('move_to_folder')->willReturn(true);

        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->with(9)->willReturn((object) ['id' => 9]);

        $storage = $this->storage();
        $storage->method('move_file')->willReturnCallback(static function (int $id): array {
            if ($id === 1) {
                return [
                    'success' => true,
                    'new_relative_path' => 'target/one.pdf',
                ];
            }

            return [
                'success' => false,
                'error' => 'Target locked',
            ];
        });

        $response = $this->controller(null, $storage, $filesRepo, $folderRepo)->bulk_files(new WP_REST_Request([
            'action' => 'move',
            'ids' => [1, 2],
            'target_folder_id' => 9,
        ]));

        self::assertInstanceOf(WP_REST_Response::class, $response);
        $data = $response->data;

        self::assertSame(1, $data['succeeded']);
        self::assertSame(1, $data['failed']);
        self::assertSame('Target locked', $data['results'][1]['error']);
    }

    public function test_bulk_move_requires_an_existing_target_folder(): void
    {
        $folderRepo = $this->folderRepo();
        $folderRepo->method('find')->with(404)->willReturn(null);

        $response = $this->controller(null, null, null, $folderRepo)->bulk_files(new WP_REST_Request([
            'action' => 'move',
            'ids' => [1],
            'target_folder_id' => 404,
        ]));

        self::assertInstanceOf(WP_Error::class, $response);
        self::assertSame('not_found', $response->get_error_code());
    }

    public function test_export_collection_skips_folders_without_download_permission(): void
    {
        $filesRepo = $this->filesRepo([
            1 => $this->file(1),
            2 => $this->file(2),
        ]);

        $permissions = $this->getMockBuilder(MSTV_Permissions::class)->disableOriginalConstructor()->getMock();
        $permissions->method('current_user_can')->willReturnCallback(
            static function (?int $folderId, string $action): bool {
                return $folderId === 1 && $action === MSTV_Permissions::ACTION_DOWNLOAD;
            }
        );

        $export = new MSTV_Export(
            $this->storage(),
            $filesRepo,
            $this->folderRepo(),
            $this->auth(),
            $permissions
        );

        $collected = $export->collect_downloadable_files([1, 2, 99]);

        self::assertCount(1, $collected);
        self::assertSame(1, $collected[0]->id);
    }

    private function controller(
        ?MSTV_Permissions $permissions,
        ?MSTV_Storage $storage = null,
        ?MSTV_Repository_Files $filesRepo = null,
        ?MSTV_Repository_Folders $folderRepo = null
    ): MSTV_REST_Controller {
        return new MSTV_REST_Controller(
            new MSTV_Settings(),
            $this->auth(),
            $storage ?? $this->storage(),
            $this->createMock(MSTV_Validator::class),
            $folderRepo ?? $this->folderRepo(),
            $filesRepo ?? $this->filesRepo([]),
            $this->getMockBuilder(MSTV_Download::class)->disableOriginalConstructor()->getMock(),
            $this->getMockBuilder(MSTV_Preview::class)->disableOriginalConstructor()->getMock(),
            $this->createMock(MSTV_Logger::class),
            $permissions
        );
    }

    private function auth(): MSTV_Auth
    {
        $auth = $this->getMockBuilder(MSTV_Auth::class)->disableOriginalConstructor()->getMock();
        $auth->method('can_read')->willReturn(true);
        $auth->method('can_write')->willReturn(true);
        $auth->method('can_delete')->willReturn(true);
        $auth->method('can_admin')->willReturn(true);

        return $auth;
    }

    private function storage(): MSTV_Storage
    {
        return $this->getMockBuilder(MSTV_Storage::class)->disableOriginalConstructor()->getMock();
    }

    private function folderRepo(): MSTV_Repository_Folders
    {
        return $this->getMockBuilder(MSTV_Repository_Folders::class)->disableOriginalConstructor()->getMock();
    }

    /**
     * @param array<int,object> $filesById
     */
    private function filesRepo(array $filesById): MSTV_Repository_Files
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find')->willReturnCallback(static function (int $id) use ($filesById) {
            return $filesById[$id] ?? null;
        });

        return $filesRepo;
    }

    private function file(int $id): object
    {
        return (object) [
            'id' => $id,
            'folder_id' => $id,
            'display_name' => 'File ' . $id,
            'relative_path' => 'docs/file-' . $id . '.pdf',
            'extension' => 'pdf',
        ];
    }
}
