<?php

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table requires direct queries.

/**
 * Storage for immutable file versions.
 */
class MSTV_Repository_File_Versions
{
    private string $table;

    public function __construct()
    {
        global $wpdb;
        $this->table = $wpdb->get_blog_prefix(get_current_blog_id()) . 'mstv_file_versions';
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        global $wpdb;

        $inserted = $wpdb->insert($this->table, [
            'file_id' => (int) ($data['file_id'] ?? 0),
            'version_no' => (int) ($data['version_no'] ?? 1),
            'relative_path' => (string) ($data['relative_path'] ?? ''),
            'original_name' => (string) ($data['original_name'] ?? ''),
            'file_size' => (int) ($data['file_size'] ?? 0),
            'checksum' => (string) ($data['checksum'] ?? ''),
            'mime_type' => (string) ($data['mime_type'] ?? ''),
            'created_by' => (int) ($data['created_by'] ?? 0),
            'created_at' => (string) ($data['created_at'] ?? gmdate('Y-m-d H:i:s')),
        ], ['%d', '%d', '%s', '%s', '%d', '%s', '%s', '%d', '%s']);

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
    public function find_by_file(int $fileId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE file_id = %d ORDER BY version_no DESC, id DESC",
                $fileId
            )
        );

        return is_array($rows) ? $rows : [];
    }

    public function next_version_no(int $fileId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(MAX(version_no), 0) + 1 FROM {$this->table} WHERE file_id = %d",
                $fileId
            )
        );
    }

    public function delete(int $id): bool
    {
        global $wpdb;

        return $wpdb->delete($this->table, ['id' => $id], ['%d']) !== false;
    }

    public function delete_by_file(int $fileId): bool
    {
        global $wpdb;

        return $wpdb->delete($this->table, ['file_id' => $fileId], ['%d']) !== false;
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
