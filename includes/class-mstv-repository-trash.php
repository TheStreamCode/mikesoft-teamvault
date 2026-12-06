<?php

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table requires direct queries.

/**
 * Storage for trashed file records.
 *
 * Deleted files keep a row here together with the staged binary path, so they can
 * be restored without touching the main files table.
 */
class MSTV_Repository_Trash
{
    private string $table;

    public function __construct()
    {
        global $wpdb;
        $this->table = $wpdb->get_blog_prefix(get_current_blog_id()) . 'mstv_trash';
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        global $wpdb;

        $inserted = $wpdb->insert($this->table, [
            'original_file_id' => (int) ($data['original_file_id'] ?? 0),
            'folder_id' => $data['folder_id'] ?? null,
            'folder_path' => (string) ($data['folder_path'] ?? ''),
            'original_name' => (string) ($data['original_name'] ?? ''),
            'stored_name' => (string) ($data['stored_name'] ?? ''),
            'display_name' => (string) ($data['display_name'] ?? ''),
            'original_relative_path' => (string) ($data['original_relative_path'] ?? ''),
            'trash_relative_path' => (string) ($data['trash_relative_path'] ?? ''),
            'extension' => (string) ($data['extension'] ?? ''),
            'mime_type' => (string) ($data['mime_type'] ?? ''),
            'file_size' => (int) ($data['file_size'] ?? 0),
            'checksum' => (string) ($data['checksum'] ?? ''),
            'created_by' => (int) ($data['created_by'] ?? 0),
            'deleted_by' => (int) ($data['deleted_by'] ?? 0),
            'deleted_at' => (string) ($data['deleted_at'] ?? gmdate('Y-m-d H:i:s')),
            'expires_at' => $data['expires_at'] ?? null,
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s']);

        return $inserted === false ? 0 : (int) $wpdb->insert_id;
    }

    public function find(int $id): ?object
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id)
        );

        return is_object($row) ? $row : null;
    }

    /**
     * @return array<int,object>
     */
    public function find_all(int $limit = 100, int $offset = 0): array
    {
        global $wpdb;

        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} ORDER BY deleted_at DESC, id DESC LIMIT %d OFFSET %d",
                $limit,
                $offset
            )
        );

        return is_array($rows) ? $rows : [];
    }

    public function count(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table}");
    }

    public function delete(int $id): bool
    {
        global $wpdb;

        $result = $wpdb->delete($this->table, ['id' => $id], ['%d']);

        return $result !== false;
    }

    /**
     * @return array<int,object>
     */
    public function find_expired(string $now): array
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE expires_at IS NOT NULL AND expires_at < %s ORDER BY id ASC",
                $now
            )
        );

        return is_array($rows) ? $rows : [];
    }

    public function sum_size(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COALESCE(SUM(file_size), 0) FROM {$this->table}");
    }

    /**
     * @param int[] $userIds
     */
    public function sum_size_for_users(array $userIds): int
    {
        global $wpdb;

        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        if (empty($userIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '%d'));

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %d placeholders for the IN() list are generated dynamically to match the bound ids.
                "SELECT COALESCE(SUM(file_size), 0) FROM {$this->table} WHERE created_by IN ({$placeholders})",
                ...$userIds
            )
        );
    }
}
