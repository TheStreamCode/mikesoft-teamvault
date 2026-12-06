<?php

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table requires direct queries.

/**
 * Storage for public share links.
 *
 * Only a SHA-256 hash of the token is stored, so a database leak cannot be used
 * to redeem existing links.
 */
class MSTV_Repository_Share_Links
{
    private string $table;

    public function __construct()
    {
        global $wpdb;
        $this->table = $wpdb->get_blog_prefix(get_current_blog_id()) . 'mstv_share_links';
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        global $wpdb;

        $inserted = $wpdb->insert($this->table, [
            'file_id' => (int) ($data['file_id'] ?? 0),
            'token_hash' => (string) ($data['token_hash'] ?? ''),
            'password_hash' => $data['password_hash'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'max_downloads' => $data['max_downloads'] ?? null,
            'download_count' => 0,
            'created_by' => (int) ($data['created_by'] ?? 0),
            'created_at' => (string) ($data['created_at'] ?? gmdate('Y-m-d H:i:s')),
            'note' => (string) ($data['note'] ?? ''),
        ], ['%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']);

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

    public function find_by_token_hash(string $tokenHash): ?object
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE token_hash = %s LIMIT 1", $tokenHash)
        );

        return is_object($row) ? $row : null;
    }

    /**
     * @return array<int,object>
     */
    public function find_all(int $limit = 200): array
    {
        global $wpdb;

        $limit = max(1, min(500, $limit));

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} ORDER BY created_at DESC, id DESC LIMIT %d",
                $limit
            )
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int,object>
     */
    public function find_by_creator(int $userId, int $limit = 200): array
    {
        global $wpdb;

        $limit = max(1, min(500, $limit));

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE created_by = %d ORDER BY created_at DESC, id DESC LIMIT %d",
                $userId,
                $limit
            )
        );

        return is_array($rows) ? $rows : [];
    }

    public function revoke(int $id, int $userId): bool
    {
        global $wpdb;

        $result = $wpdb->update(
            $this->table,
            [
                'revoked_at' => gmdate('Y-m-d H:i:s'),
                'revoked_by' => $userId,
            ],
            ['id' => $id],
            ['%s', '%d'],
            ['%d']
        );

        return $result !== false;
    }

    public function revoke_for_file(int $fileId): void
    {
        global $wpdb;

        $wpdb->update(
            $this->table,
            [
                'revoked_at' => gmdate('Y-m-d H:i:s'),
                'revoked_by' => 0,
            ],
            ['file_id' => $fileId, 'revoked_at' => null],
            ['%s', '%d', '%d'],
            ['%d', '%s']
        );
    }

    /**
     * Atomically increment the download counter and enforce the link limits.
     */
    public function register_download(int $id, string $now): bool
    {
        global $wpdb;

        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table}
                 SET download_count = download_count + 1, last_access_at = %s
                 WHERE id = %d
                   AND revoked_at IS NULL
                   AND (expires_at IS NULL OR expires_at > %s)
                   AND (max_downloads IS NULL OR download_count < max_downloads)",
                $now,
                $id,
                $now
            )
        );

        return (int) $affected === 1;
    }
}
