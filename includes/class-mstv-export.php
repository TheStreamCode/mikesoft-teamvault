<?php

defined('ABSPATH') || exit;

class MSTV_Export
{
    private const MAX_EXPORT_FILES = 5000;

    private MSTV_Storage $storage;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Repository_Folders $folderRepo;
    private MSTV_Auth $auth;
    private ?MSTV_Permissions $permissions;
    private string $currentZipPath = '';
    private int $currentFileCount = 0;
    private array $reservedArchivePaths = [];
    private array $visitedFolderIds = [];
    private array $manifestFolders = [];
    private array $manifestFiles = [];

    public function __construct(
        MSTV_Storage $storage,
        MSTV_Repository_Files $filesRepo,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Auth $auth,
        ?MSTV_Permissions $permissions = null
    ) {
        $this->storage = $storage;
        $this->filesRepo = $filesRepo;
        $this->folderRepo = $folderRepo;
        $this->auth = $auth;
        $this->permissions = $permissions;
    }

    public function export_all(): void
    {
        $this->export_folder(null, 'documents-export');
    }

    public function export_selection(array $folderIds, ?string $zipName = null): void
    {
        if (!$this->auth->can_read()) {
            wp_die(
                esc_html__('Access denied.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 403]
            );
        }

        if (!class_exists('ZipArchive')) {
            wp_die(
                esc_html__('ZipArchive is not available on this server. Contact the server administrator.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        $selectedFolders = $this->get_selected_export_folders($folderIds);

        if (empty($selectedFolders)) {
            wp_die(
                esc_html__('No folders selected for export.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 400]
            );
        }

        $zipName = $zipName ?: 'selected-folders-export';
        $zipPath = $this->create_temp_zip_path($zipName);

        $this->currentZipPath = $zipPath;
        $this->currentFileCount = 0;
        $this->reservedArchivePaths = [];
        $this->visitedFolderIds = [];
        $this->manifestFolders = [];
        $this->manifestFiles = [];
        register_shutdown_function([$this, 'cleanup_zip']);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_started(null, $zipPath);
        }

        $zip = new ZipArchive();
        $result = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($result !== true) {
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Unable to create the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        try {
            $usedPaths = [];

            foreach ($selectedFolders as $folder) {
                $folderPath = $this->build_unique_zip_path($folder->name, $usedPaths);
                if (!$zip->addEmptyDir($folderPath)) {
                    throw new \RuntimeException('Unable to add folder to export');
                }
                $this->manifestFolders[] = [
                    'path' => $folderPath,
                    'name' => (string) $folder->name,
                ];
                $this->add_folder_to_zip($zip, (int) $folder->id, $folderPath);
            }

            $this->add_manifest_to_zip($zip);

            if (!$zip->close()) {
                throw new \RuntimeException('Unable to finalize export');
            }
        } catch (\Throwable $e) {
            $zip->close();
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Error while creating the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_completed(null, $zipPath, $this->currentFileCount);
        }

        $this->stream_zip($zipPath, $zipName);
    }

    public function export_folder(?int $folderId, ?string $zipName = null): void
    {
        if (!$this->auth->can_read()) {
            wp_die(
                esc_html__('Access denied.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 403]
            );
        }

        if (!class_exists('ZipArchive')) {
            wp_die(
                esc_html__('ZipArchive is not available on this server. Contact the server administrator.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        $folder = $folderId ? $this->folderRepo->find($folderId) : null;

        if ($folderId && !$folder) {
            wp_die(
                esc_html__('Folder not found.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 404]
            );
        }

        if ($folderId && $this->permissions && !$this->permissions->current_user_can(
            $folderId,
            MSTV_Permissions::ACTION_DOWNLOAD
        )) {
            wp_die(
                esc_html__('Access denied.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 403]
            );
        }

        $zipName = $zipName ?: ($folder ? $this->sanitize_zip_name($folder->name) : 'documents-export');
        $zipPath = $this->create_temp_zip_path($zipName);

        $this->currentZipPath = $zipPath;
        $this->currentFileCount = 0;
        $this->reservedArchivePaths = [];
        $this->visitedFolderIds = [];
        $this->manifestFolders = [];
        $this->manifestFiles = [];
        register_shutdown_function([$this, 'cleanup_zip']);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_started($folderId, $zipPath);
        }

        $zip = new ZipArchive();
        $result = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($result !== true) {
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Unable to create the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        try {
            $this->add_folder_to_zip($zip, $folderId, '');
            $this->add_manifest_to_zip($zip);
            if (!$zip->close()) {
                throw new \RuntimeException('Unable to finalize export');
            }
        } catch (\Throwable $e) {
            $zip->close();
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Error while creating the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_completed($folderId, $zipPath, $this->currentFileCount);
        }

        $this->stream_zip($zipPath, $zipName);
    }

    /**
     * Build an export archive at a caller-provided path.
     *
     * Used by WP-CLI, which cannot stream an HTTP response. Reuses the same
     * folder traversal and manifest as the interactive exports.
     *
     * @return array{success:bool,files:int,folders:int,path:string}|\WP_Error
     */
    public function build_export_archive(?int $folderId, string $destination)
    {
        if (!class_exists('ZipArchive')) {
            return new \WP_Error(
                'mstv_zip_unavailable',
                __('ZipArchive is not available on this server. Contact the server administrator.', 'mikesoft-teamvault')
            );
        }

        if ($destination === '') {
            return new \WP_Error('mstv_export_path', __('Unable to create the ZIP file.', 'mikesoft-teamvault'));
        }

        $this->currentZipPath = $destination;
        $this->currentFileCount = 0;
        $this->reservedArchivePaths = [];
        $this->visitedFolderIds = [];
        $this->manifestFolders = [];
        $this->manifestFiles = [];

        $zip = new ZipArchive();

        if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return new \WP_Error('mstv_export_open', __('Unable to create the ZIP file.', 'mikesoft-teamvault'));
        }

        try {
            $this->add_folder_to_zip($zip, $folderId, '');
            $this->add_manifest_to_zip($zip);

            if (!$zip->close()) {
                return new \WP_Error('mstv_export_close', __('Error while creating the ZIP file.', 'mikesoft-teamvault'));
            }
        } catch (\Throwable $e) {
            $zip->close();

            return new \WP_Error('mstv_export_failed', __('Error while creating the ZIP file.', 'mikesoft-teamvault'));
        }

        return [
            'success' => true,
            'files' => $this->currentFileCount,
            'folders' => count($this->manifestFolders),
            'path' => $destination,
        ];
    }

    public function cleanup_zip(): void
    {
        if (!empty($this->currentZipPath) && file_exists($this->currentZipPath)) {
            wp_delete_file($this->currentZipPath);
        }
    }

    /**
     * Add the TeamVault export manifest at the archive root.
     *
     * The manifest records the archive paths, display names and checksums so an
     * import can restore names and verify content instead of trusting the ZIP
     * entry names alone.
     */
    private function add_manifest_to_zip(ZipArchive $zip): void
    {
        $manifest = [
            'format' => 1,
            'kind' => 'teamvault-export',
            'plugin_version' => defined('MSTV_VERSION') ? (string) MSTV_VERSION : '',
            'generated_at' => gmdate('c'),
            'counts' => [
                'folders' => count($this->manifestFolders),
                'files' => count($this->manifestFiles),
            ],
            'folders' => $this->manifestFolders,
            'files' => $this->manifestFiles,
        ];

        $json = wp_json_encode($manifest);

        if (is_string($json) && $json !== '') {
            $zip->addFromString('teamvault-export.json', $json);
        }
    }

    /**
     * Export an explicit list of files into one ZIP archive.
     *
     * Only files the current user may download are included; the rest are skipped
     * so a bulk selection can never leak a protected document.
     *
     * @param int[] $fileIds
     */
    public function export_file_ids(array $fileIds, ?string $zipName = null): void
    {
        if (!$this->auth->can_read()) {
            wp_die(
                esc_html__('Access denied.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 403]
            );
        }

        if (!class_exists('ZipArchive')) {
            wp_die(
                esc_html__('ZipArchive is not available on this server. Contact the server administrator.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        $fileIds = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => is_scalar($id) ? absint($id) : 0,
            $fileIds
        ))));

        if (empty($fileIds)) {
            wp_die(
                esc_html__('No files selected for export.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 400]
            );
        }

        $zipName = $zipName ?: 'selected-files-export';
        $zipPath = $this->create_temp_zip_path($zipName);

        $this->currentZipPath = $zipPath;
        $this->currentFileCount = 0;
        $this->reservedArchivePaths = [];
        $this->visitedFolderIds = [];
        $this->manifestFolders = [];
        $this->manifestFiles = [];
        register_shutdown_function([$this, 'cleanup_zip']);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_started(null, $zipPath);
        }

        $zip = new ZipArchive();
        $result = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($result !== true) {
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Unable to create the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        try {
            foreach ($this->collect_downloadable_files($fileIds) as $file) {
                $sourcePath = $this->storage->get_filesystem()->get_verified_path((string) $file->relative_path);

                if ($sourcePath === false || !is_file($sourcePath) || !is_readable($sourcePath)) {
                    continue;
                }

                $archivePath = $this->build_unique_file_archive_path('', $file);

                if (!$zip->addFile($sourcePath, $archivePath)) {
                    throw new \RuntimeException('Unable to add file to export');
                }

                $this->manifestFiles[] = [
                    'path' => $archivePath,
                    'display_name' => (string) $file->display_name,
                    'original_name' => (string) $file->original_name,
                    'extension' => (string) $file->extension,
                    'mime_type' => (string) $file->mime_type,
                    'file_size' => (int) $file->file_size,
                    'checksum' => (string) $file->checksum,
                ];

                $this->currentFileCount++;
            }

            $this->add_manifest_to_zip($zip);

            if (!$zip->close()) {
                throw new \RuntimeException('Unable to finalize export');
            }
        } catch (\Throwable $e) {
            $zip->close();
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Error while creating the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_export_completed(null, $zipPath, $this->currentFileCount);
        }

        $this->stream_zip($zipPath, $zipName);
    }

    /**
     * Resolve the files a bulk export may include for the current user.
     *
     * Files in folders without the download action are dropped here, so the ZIP
     * builder never has to decide on authorization.
     *
     * @param int[] $fileIds
     * @return array<int,object>
     */
    public function collect_downloadable_files(array $fileIds): array
    {
        $collected = [];

        foreach ($fileIds as $fileId) {
            if (count($collected) >= self::MAX_EXPORT_FILES) {
                break;
            }

            $file = $this->filesRepo->find((int) $fileId);

            if (!$file) {
                continue;
            }

            $folderId = $file->folder_id ? (int) $file->folder_id : null;

            if ($this->permissions && !$this->permissions->current_user_can($folderId, MSTV_Permissions::ACTION_DOWNLOAD)) {
                continue;
            }

            $collected[] = $file;
        }

        return $collected;
    }

    private function add_folder_to_zip(ZipArchive $zip, ?int $folderId, string $basePath): void
    {
        if ($folderId !== null) {
            if (isset($this->visitedFolderIds[$folderId])) {
                return;
            }

            $this->visitedFolderIds[$folderId] = true;
        }

        $canDownloadCurrent = !$this->permissions || $this->permissions->current_user_can(
            $folderId !== null && $folderId > 0 ? $folderId : null,
            MSTV_Permissions::ACTION_DOWNLOAD
        );
        $folders = $this->folderRepo->find_by_parent($folderId);

        foreach ($folders as $folder) {
            $childFolderId = (int) $folder->id;

            if (isset($this->visitedFolderIds[$childFolderId])) {
                continue;
            }

            $canDownloadFolder = !$this->permissions || $this->permissions->current_user_can(
                $childFolderId,
                MSTV_Permissions::ACTION_DOWNLOAD
            );
            $folderPath = $basePath;

            if ($canDownloadFolder) {
                $folderPath = $this->build_unique_folder_archive_path($basePath, $folder->name);
                if (!$zip->addEmptyDir($folderPath)) {
                    throw new \RuntimeException('Unable to add folder to export');
                }
                $this->manifestFolders[] = [
                    'path' => $folderPath,
                    'name' => (string) $folder->name,
                ];
            }

            $this->add_folder_to_zip($zip, $childFolderId, $folderPath);
        }

        if (!$canDownloadCurrent) {
            return;
        }

        $files = $this->filesRepo->find_by_folder($folderId);

        foreach ($files as $files) {
            if ($this->currentFileCount >= self::MAX_EXPORT_FILES) {
                throw new \RuntimeException('Export limit exceeded');
            }

            $filesPath = $this->storage->get_filesystem()->get_verified_path((string) $files->relative_path);

            if ($filesPath !== false && file_exists($filesPath) && is_readable($filesPath)) {
                $zipPath = $this->build_unique_file_archive_path($basePath, $files);
                if (!$zip->addFile($filesPath, $zipPath)) {
                    throw new \RuntimeException('Unable to add file to export');
                }
                $this->manifestFiles[] = [
                    'path' => $zipPath,
                    'display_name' => (string) $files->display_name,
                    'original_name' => (string) $files->original_name,
                    'extension' => (string) $files->extension,
                    'mime_type' => (string) $files->mime_type,
                    'file_size' => (int) $files->file_size,
                    'checksum' => (string) $files->checksum,
                ];
                $this->currentFileCount++;
            }
        }
    }

    private function get_filename_with_extension(object $files): string
    {
        return MSTV_Helpers::build_safe_download_filename((string) $files->display_name, (string) $files->extension);
    }

    private function sanitize_zip_name(string $name): string
    {
        return MSTV_Helpers::sanitize_archive_entry_segment($name, 'export');
    }

    private function get_selected_export_folders(array $folderIds): array
    {
        $folderIds = array_values(array_unique(array_filter(array_map('absint', $folderIds))));

        if (empty($folderIds)) {
            return [];
        }

        $folderMap = [];
        foreach ($this->folderRepo->find_all() as $folder) {
            $folderMap[(int) $folder->id] = $folder;
        }

        $selectedFolders = [];

        foreach ($folderIds as $folderId) {
            if (!isset($folderMap[$folderId])) {
                continue;
            }

            if ($this->permissions && !$this->permissions->current_user_can(
                $folderId,
                MSTV_Permissions::ACTION_DOWNLOAD
            )) {
                continue;
            }

            $current = $folderMap[$folderId];
            $skip = false;

            while ($current && $current->parent_id !== null) {
                $parentId = (int) $current->parent_id;

                if (in_array($parentId, $folderIds, true)) {
                    $skip = true;
                    break;
                }

                $current = $folderMap[$parentId] ?? null;
            }

            if (!$skip) {
                $selectedFolders[] = $folderMap[$folderId];
            }
        }

        return $selectedFolders;
    }

    private function build_unique_zip_path(string $folderName, array &$usedPaths): string
    {
        $baseName = $this->sanitize_zip_name($folderName);
        $candidate = $baseName;
        $suffix = 2;

        while (in_array($candidate, $usedPaths, true)) {
            $candidate = $baseName . '-' . $suffix;
            $suffix++;
        }

        $usedPaths[] = $candidate;

        return $candidate . '/';
    }

    private function build_unique_folder_archive_path(string $basePath, string $folderName): string
    {
        $baseName = MSTV_Helpers::sanitize_archive_entry_segment($folderName, 'folder');
        $candidate = $basePath . $baseName . '/';
        $suffix = 2;

        while ($this->is_reserved_archive_path($candidate)) {
            $candidate = $basePath . $baseName . '-' . $suffix . '/';
            $suffix++;
        }

        $this->reserve_archive_path($candidate);

        return $candidate;
    }

    private function build_unique_file_archive_path(string $basePath, object $files): string
    {
        $baseName = $this->get_filename_with_extension($files);
        $extension = pathinfo($baseName, PATHINFO_EXTENSION);
        $filename = pathinfo($baseName, PATHINFO_FILENAME);
        $candidate = $basePath . $baseName;
        $suffix = 2;

        while ($this->is_reserved_archive_path($candidate)) {
            $candidateName = $filename . '-' . $suffix;
            if ($extension !== '') {
                $candidateName .= '.' . $extension;
            }
            $candidate = $basePath . $candidateName;
            $suffix++;
        }

        $this->reserve_archive_path($candidate);

        return $candidate;
    }

    private function reserve_archive_path(string $path): void
    {
        $this->reservedArchivePaths[strtolower($path)] = true;
    }

    private function is_reserved_archive_path(string $path): bool
    {
        return isset($this->reservedArchivePaths[strtolower($path)]);
    }

    private function create_temp_zip_path(string $name): string
    {
        // WordPress core concatenates the provided directory as-is inside wp_tempnam(),
        // so it must already carry a trailing slash: sys_get_temp_dir() and the
        // storage base path are returned without one.
        $tempDir = trailingslashit(sys_get_temp_dir());

        if (!wp_is_writable($tempDir)) {
            $tempDir = trailingslashit($this->storage->get_base_path());
        }

        $safeName = $this->sanitize_zip_name($name);
        $tempPath = wp_tempnam($safeName . '.zip', $tempDir);

        if ($tempPath !== false) {
            return $tempPath;
        }

        return $tempDir . $safeName . '-' . bin2hex(random_bytes(8)) . '.zip';
    }

    private function stream_zip(string $zipPath, string $zipName): void
    {
        if (!is_readable($zipPath)) {
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Unable to read the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        $filesize = filesize($zipPath);
        if ($filesize === false) {
            wp_delete_file($zipPath);
            wp_die(
                esc_html__('Unable to read the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        nocache_headers();

        $safeZipName = $this->sanitize_zip_name($zipName);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safeZipName . '.zip"');
        header('Content-Length: ' . $filesize);
        header('Content-Transfer-Encoding: binary');
        header('X-Content-Type-Options: nosniff');

        if (!$this->stream_zip_file($zipPath)) {
            wp_delete_file($zipPath);

            wp_die(
                esc_html__('Unable to read the ZIP file.', 'mikesoft-teamvault'),
                esc_html__('Error', 'mikesoft-teamvault'),
                ['response' => 500]
            );
        }

        wp_delete_file($zipPath);

        exit;
    }

    private function stream_zip_file(string $zipPath): bool
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- ZIP exports need chunked streaming; WP_Filesystem::get_contents() loads full archives into memory.
        $handle = @fopen($zipPath, 'rb');

        if ($handle === false) {
            return false;
        }

        while (!feof($handle)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- ZIP exports need chunked streaming; WP_Filesystem::get_contents() loads full archives into memory.
            $chunk = fread($handle, 1048576);
            if ($chunk === false) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a local stream opened only for chunked binary output.
                fclose($handle);
                return false;
            }

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary ZIP stream output must not be escaped.
            echo $chunk;
            flush();
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a local stream opened only for chunked binary output.
        fclose($handle);

        return true;
    }
}
