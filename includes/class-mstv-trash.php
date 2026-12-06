<?php

defined('ABSPATH') || exit;

/**
 * Trash lifecycle: keep deleted files recoverable, restore them and purge them.
 *
 * Deletion stages the binary inside the private storage root before this service
 * runs, so trashing never copies file contents. The staged path becomes the
 * permanent trash path.
 */
final class MSTV_Trash
{
    public const OPTION_ENABLED = 'mstv_trash_enabled';
    public const OPTION_RETENTION_DAYS = 'mstv_trash_retention_days';
    public const RETENTION_CHOICES = [0, 7, 30, 90];

    private MSTV_Settings $settings;
    private MSTV_Storage $storage;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Repository_Folders $folderRepo;
    private MSTV_Repository_Trash $trashRepo;

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Storage $storage,
        MSTV_Repository_Files $filesRepo,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Repository_Trash $trashRepo
    ) {
        $this->settings = $settings;
        $this->storage = $storage;
        $this->filesRepo = $filesRepo;
        $this->folderRepo = $folderRepo;
        $this->trashRepo = $trashRepo;
    }

    public function is_enabled(): bool
    {
        return (bool) get_option(self::OPTION_ENABLED, true);
    }

    public function retention_days(): int
    {
        $value = (int) get_option(self::OPTION_RETENTION_DAYS, 30);

        return in_array($value, self::RETENTION_CHOICES, true) ? $value : 30;
    }

    /**
     * Move a staged file into the trash: insert the trash row, remove the file
     * record and keep the staged binary. Rolls back on any failure.
     *
     * @return array{success:bool,trash_id?:int,error?:string}
     */
    public function finalize_into_trash(object $file, string $stagedRelativePath, int $deletedBy = 0): array
    {
        $folderId = !empty($file->folder_id) ? (int) $file->folder_id : null;
        $folderPath = '';

        if ($folderId !== null) {
            $folder = $this->folderRepo->find($folderId);

            if ($folder) {
                $folderPath = (string) $folder->relative_path;
            }
        }

        $days = $this->retention_days();
        $expiresAt = $days > 0 ? gmdate('Y-m-d H:i:s', time() + ($days * DAY_IN_SECONDS)) : null;

        $trashId = $this->trashRepo->create([
            'original_file_id' => (int) $file->id,
            'folder_id' => $folderId,
            'folder_path' => $folderPath,
            'original_name' => (string) $file->original_name,
            'stored_name' => (string) $file->stored_name,
            'display_name' => (string) $file->display_name,
            'original_relative_path' => (string) $file->relative_path,
            'trash_relative_path' => $stagedRelativePath,
            'extension' => (string) $file->extension,
            'mime_type' => (string) $file->mime_type,
            'file_size' => (int) $file->file_size,
            'checksum' => (string) $file->checksum,
            'created_by' => (int) $file->created_by,
            'deleted_by' => $deletedBy,
            'deleted_at' => gmdate('Y-m-d H:i:s'),
            'expires_at' => $expiresAt,
        ]);

        if ($trashId <= 0) {
            $this->storage->restore_staged_file($stagedRelativePath, (string) $file->relative_path);

            return [
                'success' => false,
                'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ];
        }

        if (!$this->filesRepo->delete((int) $file->id)) {
            $this->trashRepo->delete($trashId);
            $this->storage->restore_staged_file($stagedRelativePath, (string) $file->relative_path);

            return [
                'success' => false,
                'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ];
        }

        $this->storage->invalidate_usage_cache();

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_trashed((int) $file->id, [
                'display_name' => (string) $file->display_name,
                'folder_id' => $folderId,
                'trash_id' => $trashId,
            ]);
        }

        return [
            'success' => true,
            'trash_id' => $trashId,
        ];
    }

    public function find(int $trashId): ?object
    {
        return $this->trashRepo->find($trashId);
    }

    /**
     * @return array<int,object>
     */
    public function list_entries(int $limit = 100, int $offset = 0): array
    {
        return $this->trashRepo->find_all($limit, $offset);
    }

    public function count(): int
    {
        return $this->trashRepo->count();
    }

    /**
     * Restore a trashed file into a folder, or into its original folder when it
     * still exists. Falls back to the storage root.
     *
     * @return array{success:bool,file_id?:int,folder_id?:?int,error?:string,status?:int}
     */
    public function restore(int $trashId, ?int $targetFolderId = null): array
    {
        $entry = $this->trashRepo->find($trashId);

        if (!$entry) {
            return [
                'success' => false,
                'error' => __('File not found.', 'mikesoft-teamvault'),
                'status' => 404,
            ];
        }

        $folderId = $targetFolderId ?? (!empty($entry->folder_id) ? (int) $entry->folder_id : null);
        $folderPath = '';

        if ($folderId !== null) {
            $folder = $this->folderRepo->find($folderId);

            if ($folder) {
                $folderPath = (string) $folder->relative_path;
            } else {
                $folderId = null;
            }
        }

        $storedName = (string) $entry->stored_name;

        if ($storedName === '') {
            $storedName = MSTV_Helpers::generate_secure_filename((string) $entry->extension);
        }

        $relativePath = $this->unique_path($folderPath, $storedName);
        $filesystem = $this->storage->get_filesystem();

        if (!$filesystem->move_file((string) $entry->trash_relative_path, $relativePath)) {
            return [
                'success' => false,
                'error' => __('Unable to restore the item.', 'mikesoft-teamvault'),
            ];
        }

        $fileId = $this->filesRepo->create([
            'folder_id' => $folderId,
            'original_name' => (string) $entry->original_name,
            'stored_name' => basename($relativePath),
            'display_name' => (string) $entry->display_name,
            'relative_path' => $relativePath,
            'extension' => (string) $entry->extension,
            'mime_type' => (string) $entry->mime_type,
            'file_size' => (int) $entry->file_size,
            'checksum' => (string) $entry->checksum,
            'created_by' => (int) $entry->created_by,
        ]);

        if ($fileId <= 0) {
            $filesystem->move_file($relativePath, (string) $entry->trash_relative_path);

            return [
                'success' => false,
                'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ];
        }

        $this->trashRepo->delete($trashId);
        $this->storage->invalidate_usage_cache();

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_restored($fileId, [
                'display_name' => (string) $entry->display_name,
                'folder_id' => $folderId,
            ]);
        }

        return [
            'success' => true,
            'file_id' => $fileId,
            'folder_id' => $folderId,
        ];
    }

    /**
     * Permanently delete one trashed file.
     *
     * @return array{success:bool,error?:string,status?:int}
     */
    public function purge(int $trashId): array
    {
        $entry = $this->trashRepo->find($trashId);

        if (!$entry) {
            return [
                'success' => false,
                'error' => __('File not found.', 'mikesoft-teamvault'),
                'status' => 404,
            ];
        }

        $filesystem = $this->storage->get_filesystem();
        $relativePath = (string) $entry->trash_relative_path;

        if ($relativePath !== '' && $filesystem->exists($relativePath) && !$filesystem->delete_file($relativePath)) {
            return [
                'success' => false,
                'error' => __('Unable to delete the files from the filesystem.', 'mikesoft-teamvault'),
            ];
        }

        if (!$this->trashRepo->delete($trashId)) {
            return [
                'success' => false,
                'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ];
        }

        $this->storage->invalidate_usage_cache();

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_trash_purged($trashId, [
                'original_file_id' => (int) $entry->original_file_id,
                'display_name' => (string) $entry->display_name,
            ]);
        }

        return ['success' => true];
    }

    public function purge_expired(): int
    {
        $purged = 0;

        foreach ($this->trashRepo->find_expired(gmdate('Y-m-d H:i:s')) as $entry) {
            $result = $this->purge((int) $entry->id);

            if ($result['success']) {
                $purged++;
            }
        }

        return $purged;
    }

    public function empty_all(): int
    {
        $purged = 0;

        foreach ($this->trashRepo->find_all(500, 0) as $entry) {
            $result = $this->purge((int) $entry->id);

            if ($result['success']) {
                $purged++;
            }
        }

        return $purged;
    }

    private function unique_path(string $folderPath, string $storedName): string
    {
        $relative = $folderPath === '' ? $storedName : trailingslashit($folderPath) . $storedName;
        $filesystem = $this->storage->get_filesystem();
        $suffix = 2;

        while ($filesystem->exists($relative)) {
            $extension = pathinfo($storedName, PATHINFO_EXTENSION);
            $base = pathinfo($storedName, PATHINFO_FILENAME);
            $candidate = $base . '-restored-' . $suffix . ($extension !== '' ? '.' . $extension : '');
            $relative = $folderPath === '' ? $candidate : trailingslashit($folderPath) . $candidate;
            $suffix++;
        }

        return $relative;
    }
}
