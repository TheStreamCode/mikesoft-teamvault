<?php

defined('ABSPATH') || exit;

/**
 * Share link lifecycle for individual files.
 *
 * Tokens are generated with 32 random bytes, returned once and stored only as a
 * SHA-256 hash. Passwords are stored with password_hash().
 */
final class MSTV_Share_Links
{
    public const OPTION_ENABLED = 'mstv_share_links_enabled';
    public const EXPIRY_CHOICES = [0, 1, 24, 168, 720];
    public const MAX_DOWNLOADS_CAP = 100000;

    private MSTV_Settings $settings;
    private MSTV_Repository_Share_Links $repo;
    private MSTV_Repository_Files $filesRepo;

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Repository_Share_Links $repo,
        MSTV_Repository_Files $filesRepo
    ) {
        $this->settings = $settings;
        $this->repo = $repo;
        $this->filesRepo = $filesRepo;
    }

    public function is_enabled(): bool
    {
        return (bool) get_option(self::OPTION_ENABLED, true);
    }

    public function revoke_for_file(int $fileId): void
    {
        $this->repo->revoke_for_file($fileId);
    }

    /**
     * @return array{success:true,id:int,token:string,url:string}|\WP_Error
     */
    public function create(
        int $fileId,
        int $createdBy,
        string $password = '',
        int $expiresInHours = 0,
        ?int $maxDownloads = null,
        string $note = ''
    ) {
        if (!$this->is_enabled()) {
            return new \WP_Error(
                'mstv_shares_disabled',
                __('Share links are disabled.', 'mikesoft-teamvault'),
                ['status' => 403]
            );
        }

        if ($fileId <= 0 || !$this->filesRepo->find($fileId)) {
            return new \WP_Error(
                'mstv_share_file_missing',
                __('File not found.', 'mikesoft-teamvault'),
                ['status' => 404]
            );
        }

        $expiresInHours = in_array($expiresInHours, self::EXPIRY_CHOICES, true) ? $expiresInHours : 0;
        $expiresAt = $expiresInHours > 0 ? gmdate('Y-m-d H:i:s', time() + ($expiresInHours * HOUR_IN_SECONDS)) : null;

        $maxDownloads = $maxDownloads !== null ? (int) $maxDownloads : null;
        if ($maxDownloads !== null && $maxDownloads > 0) {
            $maxDownloads = min(self::MAX_DOWNLOADS_CAP, $maxDownloads);
        } else {
            $maxDownloads = null;
        }

        $password = trim($password);
        $passwordHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;

        $token = bin2hex(random_bytes(32));
        $note = substr(sanitize_text_field($note), 0, 190);

        $linkId = $this->repo->create([
            'file_id' => $fileId,
            'token_hash' => hash('sha256', $token),
            'password_hash' => $passwordHash,
            'expires_at' => $expiresAt,
            'max_downloads' => $maxDownloads,
            'created_by' => $createdBy,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'note' => $note,
        ]);

        if ($linkId <= 0) {
            return new \WP_Error(
                'mstv_share_create',
                __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
                ['status' => 500]
            );
        }

        return [
            'success' => true,
            'id' => $linkId,
            'token' => $token,
            'url' => $this->public_url($token),
        ];
    }

    public function find(int $id): ?object
    {
        return $this->repo->find($id);
    }

    public function find_by_token(string $token): ?object
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        return $this->repo->find_by_token_hash(hash('sha256', $token));
    }

    /**
     * @return array<int,object>
     */
    public function list_for_user(int $userId, bool $isAdmin, int $limit = 200): array
    {
        return $isAdmin ? $this->repo->find_all($limit) : $this->repo->find_by_creator($userId, $limit);
    }

    public function revoke(int $linkId, int $userId, bool $isAdmin): bool
    {
        $link = $this->repo->find($linkId);

        if (!$link) {
            return false;
        }

        if (!$isAdmin && (int) $link->created_by !== $userId) {
            return false;
        }

        if (!empty($link->revoked_at)) {
            return true;
        }

        return $this->repo->revoke($linkId, $userId);
    }

    public function has_password(object $link): bool
    {
        return is_string($link->password_hash ?? null) && $link->password_hash !== '';
    }

    public function verify_password(object $link, string $password): bool
    {
        if (!$this->has_password($link)) {
            return true;
        }

        return $password !== '' && password_verify($password, (string) $link->password_hash);
    }

    public function is_unavailable(object $link): bool
    {
        if (!empty($link->revoked_at)) {
            return true;
        }

        $now = gmdate('Y-m-d H:i:s');

        if (!empty($link->expires_at) && (string) $link->expires_at <= $now) {
            return true;
        }

        if ($link->max_downloads !== null && $link->max_downloads !== '') {
            return (int) $link->download_count >= (int) $link->max_downloads;
        }

        return false;
    }

    public function register_download(object $link): bool
    {
        return $this->repo->register_download((int) $link->id, gmdate('Y-m-d H:i:s'));
    }

    public function public_url(string $token): string
    {
        return add_query_arg(['mstv_share' => $token], home_url('/'));
    }
}
