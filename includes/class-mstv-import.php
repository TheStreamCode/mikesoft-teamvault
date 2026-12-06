<?php

defined('ABSPATH') || exit;

/**
 * Import a TeamVault ZIP export into the current vault.
 *
 * The archive is validated by MSTV_Archive_Guard before extraction. Files are
 * streamed to a temporary path, verified, deduplicated by checksum and only then
 * moved into private storage.
 */
final class MSTV_Import
{
    private MSTV_Settings $settings;
    private MSTV_Storage $storage;
    private MSTV_Repository_Folders $folderRepo;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Validator $validator;

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Storage $storage,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Repository_Files $filesRepo,
        MSTV_Validator $validator
    ) {
        $this->settings = $settings;
        $this->storage = $storage;
        $this->folderRepo = $folderRepo;
        $this->filesRepo = $filesRepo;
        $this->validator = $validator;
    }

    /**
     * @return array{restored:int,skipped:int,failed:int,folders:int}|\WP_Error
     */
    public function import_zip(string $zipPath, ?int $targetFolderId = null, int $createdBy = 0)
    {
        $guard = MSTV_Archive_Guard::inspect($zipPath, $this->max_import_bytes());

        if (is_wp_error($guard)) {
            return $guard;
        }

        $basePath = '';

        if ($targetFolderId !== null) {
            $target = $this->folderRepo->find($targetFolderId);

            if (!$target) {
                return new \WP_Error(
                    'mstv_target_missing',
                    __('The selected restore folder does not exist.', 'mikesoft-teamvault')
                );
            }

            $basePath = (string) $target->relative_path;
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return new \WP_Error('mstv_zip_open', __('Unable to read the ZIP file.', 'mikesoft-teamvault'));
        }

        $createdBy = $createdBy > 0 ? $createdBy : get_current_user_id();
        $folderMap = ['' => ['id' => $targetFolderId, 'path' => $basePath]];
        $manifestFiles = $this->manifest_files($zip);
        $stats = [
            'restored' => 0,
            'skipped' => 0,
            'failed' => 0,
            'folders' => 0,
        ];

        try {
            $numFiles = $zip->numFiles;

            for ($index = 0; $index < $numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if (!is_array($stat)) {
                    continue;
                }

                $entryName = str_replace('\\', '/', (string) ($stat['name'] ?? ''));

                if ($entryName === '' || $entryName === 'teamvault-export.json') {
                    continue;
                }

                if (substr($entryName, -1) === '/') {
                    continue;
                }

                $meta = $manifestFiles[$entryName] ?? [];
                $extension = strtolower((string) ($meta['extension'] ?? pathinfo($entryName, PATHINFO_EXTENSION)));
                $displayName = trim((string) ($meta['display_name'] ?? pathinfo($entryName, PATHINFO_FILENAME)));
                $mimeType = (string) ($meta['mime_type'] ?? '');

                if ($extension === '' || !$this->validator->validate_extension($extension)) {
                    $stats['skipped']++;
                    continue;
                }

                $parentDirectory = trim(dirname($entryName), '.');

                if ($parentDirectory === '/' || $parentDirectory === '\\') {
                    $parentDirectory = '';
                }

                $folder = $this->ensure_folder_path($parentDirectory, $folderMap, $createdBy);

                if (is_wp_error($folder)) {
                    $stats['failed']++;
                    continue;
                }

                $restored = $this->restore_entry($zip, $entryName, $extension, $displayName, $mimeType, $folder, $createdBy);

                if ($restored === 'restored') {
                    $stats['restored']++;
                } elseif ($restored === 'skipped') {
                    $stats['skipped']++;
                } else {
                    $stats['failed']++;
                }
            }
        } finally {
            $zip->close();
        }

        $this->storage->invalidate_usage_cache();
        $stats['folders'] = max(0, count($folderMap) - 1);

        return $stats;
    }

    /**
     * @param array{id:?int,path:string} $folder
     *
     * @return 'restored'|'skipped'|'failed'
     */
    private function restore_entry(
        ZipArchive $zip,
        string $entryName,
        string $extension,
        string $displayName,
        string $mimeType,
        array $folder,
        int $createdBy
    ): string {
        $temp = wp_tempnam('mstv-import-');

        if ($temp === false) {
            return 'failed';
        }

        $stream = $zip->getStream($entryName);

        if ($stream === false) {
            wp_delete_file($temp);

            return 'failed';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- The archive entry is streamed to a temporary file instead of being loaded into memory.
        $destinationHandle = fopen($temp, 'wb');

        if ($destinationHandle === false) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the archive stream used for the import copy.
            fclose($stream);
            wp_delete_file($temp);

            return 'failed';
        }

        $bytes = stream_copy_to_stream($stream, $destinationHandle);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the archive stream used for the import copy.
        fclose($stream);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the temporary destination stream used for the import copy.
        fclose($destinationHandle);

        if ($bytes === false) {
            wp_delete_file($temp);

            return 'failed';
        }

        $scan = $this->validator->scan_file_content($temp, $extension, $mimeType !== '' ? $mimeType : null);

        if (empty($scan['valid'])) {
            wp_delete_file($temp);

            return 'skipped';
        }

        $checksum = md5_file($temp);

        if (!is_string($checksum) || $checksum === '') {
            wp_delete_file($temp);

            return 'failed';
        }

        if ($this->file_exists_with_checksum($folder['id'], $checksum)) {
            wp_delete_file($temp);

            return 'skipped';
        }

        $storedName = MSTV_Helpers::generate_secure_filename($extension);
        $relativePath = $this->unique_path($folder['path'], $storedName);
        $destination = $this->storage->get_filesystem()->get_verified_path($relativePath, true);

        if ($destination === false) {
            wp_delete_file($temp);

            return 'failed';
        }

        wp_mkdir_p(dirname($destination));

        if (!copy($temp, $destination)) {
            wp_delete_file($temp);

            return 'failed';
        }

        wp_delete_file($temp);

        $fileId = $this->filesRepo->create([
            'folder_id' => $folder['id'],
            'original_name' => $entryName,
            'stored_name' => basename($relativePath),
            'display_name' => $displayName !== '' ? $displayName : basename($relativePath),
            'relative_path' => $relativePath,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'file_size' => (int) $bytes,
            'checksum' => $checksum,
            'created_by' => $createdBy,
        ]);

        if ($fileId <= 0) {
            $this->storage->get_filesystem()->delete_file($relativePath);

            return 'failed';
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_uploaded($fileId, [
                'display_name' => $displayName,
                'folder_id' => $folder['id'],
                'extension' => $extension,
                'mime_type' => $mimeType,
                'file_size' => (int) $bytes,
            ]);
        }

        return 'restored';
    }

    /**
     * @param array<string,array{id:?int,path:string}> $folderMap
     *
     * @return array{id:?int,path:string}|\WP_Error
     */
    private function ensure_folder_path(string $relativeDirectory, array &$folderMap, int $createdBy)
    {
        if ($relativeDirectory === '') {
            return $folderMap[''];
        }

        $currentPath = '';

        foreach (explode('/', $relativeDirectory) as $segment) {
            $segment = trim($segment);

            if ($segment === '' || $segment === '.') {
                continue;
            }

            $parentPath = $currentPath;
            $currentPath = $currentPath === '' ? $segment : $currentPath . '/' . $segment;

            if (isset($folderMap[$currentPath])) {
                continue;
            }

            $parent = $folderMap[$parentPath] ?? $folderMap[''];
            $name = MSTV_Helpers::sanitize_folder_name($segment);
            $validation = $this->validator->validate_folder_name($name);

            if (empty($validation['valid'])) {
                return new \WP_Error('mstv_import_folder', __('Invalid folder name.', 'mikesoft-teamvault'));
            }

            $existingId = $this->find_child_folder_id($name, $parent['id']);

            if ($existingId !== null) {
                $existing = $this->folderRepo->find($existingId);
                $folderMap[$currentPath] = [
                    'id' => $existingId,
                    'path' => $existing ? (string) $existing->relative_path : $currentPath,
                ];
                continue;
            }

            $relativePath = $this->unique_folder_path($parent['path'], $name);

            if (!$this->storage->get_filesystem()->create_directory($relativePath)) {
                return new \WP_Error('mstv_import_folder', __('Unable to create the folder.', 'mikesoft-teamvault'));
            }

            $folderId = $this->folderRepo->create([
                'parent_id' => $parent['id'],
                'name' => $name,
                'slug' => MSTV_Helpers::sanitize_folder_name($name),
                'relative_path' => $relativePath,
                'created_by' => $createdBy,
            ]);

            if ($folderId <= 0) {
                return new \WP_Error('mstv_import_folder', __('Unable to create the folder.', 'mikesoft-teamvault'));
            }

            $folderMap[$currentPath] = [
                'id' => $folderId,
                'path' => $relativePath,
            ];
        }

        return $folderMap[$currentPath] ?? $folderMap[''];
    }

    private function find_child_folder_id(string $name, ?int $parentId): ?int
    {
        foreach ($this->folderRepo->find_by_parent($parentId) as $folder) {
            if ((string) $folder->name === $name) {
                return (int) $folder->id;
            }
        }

        return null;
    }

    private function unique_folder_path(string $parentPath, string $name): string
    {
        $slug = MSTV_Helpers::sanitize_folder_name($name);
        $candidate = $parentPath === '' ? $slug : trailingslashit($parentPath) . $slug;
        $suffix = 2;

        while ($this->storage->get_filesystem()->exists($candidate)) {
            $candidate = $parentPath === '' ? $slug . '-' . $suffix : trailingslashit($parentPath) . $slug . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function unique_path(string $folderPath, string $storedName): string
    {
        $candidate = $folderPath === '' ? $storedName : trailingslashit($folderPath) . $storedName;
        $suffix = 2;

        while ($this->storage->get_filesystem()->exists($candidate)) {
            $extension = pathinfo($storedName, PATHINFO_EXTENSION);
            $base = pathinfo($storedName, PATHINFO_FILENAME);
            $name = $base . '-imported-' . $suffix . ($extension !== '' ? '.' . $extension : '');
            $candidate = $folderPath === '' ? $name : trailingslashit($folderPath) . $name;
            $suffix++;
        }

        return $candidate;
    }

    private function file_exists_with_checksum(?int $folderId, string $checksum): bool
    {
        foreach ($this->filesRepo->find_by_folder($folderId) as $file) {
            if (hash_equals((string) $file->checksum, $checksum)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function manifest_files(ZipArchive $zip): array
    {
        $raw = $zip->getFromName('teamvault-export.json');

        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $manifest = json_decode($raw, true);

        if (!is_array($manifest) || ($manifest['kind'] ?? '') !== 'teamvault-export') {
            return [];
        }

        $files = [];

        foreach ((array) ($manifest['files'] ?? []) as $entry) {
            if (is_array($entry) && isset($entry['path'])) {
                $files[(string) $entry['path']] = $entry;
            }
        }

        return $files;
    }

    private function max_import_bytes(): int
    {
        $default = MSTV_Archive_Guard::MAX_UNCOMPRESSED_BYTES;
        $value = (int) apply_filters('mstv_max_import_bytes', $default);

        return $value > 0 ? $value : $default;
    }
}
