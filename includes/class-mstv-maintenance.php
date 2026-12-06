<?php

defined('ABSPATH') || exit;

/**
 * Maintenance operations shared by the admin tools, WP-Cron and WP-CLI.
 *
 * Methods return data and never print output, so the same implementation can
 * back an admin handler, a scheduled event or a CLI command.
 */
final class MSTV_Maintenance
{
    private MSTV_Settings $settings;
    private MSTV_Storage $storage;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Repository_Folders $folderRepo;

    public function __construct(
        MSTV_Settings $settings,
        ?MSTV_Storage $storage = null,
        ?MSTV_Repository_Files $filesRepo = null,
        ?MSTV_Repository_Folders $folderRepo = null
    ) {
        $this->settings = $settings;
        $this->storage = $storage ?? new MSTV_Storage($settings);
        $this->filesRepo = $filesRepo ?? new MSTV_Repository_Files();
        $this->folderRepo = $folderRepo ?? new MSTV_Repository_Folders();
    }

    /**
     * Count file records whose binary is missing from private storage.
     */
    public function count_orphaned_files(bool $useCache = true): int
    {
        if ($useCache) {
            $cached = get_transient($this->orphan_count_cache_key());

            if ($cached !== false) {
                return (int) $cached;
            }
        }

        $filesystem = $this->storage->get_filesystem();
        $count = 0;

        foreach ($this->filesRepo->find_all() as $file) {
            if (!$filesystem->is_file((string) $file->relative_path)) {
                $count++;
            }
        }

        set_transient($this->orphan_count_cache_key(), $count, 5 * MINUTE_IN_SECONDS);

        return $count;
    }

    /**
     * Delete file records whose binary is missing. Returns the deleted count.
     */
    public function cleanup_orphans(): int
    {
        MSTV_Hooks::do_maintenance_started('cleanup_orphans');

        $filesystem = $this->storage->get_filesystem();
        $deletedCount = 0;

        foreach ($this->filesRepo->find_all() as $file) {
            if ($filesystem->is_file((string) $file->relative_path)) {
                continue;
            }

            if ($this->filesRepo->delete((int) $file->id)) {
                $deletedCount++;
            }
        }

        delete_transient($this->orphan_count_cache_key());
        $this->storage->invalidate_usage_cache();

        MSTV_Hooks::do_maintenance_completed('cleanup_orphans', [
            'deleted_count' => $deletedCount,
        ]);

        return $deletedCount;
    }

    /**
     * Rebuild file and folder records from the private storage directory.
     */
    public function reindex_storage(int $createdBy): array
    {
        MSTV_Hooks::do_maintenance_started('reindex_storage');

        $result = $this->storage->reindex_storage_records(
            $this->folderRepo,
            $this->filesRepo,
            $createdBy
        );

        MSTV_Hooks::do_maintenance_completed('reindex_storage', $result);

        return $result;
    }

    /**
     * Delete trashed files whose retention window has expired.
     */
    public function purge_expired_trash(): int
    {
        MSTV_Hooks::do_maintenance_started('trash_purge');

        $trash = new MSTV_Trash(
            $this->settings,
            $this->storage,
            $this->filesRepo,
            $this->folderRepo,
            new MSTV_Repository_Trash()
        );
        $purged = $trash->purge_expired();

        MSTV_Hooks::do_maintenance_completed('trash_purge', [
            'purged_count' => $purged,
        ]);

        return $purged;
    }

    private function orphan_count_cache_key(): string
    {
        return 'mstv_orphan_count_' . get_current_blog_id();
    }
}
