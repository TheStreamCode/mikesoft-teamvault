<?php

defined('ABSPATH') || exit;

/**
 * WP-CLI commands for TeamVault.
 *
 * The class is only registered when WP-CLI is running; the file itself can be
 * loaded on regular requests without side effects.
 */
final class MSTV_CLI
{
    public static function register(): void
    {
        if (!defined('WP_CLI') || !WP_CLI || !class_exists('\WP_CLI')) {
            return;
        }

        \WP_CLI::add_command('mstv reindex', [__CLASS__, 'reindex']);
        \WP_CLI::add_command('mstv cleanup', [__CLASS__, 'cleanup']);
        \WP_CLI::add_command('mstv trash list', [__CLASS__, 'trash_list']);
        \WP_CLI::add_command('mstv trash purge', [__CLASS__, 'trash_purge']);
        \WP_CLI::add_command('mstv trash restore', [__CLASS__, 'trash_restore']);
        \WP_CLI::add_command('mstv export', [__CLASS__, 'export']);
        \WP_CLI::add_command('mstv import', [__CLASS__, 'import']);
        \WP_CLI::add_command('mstv quota report', [__CLASS__, 'quota_report']);
    }

    /**
     * Rebuild folder and file records from the private storage directory.
     */
    public static function reindex(array $args, array $assocArgs): void
    {
        $result = self::maintenance()->reindex_storage(0);

        if (empty($result['success'])) {
            \WP_CLI::error((string) ($result['error'] ?? 'Reindex failed.'));

            return;
        }

        \WP_CLI::success(sprintf(
            'Reindexed %d folders and %d files (%d skipped).',
            (int) ($result['folders_created'] ?? 0),
            (int) ($result['files_created'] ?? 0),
            (int) ($result['files_skipped'] ?? 0)
        ));
    }

    /**
     * Delete file records whose binary is missing from private storage.
     */
    public static function cleanup(array $args, array $assocArgs): void
    {
        $deleted = self::maintenance()->cleanup_orphans();

        \WP_CLI::success(sprintf('Deleted %d orphaned file records.', $deleted));
    }

    /**
     * List trashed files.
     *
     * ## OPTIONS
     *
     * [--limit=<limit>]
     * : Maximum number of entries to show. Default 50.
     */
    public static function trash_list(array $args, array $assocArgs): void
    {
        $limit = isset($assocArgs['limit']) ? max(1, (int) $assocArgs['limit']) : 50;
        $trash = self::trash();
        $entries = $trash->list_entries($limit, 0);

        if ($entries === []) {
            \WP_CLI::line('Trash is empty.');

            return;
        }

        $rows = [];

        foreach ($entries as $entry) {
            $rows[] = [
                'id' => (int) $entry->id,
                'name' => (string) $entry->display_name,
                'size' => MSTV_Helpers::format_filesize((int) $entry->file_size),
                'deleted_at' => (string) $entry->deleted_at,
                'expires_at' => $entry->expires_at !== null ? (string) $entry->expires_at : 'never',
            ];
        }

        \WP_CLI\Utils\format_items('table', $rows, ['id', 'name', 'size', 'deleted_at', 'expires_at']);
    }

    /**
     * Permanently delete trashed files.
     *
     * ## OPTIONS
     *
     * [--all]
     * : Empty the whole trash instead of only the expired entries.
     */
    public static function trash_purge(array $args, array $assocArgs): void
    {
        $trash = self::trash();

        if (isset($assocArgs['all'])) {
            $purged = $trash->empty_all();
        } else {
            $purged = $trash->purge_expired();
        }

        \WP_CLI::success(sprintf('Permanently deleted %d trashed files.', $purged));
    }

    /**
     * Restore one trashed file into its original folder when possible.
     *
     * ## OPTIONS
     *
     * <id>
     * : Trash entry ID.
     *
     * [--folder=<folder>]
     * : Target folder ID. Defaults to the original folder.
     */
    public static function trash_restore(array $args, array $assocArgs): void
    {
        $trashId = isset($args[0]) ? (int) $args[0] : 0;

        if ($trashId <= 0) {
            \WP_CLI::error('Provide a trash entry ID.');

            return;
        }

        $targetFolderId = isset($assocArgs['folder']) ? (int) $assocArgs['folder'] : null;
        $result = self::trash()->restore($trashId, $targetFolderId);

        if (empty($result['success'])) {
            \WP_CLI::error((string) ($result['error'] ?? 'Restore failed.'));

            return;
        }

        \WP_CLI::success(sprintf('Restored file ID %d.', (int) ($result['file_id'] ?? 0)));
    }

    /**
     * Export the vault, or one folder, into a ZIP archive.
     *
     * ## OPTIONS
     *
     * --output=<path>
     * : Destination ZIP path.
     *
     * [--folder=<folder>]
     * : Folder ID to export. Defaults to the whole vault.
     */
    public static function export(array $args, array $assocArgs): void
    {
        $output = isset($assocArgs['output']) ? (string) $assocArgs['output'] : '';

        if ($output === '') {
            \WP_CLI::error('Provide --output=<path>.');

            return;
        }

        $folderId = isset($assocArgs['folder']) ? (int) $assocArgs['folder'] : null;
        [$filesRepo, $folderRepo, $storage, $settings] = self::services();
        $export = new MSTV_Export($storage, $filesRepo, $folderRepo, new MSTV_Auth($settings));
        $result = $export->build_export_archive($folderId, $output);

        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());

            return;
        }

        \WP_CLI::success(sprintf(
            'Exported %d files and %d folders to %s.',
            (int) $result['files'],
            (int) $result['folders'],
            (string) $result['path']
        ));
    }

    /**
     * Import a TeamVault ZIP export.
     *
     * ## OPTIONS
     *
     * <file>
     * : Path to the ZIP archive.
     *
     * [--folder=<folder>]
     * : Target folder ID. Defaults to the storage root.
     */
    public static function import(array $args, array $assocArgs): void
    {
        $file = isset($args[0]) ? (string) $args[0] : '';

        if ($file === '' || !is_file($file)) {
            \WP_CLI::error('Provide a readable ZIP archive path.');

            return;
        }

        [$filesRepo, $folderRepo, $storage, $settings] = self::services();
        $import = new MSTV_Import($settings, $storage, $folderRepo, $filesRepo, new MSTV_Validator($settings));
        $result = $import->import_zip(
            $file,
            isset($assocArgs['folder']) ? (int) $assocArgs['folder'] : null,
            0
        );

        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());

            return;
        }

        \WP_CLI::success(sprintf(
            'Imported %d files (%d skipped, %d failed).',
            (int) $result['restored'],
            (int) $result['skipped'],
            (int) $result['failed']
        ));
    }

    /**
     * Report quota usage for every configured user and group quota.
     */
    public static function quota_report(array $args, array $assocArgs): void
    {
        [$filesRepo, , , $settings] = self::services();
        $quota = new MSTV_Quota($settings, $filesRepo, new MSTV_Repository_Groups(), new MSTV_Repository_Trash());
        $quotas = $quota->get_quotas();

        if ($quotas === []) {
            \WP_CLI::line('No quotas configured.');

            return;
        }

        $rows = [];

        foreach ($quotas as $key => $limit) {
            $parts = explode(':', (string) $key, 2);
            $type = $parts[0] ?? '';
            $id = isset($parts[1]) ? (int) $parts[1] : 0;
            $usage = $type === 'group' ? $quota->group_usage($id) : $quota->user_usage($id);

            $rows[] = [
                'principal' => (string) $key,
                'used' => MSTV_Helpers::format_filesize($usage),
                'limit' => MSTV_Helpers::format_filesize((int) $limit),
                'percent' => (int) $limit > 0 ? round(($usage / (int) $limit) * 100, 1) . '%' : '0%',
            ];
        }

        \WP_CLI\Utils\format_items('table', $rows, ['principal', 'used', 'limit', 'percent']);
    }

    private static function maintenance(): MSTV_Maintenance
    {
        [, , $storage, $settings] = self::services();

        return new MSTV_Maintenance($settings, $storage, new MSTV_Repository_Files(), new MSTV_Repository_Folders());
    }

    private static function trash(): MSTV_Trash
    {
        [$filesRepo, $folderRepo, $storage, $settings] = self::services();

        return new MSTV_Trash($settings, $storage, $filesRepo, $folderRepo, new MSTV_Repository_Trash());
    }

    /**
     * @return array{0:MSTV_Repository_Files,1:MSTV_Repository_Folders,2:MSTV_Storage,3:MSTV_Settings}
     */
    private static function services(): array
    {
        $settings = new MSTV_Settings();
        $storage = new MSTV_Storage($settings);
        $storage->ensure_storage_directory();

        return [
            new MSTV_Repository_Files(),
            new MSTV_Repository_Folders(),
            $storage,
            $settings,
        ];
    }
}
