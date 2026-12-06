<?php

defined('ABSPATH') || exit;

/**
 * Public endpoint for share links.
 *
 * Accepts `?mstv_share=<token>` on the front end. Every failure returns the same
 * 404 page so the endpoint cannot be used to enumerate valid tokens.
 */
final class MSTV_Share_Handler
{
    use MSTV_Binary_Stream;

    private const RATE_LIMIT_REQUESTS = 60;
    private const RATE_LIMIT_WINDOW = 600;
    private const PASSWORD_MAX_ATTEMPTS = 5;
    private const PASSWORD_WINDOW = 900;

    private MSTV_Share_Links $links;
    private MSTV_Storage $storage;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Logger $logger;

    public function __construct(
        MSTV_Share_Links $links,
        MSTV_Storage $storage,
        MSTV_Repository_Files $filesRepo,
        MSTV_Logger $logger
    ) {
        $this->links = $links;
        $this->storage = $storage;
        $this->filesRepo = $filesRepo;
        $this->logger = $logger;
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'handle_request']);
    }

    public function handle_request(): void
    {
        $token = '';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public endpoint addressed by possession of the token.
        if (isset($_GET['mstv_share'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The token is validated against a strict hex pattern below.
            $token = sanitize_text_field(wp_unslash((string) $_GET['mstv_share']));
        }

        if ($token === '' && function_exists('get_query_var')) {
            $token = (string) get_query_var('mstv_share');
        }

        if ($token === '') {
            return;
        }

        $this->serve($token);
    }

    private function serve(string $token): void
    {
        if (!$this->links->is_enabled()) {
            $this->not_found();
        }

        if (!$this->request_is_allowed($token)) {
            $this->too_many_requests();
        }

        $link = $this->links->find_by_token($token);

        if (!$link || $this->links->is_unavailable($link)) {
            $this->not_found();
        }

        $file = $this->filesRepo->find((int) $link->file_id);

        if (!$file) {
            $this->not_found();
        }

        if ($this->links->has_password($link)) {
            if ($this->password_attempts_exceeded($token)) {
                $this->too_many_requests();
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- The password form is public; the token is the capability, and passwords must be verified verbatim.
            $password = isset($_POST['mstv_share_password']) ? (string) wp_unslash($_POST['mstv_share_password']) : '';

            if ($password === '') {
                $this->render_password_form($token, false);
            }

            if (!$this->links->verify_password($link, $password)) {
                $this->register_password_failure($token);
                $this->render_password_form($token, true);
            }
        }

        if (!$this->links->register_download($link)) {
            $this->not_found();
        }

        $filesystem = $this->storage->get_filesystem();
        $relativePath = (string) $file->relative_path;
        $absolutePath = $filesystem->get_verified_path($relativePath);

        if ($absolutePath === false) {
            $this->not_found();
        }

        $this->logger->log('share_access', 'file', (int) $file->id, [
            'share_id' => (int) $link->id,
        ]);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_share_accessed((int) $link->id, (int) $file->id);
        }

        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');

        $mimeType = sanitize_mime_type(str_replace(["\r", "\n"], '', (string) $file->mime_type));
        header('Content-Type: ' . ($mimeType !== '' ? $mimeType : 'application/octet-stream'));

        $filename = MSTV_Helpers::sanitize_archive_entry_segment(
            MSTV_Helpers::build_safe_download_filename((string) $file->display_name, (string) $file->extension)
        );
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $fileSize = (int) $file->file_size;
        header('Content-Length: ' . $fileSize);

        if (!$this->stream_absolute_file($absolutePath)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Server-side diagnostic; not exposed to users.
            error_log('TeamVault: share link stream failed for file ' . (int) $file->id . '.');
        }

        exit;
    }

    private function request_is_allowed(string $token): bool
    {
        $key = 'mstv_share_rl_' . md5($this->client_ip() . '|' . $token);
        $count = (int) get_transient($key);

        if ($count >= self::RATE_LIMIT_REQUESTS) {
            return false;
        }

        set_transient($key, $count + 1, self::RATE_LIMIT_WINDOW);

        return true;
    }

    private function password_attempts_exceeded(string $token): bool
    {
        return (int) get_transient($this->password_key($token)) >= self::PASSWORD_MAX_ATTEMPTS;
    }

    private function register_password_failure(string $token): void
    {
        $key = $this->password_key($token);
        $count = (int) get_transient($key);
        set_transient($key, $count + 1, self::PASSWORD_WINDOW);
    }

    private function password_key(string $token): string
    {
        return 'mstv_share_pw_' . md5($this->client_ip() . '|' . $token);
    }

    private function client_ip(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REMOTE_ADDR is unslashed and sanitized in the same expression; trusted proxy headers are deliberately ignored.
        return sanitize_text_field(wp_unslash((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
    }

    private function render_password_form(string $token, bool $failed): void
    {
        $action = esc_url($this->links->public_url($token));
        $message = $failed
            ? esc_html__('The password is incorrect.', 'mikesoft-teamvault')
            : esc_html__('This file is protected by a password.', 'mikesoft-teamvault');

        $form = '<p>' . $message . '</p>'
            . '<form method="post" action="' . $action . '">'
            . '<p><label for="mstv_share_password">' . esc_html__('Password', 'mikesoft-teamvault') . '</label> '
            . '<input type="password" id="mstv_share_password" name="mstv_share_password" required autofocus></p>'
            . '<p><button type="submit">' . esc_html__('Open file', 'mikesoft-teamvault') . '</button></p>'
            . '</form>';

        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form is assembled from escaped strings above.
        wp_die($form, esc_html__('Protected file', 'mikesoft-teamvault'), ['response' => 200]);
    }

    private function not_found(): void
    {
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        wp_die(
            esc_html__('This link is not available.', 'mikesoft-teamvault'),
            '',
            ['response' => 404]
        );
    }

    private function too_many_requests(): void
    {
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        wp_die(
            esc_html__('Too many requests. Try again later.', 'mikesoft-teamvault'),
            '',
            ['response' => 429]
        );
    }
}
