<?php

defined('ABSPATH') || exit;

/**
 * Import Media Library attachments into the TeamVault vault.
 *
 * Attachments are copied, never moved or deleted: the Media Library keeps its
 * originals. Every file is validated, checked against the quota and deduplicated
 * by checksum before a vault record is created.
 */
final class MSTV_Media_Import
{
    private const MAX_IMPORT_ITEMS = 100;

    private MSTV_Settings $settings;
    private MSTV_Storage $storage;
    private MSTV_Repository_Folders $folderRepo;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Validator $validator;
    private ?MSTV_Quota $quota;
    /** @var callable|null */
    private $attachmentResolver;

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Storage $storage,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Repository_Files $filesRepo,
        MSTV_Validator $validator,
        ?MSTV_Quota $quota = null,
        ?callable $attachmentResolver = null
    ) {
        $this->settings = $settings;
        $this->storage = $storage;
        $this->folderRepo = $folderRepo;
        $this->filesRepo = $filesRepo;
        $this->validator = $validator;
        $this->quota = $quota;
        $this->attachmentResolver = $attachmentResolver;
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int}
     */
    public function list_attachments(int $page = 1, int $perPage = 25, string $search = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $result = [
            'items' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
        ];

        if (!class_exists('\WP_Query')) {
            return $result;
        }

        $query = new \WP_Query([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => $perPage,
            'paged' => $page,
            's' => $search,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
        ]);

        $result['total'] = (int) $query->found_posts;

        foreach ((array) $query->posts as $attachmentId) {
            $attachment = $this->resolve_attachment((int) $attachmentId);

            if (($attachment['path'] ?? '') === '') {
                continue;
            }

            $result['items'][] = [
                'id' => (int) $attachmentId,
                'title' => (string) ($attachment['title'] ?? ''),
                'mime' => (string) ($attachment['mime'] ?? ''),
                'extension' => strtolower(pathinfo((string) $attachment['path'], PATHINFO_EXTENSION)),
                'size' => (int) ($attachment['size'] ?? 0),
                'date' => (string) ($attachment['date'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * @param int[] $attachmentIds
     * @return array{restored:int,skipped:int,failed:int}|\WP_Error
     */
    public function import_attachments(array $attachmentIds, ?int $targetFolderId, int $createdBy)
    {
        $attachmentIds = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => is_scalar($id) ? absint($id) : 0,
            $attachmentIds
        ))));

        if (empty($attachmentIds)) {
            return new \WP_Error(
                'mstv_media_empty',
                __('Select at least one item.', 'mikesoft-teamvault')
            );
        }

        if (count($attachmentIds) > self::MAX_IMPORT_ITEMS) {
            return new \WP_Error(
                'mstv_media_limit',
                __('Too many items selected.', 'mikesoft-teamvault')
            );
        }

        $folderId = $targetFolderId;
        $folderPath = '';

        if ($folderId !== null) {
            $folder = $this->folderRepo->find($folderId);

            if (!$folder) {
                return new \WP_Error(
                    'mstv_target_missing',
                    __('The selected restore folder does not exist.', 'mikesoft-teamvault')
                );
            }

            $folderPath = (string) $folder->relative_path;
        }

        $createdBy = $createdBy > 0 ? $createdBy : get_current_user_id();
        $stats = [
            'restored' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        foreach ($attachmentIds as $attachmentId) {
            $outcome = $this->import_attachment($attachmentId, $folderId, $folderPath, $createdBy);

            if ($outcome === 'restored') {
                $stats['restored']++;
            } elseif ($outcome === 'skipped') {
                $stats['skipped']++;
            } else {
                $stats['failed']++;
            }
        }

        if ($stats['restored'] > 0) {
            $this->storage->invalidate_usage_cache();
        }

        return $stats;
    }

    /**
     * @return 'restored'|'skipped'|'failed'
     */
    private function import_attachment(int $attachmentId, ?int $folderId, string $folderPath, int $createdBy): string
    {
        $attachment = $this->resolve_attachment($attachmentId);
        $path = (string) ($attachment['path'] ?? '');

        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return 'failed';
        }

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $mimeType = (string) ($attachment['mime'] ?? '');
        $size = (int) filesize($path);

        if ($extension === '' || !$this->validator->validate_extension($extension)) {
            return 'skipped';
        }

        if ($mimeType !== '' && !$this->validator->validate_extension_mime_pair($extension, $mimeType)) {
            return 'skipped';
        }

        if (!$this->validator->validate_file_size($size)) {
            return 'skipped';
        }

        if ($this->quota !== null && $this->quota->check_upload($createdBy, $size) !== null) {
            return 'skipped';
        }

        $checksum = md5_file($path);

        if (!is_string($checksum) || $checksum === '') {
            return 'failed';
        }

        if ($this->file_exists_with_checksum($folderId, $checksum)) {
            return 'skipped';
        }

        $storedName = MSTV_Helpers::generate_secure_filename($extension);
        $relativePath = $this->unique_path($folderPath, $storedName);
        $destination = $this->storage->get_filesystem()->get_verified_path($relativePath, true);

        if ($destination === false) {
            return 'failed';
        }

        wp_mkdir_p(dirname($destination));

        if (!copy($path, $destination)) {
            return 'failed';
        }

        $displayName = trim((string) ($attachment['title'] ?? ''));

        if ($displayName === '') {
            $displayName = pathinfo($path, PATHINFO_FILENAME);
        }

        $fileId = $this->filesRepo->create([
            'folder_id' => $folderId,
            'original_name' => basename($path),
            'stored_name' => basename($relativePath),
            'display_name' => $displayName,
            'relative_path' => $relativePath,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'file_size' => $size,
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
                'folder_id' => $folderId,
                'extension' => $extension,
                'mime_type' => $mimeType,
                'file_size' => $size,
            ]);
        }

        return 'restored';
    }

    /**
     * @return array{path?:string,mime?:string,title?:string,size?:int,date?:string}
     */
    private function resolve_attachment(int $attachmentId): array
    {
        if ($this->attachmentResolver !== null) {
            $resolved = call_user_func($this->attachmentResolver, $attachmentId);

            return is_array($resolved) ? $resolved : [];
        }

        if (!function_exists('get_attached_file')) {
            return [];
        }

        $path = (string) get_attached_file($attachmentId);

        return [
            'path' => $path,
            'mime' => function_exists('get_post_mime_type') ? (string) get_post_mime_type($attachmentId) : '',
            'title' => function_exists('get_the_title') ? (string) get_the_title($attachmentId) : '',
            'size' => $path !== '' && is_file($path) ? (int) filesize($path) : 0,
            'date' => function_exists('get_the_date') ? (string) get_the_date('', $attachmentId) : '',
        ];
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
}
