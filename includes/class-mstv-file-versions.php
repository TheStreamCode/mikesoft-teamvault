<?php

defined('ABSPATH') || exit;

/**
 * Immutable local file versions.
 *
 * A new version replaces the current binary and snapshots the previous content
 * first, so every overwrite is reversible until retention trims it.
 */
final class MSTV_File_Versions
{
    public const OPTION_ENABLED = 'mstv_versioning_enabled';
    public const OPTION_RETENTION = 'mstv_versioning_retention';
    public const RETENTION_CHOICES = [1, 3, 5, 10, 20];
    private const VERSIONS_DIRECTORY = '.mstv-versions';

    private MSTV_Settings $settings;
    private MSTV_Storage $storage;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Repository_File_Versions $versionsRepo;
    private MSTV_Validator $validator;
    private ?MSTV_Quota $quota;

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Storage $storage,
        MSTV_Repository_Files $filesRepo,
        MSTV_Repository_File_Versions $versionsRepo,
        MSTV_Validator $validator,
        ?MSTV_Quota $quota = null
    ) {
        $this->settings = $settings;
        $this->storage = $storage;
        $this->filesRepo = $filesRepo;
        $this->versionsRepo = $versionsRepo;
        $this->validator = $validator;
        $this->quota = $quota;
    }

    public function is_enabled(): bool
    {
        return (bool) get_option(self::OPTION_ENABLED, false);
    }

    public function retention(): int
    {
        $value = (int) get_option(self::OPTION_RETENTION, 5);

        return in_array($value, self::RETENTION_CHOICES, true) ? $value : 5;
    }

    /**
     * Replace the current binary with new content and keep the previous content
     * as a version.
     *
     * @return array{success:bool,version_id?:int}|\WP_Error
     */
    public function replace_with_version(int $fileId, string $tmpPath, string $originalName, int $createdBy)
    {
        if (!$this->is_enabled()) {
            return new \WP_Error(
                'mstv_versioning_disabled',
                __('Versioning is disabled.', 'mikesoft-teamvault'),
                ['status' => 403]
            );
        }

        $file = $this->filesRepo->find($fileId);

        if (!$file) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            return new \WP_Error('mstv_version_source', __('Unable to read the file.', 'mikesoft-teamvault'));
        }

        $extension = strtolower((string) $file->extension);
        $mimeType = (string) $file->mime_type;
        $size = (int) filesize($tmpPath);

        if ($size <= 0 || !$this->validator->validate_file_size($size)) {
            return new \WP_Error('mstv_version_size', __('The file is too large.', 'mikesoft-teamvault'));
        }

        $scan = $this->validator->scan_file_content($tmpPath, $extension, $mimeType);

        if (empty($scan['valid'])) {
            return new \WP_Error(
                'mstv_version_type',
                __('The new version does not match the file type.', 'mikesoft-teamvault')
            );
        }

        if ($this->quota !== null && $this->quota->check_upload($createdBy, $size) !== null) {
            return new \WP_Error('quota_exceeded', __('Upload blocked: this would exceed the storage quota.', 'mikesoft-teamvault'));
        }

        $snapshotId = $this->snapshot_current($file, $createdBy);

        if ($snapshotId === null) {
            return new \WP_Error(
                'mstv_version_snapshot',
                __('Unable to save the previous version.', 'mikesoft-teamvault')
            );
        }

        $currentPath = $this->storage->get_filesystem()->get_verified_path((string) $file->relative_path, true);

        if ($currentPath === false) {
            return new \WP_Error('mstv_version_path', __('A restored file path was rejected by the storage boundary.', 'mikesoft-teamvault'));
        }

        if (!$this->overwrite_file($currentPath, $tmpPath)) {
            return new \WP_Error('mstv_version_write', __('Unable to write the new version.', 'mikesoft-teamvault'));
        }

        $checksum = (string) md5_file($currentPath);

        if (!$this->filesRepo->update((int) $file->id, [
            'original_name' => $originalName !== '' ? $originalName : (string) $file->original_name,
            'stored_name' => basename($currentPath),
            'file_size' => $size,
            'checksum' => $checksum,
        ])) {
            return new \WP_Error('mstv_version_record', __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'));
        }

        $this->storage->invalidate_usage_cache();
        $this->prune((int) $file->id);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_updated((int) $file->id, [
                'display_name' => (string) $file->display_name,
                'version_id' => $snapshotId,
            ]);
        }

        return [
            'success' => true,
            'version_id' => $snapshotId,
        ];
    }

    /**
     * Restore a previous version over the current binary, snapshotting the
     * current content first.
     *
     * @return array{success:bool,version_id?:int}|\WP_Error
     */
    public function restore(int $versionId, int $createdBy)
    {
        if (!$this->is_enabled()) {
            return new \WP_Error(
                'mstv_versioning_disabled',
                __('Versioning is disabled.', 'mikesoft-teamvault'),
                ['status' => 403]
            );
        }

        $version = $this->versionsRepo->find($versionId);

        if (!$version) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $file = $this->filesRepo->find((int) $version->file_id);

        if (!$file) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $versionPath = $this->storage->get_filesystem()->get_verified_path((string) $version->relative_path);

        if ($versionPath === false) {
            return new \WP_Error('mstv_version_missing', __('The selected version is missing from storage.', 'mikesoft-teamvault'));
        }

        $currentPath = $this->storage->get_filesystem()->get_verified_path((string) $file->relative_path, true);

        if ($currentPath === false) {
            return new \WP_Error('mstv_version_path', __('A restored file path was rejected by the storage boundary.', 'mikesoft-teamvault'));
        }

        $snapshotId = $this->snapshot_current($file, $createdBy);

        if ($snapshotId === null) {
            return new \WP_Error(
                'mstv_version_snapshot',
                __('Unable to save the previous version.', 'mikesoft-teamvault')
            );
        }

        if (!$this->overwrite_file($currentPath, $versionPath)) {
            return new \WP_Error('mstv_version_write', __('Unable to write the new version.', 'mikesoft-teamvault'));
        }

        if (!$this->filesRepo->update((int) $file->id, [
            'file_size' => (int) $version->file_size,
            'checksum' => (string) $version->checksum,
        ])) {
            return new \WP_Error('mstv_version_record', __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'));
        }

        $this->storage->invalidate_usage_cache();
        $this->prune((int) $file->id);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_updated((int) $file->id, [
                'display_name' => (string) $file->display_name,
                'restored_version_id' => $versionId,
            ]);
        }

        return [
            'success' => true,
            'version_id' => $versionId,
        ];
    }

    public function find(int $versionId): ?object
    {
        return $this->versionsRepo->find($versionId);
    }

    /**
     * @return array<int,object>
     */
    public function list_for_file(int $fileId): array
    {
        return $this->versionsRepo->find_by_file($fileId);
    }

    public function delete_for_file(int $fileId): void
    {
        foreach ($this->versionsRepo->find_by_file($fileId) as $version) {
            $this->storage->get_filesystem()->delete_file((string) $version->relative_path);
        }

        $this->versionsRepo->delete_by_file($fileId);
    }

    /**
     * Keep only the newest versions allowed by the retention setting.
     */
    public function prune(int $fileId): int
    {
        $keep = $this->retention();
        $deleted = 0;

        foreach ($this->versionsRepo->find_by_file($fileId) as $index => $version) {
            if ($index < $keep) {
                continue;
            }

            $this->storage->get_filesystem()->delete_file((string) $version->relative_path);

            if ($this->versionsRepo->delete((int) $version->id)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function total_bytes(): int
    {
        return $this->versionsRepo->sum_size();
    }

    private function snapshot_current(object $file, int $createdBy): ?int
    {
        $currentPath = $this->storage->get_filesystem()->get_verified_path((string) $file->relative_path);

        if ($currentPath === false) {
            return null;
        }

        $extension = (string) $file->extension;
        $directory = self::VERSIONS_DIRECTORY . '/' . (int) $file->id;

        // get_verified_path() requires the parent directory to exist, so create the
        // container first and the per-file directory after it.
        if (!$this->storage->get_filesystem()->create_directory(self::VERSIONS_DIRECTORY)) {
            return null;
        }

        if (!$this->storage->get_filesystem()->create_directory($directory)) {
            return null;
        }

        $relativePath = $directory . '/' . bin2hex(random_bytes(16)) . ($extension !== '' ? '.' . $extension : '');
        $destination = $this->storage->get_filesystem()->get_verified_path($relativePath, true);

        if ($destination === false || !copy($currentPath, $destination)) {
            return null;
        }

        $versionId = $this->versionsRepo->create([
            'file_id' => (int) $file->id,
            'version_no' => $this->versionsRepo->next_version_no((int) $file->id),
            'relative_path' => $relativePath,
            'original_name' => (string) $file->original_name,
            'file_size' => (int) $file->file_size,
            'checksum' => (string) $file->checksum,
            'mime_type' => (string) $file->mime_type,
            'created_by' => $createdBy,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        if ($versionId <= 0) {
            $this->storage->get_filesystem()->delete_file($relativePath);

            return null;
        }

        return $versionId;
    }

    private function overwrite_file(string $destination, string $source): bool
    {
        $temporary = $destination . '.mstv-new-' . bin2hex(random_bytes(6));

        if (!copy($source, $temporary)) {
            if (file_exists($temporary)) {
                wp_delete_file($temporary);
            }

            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace inside the same directory; WP_Filesystem::move() is not guaranteed to be atomic.
        if (!rename($temporary, $destination)) {
            wp_delete_file($temporary);

            return false;
        }

        return true;
    }
}
