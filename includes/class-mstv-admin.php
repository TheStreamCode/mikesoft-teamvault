<?php

defined('ABSPATH') || exit;

class MSTV_Admin
{
    private const SUPPORT_URL = 'https://buymeacoffee.com/mikesoft';

    private MSTV_Settings $settings;

    public function __construct(MSTV_Settings $settings)
    {
        $this->settings = $settings;
        $this->init_hooks();
    }

    private function init_hooks(): void
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_mstv_save_settings', [$this, 'handle_save_settings']);
        add_action('admin_post_mstv_cleanup_orphans', [$this, 'handle_cleanup_orphans']);
        add_action('admin_post_mstv_reindex_storage', [$this, 'handle_reindex_storage']);
        add_action('admin_post_mstv_trash_restore', [$this, 'handle_trash_restore']);
        add_action('admin_post_mstv_trash_purge', [$this, 'handle_trash_purge']);
        add_action('admin_post_mstv_trash_empty', [$this, 'handle_trash_empty']);
        add_action('admin_post_mstv_download_file', [$this, 'handle_download_file']);
        add_action('admin_post_mstv_preview_file', [$this, 'handle_preview_file']);
        add_action('admin_post_mstv_export_all', [$this, 'handle_export_all']);
        add_action('admin_post_mstv_export_folder', [$this, 'handle_export_folder']);
        add_action('admin_post_mstv_export_selection', [$this, 'handle_export_selection']);
        add_action('admin_post_mstv_export_files', [$this, 'handle_export_files']);
        add_action('admin_post_mstv_import_zip', [$this, 'handle_import_zip']);
        add_action('admin_post_mstv_import_media', [$this, 'handle_import_media']);
        add_action('admin_post_mstv_share_revoke', [$this, 'handle_share_revoke']);
        add_action('admin_post_mstv_export_audit_csv', [$this, 'handle_export_audit_csv']);
        add_action('admin_notices', [$this, 'render_storage_security_notice']);
        add_action('wp_ajax_mstv_dismiss_storage_notice', [$this, 'handle_dismiss_storage_notice']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_menu_icon_style']);
        add_filter('plugin_row_meta', [$this, 'add_plugin_row_meta'], 10, 2);
    }

    /**
     * Add a discreet Sponsor link to the plugin row on the Plugins screen.
     *
     * @param array  $links Existing row meta links.
     * @param string $file  Plugin basename for the current row.
     * @return array
     */
    public function add_plugin_row_meta($links, $file): array
    {
        $links = is_array($links) ? $links : [];

        if (defined('MSTV_PLUGIN_BASENAME') && $file === MSTV_PLUGIN_BASENAME) {
            $links[] = '<a href="https://github.com/sponsors/TheStreamCode" target="_blank" rel="noopener noreferrer">'
                . esc_html__('Sponsor', 'mikesoft-teamvault')
                . ' &hearts;</a>';
        }

        return $links;
    }

    /**
     * Persistent storage-protection notice.
     *
     * The notice is intentionally not dismissible: it reports a blocking state
     * (uploads refused because the directory is not writable or the protection
     * files are missing) or an unverifiable one (Nginx ignores .htaccess), and
     * both need an operator decision before private documents are safe.
     */
    public function render_storage_security_notice(): void
    {
        if (!$this->is_teamvault_admin_page() || !$this->current_user_can_admin()) {
            return;
        }

        $status = (new MSTV_Storage($this->settings))->get_storage_protection_status();

        $blocking = !$status['directory_writable'] || !$status['ok'];
        $nginxWarning = !$blocking
            && $status['inside_uploads']
            && $this->is_nginx_server((string) $status['server_software']);

        if (!$blocking && !$nginxWarning) {
            return;
        }

        $messages = [];

        if (!$status['directory_writable']) {
            $messages[] = __('TeamVault cannot write to the private storage directory, so uploads are refused. Make the directory writable by WordPress, then reload this page.', 'mikesoft-teamvault');
        }

        if (!$status['ok']) {
            $messages[] = sprintf(
                /* translators: %s: comma-separated list of protection files that could not be created. */
                __('TeamVault could not create the protection files (%s) that block direct web access to the private storage directory. Uploads are refused until the directory is writable and the files exist.', 'mikesoft-teamvault'),
                implode(', ', $status['failed'])
            );
        }

        if ($nginxWarning) {
            $messages[] = __('This server runs Nginx, which ignores .htaccess. Confirm that a server rule denies direct requests to the private storage directory, or set a custom storage path outside the public webroot (recommended).', 'mikesoft-teamvault');
        }

        $noticeClass = $blocking ? 'notice notice-error' : 'notice notice-warning';

        echo '<div class="' . esc_attr($noticeClass) . ' mstv-storage-security-notice"><p>';
        echo esc_html(implode(' ', $messages));
        echo '</p></div>';
    }

    /**
     * Legacy dismissal endpoint. The storage protection notice is persistent, so
     * the stored preference no longer hides it; the endpoint stays for
     * compatibility with admin scripts already loaded in the browser.
     */
    public function handle_dismiss_storage_notice(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die('', '', ['response' => 403]);
        }

        check_ajax_referer('mstv_dismiss_storage_notice');
        update_user_meta(get_current_user_id(), 'mstv_notice_storage_dismissed', '1');
        wp_die();
    }

    private function is_nginx_server(string $serverSoftware): bool
    {
        return stripos($serverSoftware, 'nginx') !== false;
    }

    private function is_teamvault_admin_page(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page check used only to decide whether to render a notice.
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';

        return in_array($page, ['mikesoft-teamvault', 'mikesoft-teamvault-settings'], true);
    }

    public function add_menu(): void
    {
        if (!$this->current_user_can_manage()) {
            return;
        }

        $menu_icon = 'data:image/svg+xml;base64,' . base64_encode($this->menu_icon_svg());

        add_menu_page(
            'TeamVault',
            'TeamVault',
            MSTV_Capabilities::CAP_MANAGE,
            'mikesoft-teamvault',
            [$this, 'render_file_manager_page'],
            $menu_icon,
            30
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('File Manager', 'mikesoft-teamvault'),
            __('File Manager', 'mikesoft-teamvault'),
            MSTV_Capabilities::CAP_MANAGE,
            'mikesoft-teamvault',
            [$this, 'render_file_manager_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Shared links', 'mikesoft-teamvault'),
            __('Shared links', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-shares',
            [$this, 'render_shares_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Trash', 'mikesoft-teamvault'),
            __('Trash', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-trash',
            [$this, 'render_trash_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Import', 'mikesoft-teamvault'),
            __('Import', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-import',
            [$this, 'render_import_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Settings', 'mikesoft-teamvault'),
            __('Settings', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-settings',
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Groups', 'mikesoft-teamvault'),
            __('Groups', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-groups',
            [$this, 'render_groups_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Quotas', 'mikesoft-teamvault'),
            __('Quotas', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-quotas',
            [$this, 'render_quotas_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Notifications', 'mikesoft-teamvault'),
            __('Notifications', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-notifications',
            [$this, 'render_notifications_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Reports', 'mikesoft-teamvault'),
            __('Reports', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-reports',
            [$this, 'render_reports_page']
        );

        add_submenu_page(
            'mikesoft-teamvault',
            __('Activity Log', 'mikesoft-teamvault'),
            __('Activity Log', 'mikesoft-teamvault'),
            'manage_options',
            'mikesoft-teamvault-logs',
            [$this, 'render_logs_page']
        );

        // External slug: core renders the raw URL as the menu href, so the entry
        // opens the support page directly. Keep it last and optional.
        add_submenu_page(
            'mikesoft-teamvault',
            __('Buy me a coffee', 'mikesoft-teamvault'),
            __('Buy me a coffee', 'mikesoft-teamvault'),
            MSTV_Capabilities::CAP_MANAGE,
            self::SUPPORT_URL
        );
    }

    /**
     * Monochrome folder glyph for the admin menu, sized to the 20x20 canvas
     * WordPress uses for native menu icons. The path is Lucide's folder icon
     * (ISC), stroked with the default admin icon color so it matches core menus
     * even before CSS recoloring applies.
     */
    private function menu_icon_svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . MSTV_Icons::inner('folder')
            . '</svg>';
    }

    /**
     * Recolor the custom SVG menu icon like a native Dashicon.
     *
     * WordPress renders a data-URI menu icon as a static background image that never
     * changes color on hover/current. Painting the glyph as a CSS mask filled with
     * `currentColor` instead lets it inherit the per-state color WordPress already
     * assigns to `.wp-menu-image::before`, so it adapts to every admin color scheme.
     */
    public function enqueue_menu_icon_style(): void
    {
        $mask = 'data:image/svg+xml;base64,' . base64_encode($this->menu_icon_svg());

        // Fill the whole 36x34 menu-image box and center the 20x20 mask inside it, so the
        // glyph lines up with the label exactly like a native Dashicon. Zero margin/padding
        // avoids stacking on top of WordPress's own .wp-menu-image::before padding.
        $css = '#adminmenu #toplevel_page_mikesoft-teamvault .wp-menu-image{background-image:none !important;}'
            . '#adminmenu #toplevel_page_mikesoft-teamvault .wp-menu-image::before{'
            . 'content:"";display:block;width:36px;height:34px;margin:0;padding:0;'
            . 'background-color:currentColor;'
            . '-webkit-mask:url("' . $mask . '") no-repeat center;'
            . 'mask:url("' . $mask . '") no-repeat center;'
            . '-webkit-mask-size:20px 20px;mask-size:20px 20px;}';

        wp_add_inline_style('admin-menu', $css);
    }

    public function register_settings(): void
    {
        $this->settings->register_settings();
    }

    public function render_file_manager_page(): void
    {
        if (!$this->current_user_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        include MSTV_PLUGIN_DIR . 'admin/views/file-manager-page.php';
    }

    public function render_settings_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        $orphaned_files_count = $this->count_orphaned_files();
        $cleanup_result = get_transient('mstv_cleanup_orphans_' . get_current_user_id());
        $reindex_result = get_transient('mstv_reindex_storage_' . get_current_user_id());

        if ($cleanup_result !== false) {
            delete_transient('mstv_cleanup_orphans_' . get_current_user_id());
        }

        if ($reindex_result !== false) {
            delete_transient('mstv_reindex_storage_' . get_current_user_id());
        }

        include MSTV_PLUGIN_DIR . 'admin/views/settings-page.php';
    }

    public function render_groups_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        include MSTV_PLUGIN_DIR . 'admin/views/groups-page.php';
    }

    public function render_quotas_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        include MSTV_PLUGIN_DIR . 'admin/views/quotas-page.php';
    }

    public function render_reports_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        include MSTV_PLUGIN_DIR . 'admin/views/reports-page.php';
    }

    public function render_notifications_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $settings = $this->settings;
        include MSTV_PLUGIN_DIR . 'admin/views/notifications-page.php';
    }

    public function render_logs_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $mstv_repo = new MSTV_Repository_Logs();
        $mstv_allowed_per_page = [25, 50, 100, 200];
        $mstv_current_page = filter_input(INPUT_GET, 'paged', FILTER_VALIDATE_INT);
        $mstv_selected_per_page = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT);

        $mstv_current_page = $mstv_current_page ? max(1, $mstv_current_page) : 1;
        $mstv_selected_per_page = $mstv_selected_per_page ?: 50;

        if (!in_array($mstv_selected_per_page, $mstv_allowed_per_page, true)) {
            $mstv_selected_per_page = 50;
        }

        $mstv_logs_page = $mstv_repo->find_recent_paginated($mstv_current_page, $mstv_selected_per_page);
        $mstv_logs = $mstv_logs_page['items'];
        $mstv_pagination = $mstv_logs_page['pagination'];

        include MSTV_PLUGIN_DIR . 'admin/views/logs-page.php';
    }

    public function render_shares_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $notice = get_transient('mstv_share_notice_' . get_current_user_id());

        if (is_array($notice)) {
            delete_transient('mstv_share_notice_' . get_current_user_id());
        }

        $links = new MSTV_Share_Links($this->settings, new MSTV_Repository_Share_Links(), new MSTV_Repository_Files());
        $filesRepo = new MSTV_Repository_Files();
        $mstv_shares = [];

        foreach ($links->list_for_user(get_current_user_id(), true, 500) as $link) {
            $file = $filesRepo->find((int) $link->file_id);
            $status = 'active';

            if (!empty($link->revoked_at)) {
                $status = 'revoked';
            } elseif (!empty($link->expires_at) && (string) $link->expires_at <= gmdate('Y-m-d H:i:s')) {
                $status = 'expired';
            } elseif ($link->max_downloads !== null && $link->max_downloads !== '' && (int) $link->download_count >= (int) $link->max_downloads) {
                $status = 'exhausted';
            }

            $mstv_shares[] = [
                'id' => (int) $link->id,
                'file_name' => $file ? (string) $file->display_name : __('Deleted file', 'mikesoft-teamvault'),
                'status' => $status,
                'expires_at' => $link->expires_at,
                'max_downloads' => $link->max_downloads,
                'download_count' => (int) $link->download_count,
                'created_at' => (string) $link->created_at,
                'note' => (string) $link->note,
            ];
        }

        $mstv_share_notice = is_array($notice) ? $notice : null;

        include MSTV_PLUGIN_DIR . 'admin/views/shares-page.php';
    }

    public function handle_share_revoke(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_share_revoke_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_share_revoke_nonce'])) : '';

        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_share_revoke')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $shareId = isset($_POST['share_id']) ? absint(wp_unslash($_POST['share_id'])) : 0;
        $links = new MSTV_Share_Links($this->settings, new MSTV_Repository_Share_Links(), new MSTV_Repository_Files());
        $revoked = $links->revoke($shareId, get_current_user_id(), true);

        set_transient('mstv_share_notice_' . get_current_user_id(), [
            'type' => $revoked ? 'success' : 'error',
            'message' => $revoked
                ? __('Link revoked.', 'mikesoft-teamvault')
                : __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
        ], MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-shares'));
        exit;
    }

    public function render_trash_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $trash = $this->trash();
        $notice = get_transient('mstv_trash_notice_' . get_current_user_id());

        if (is_array($notice)) {
            delete_transient('mstv_trash_notice_' . get_current_user_id());
        }

        $mstv_trash_entries = $trash->list_entries(200, 0);
        $mstv_trash_total = $trash->count();
        $mstv_trash_retention_days = $trash->retention_days();
        $mstv_trash_notice = is_array($notice) ? $notice : null;

        include MSTV_PLUGIN_DIR . 'admin/views/trash-page.php';
    }

    public function handle_save_settings(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_settings_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_settings_nonce')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        $whitelistEnabled = wp_validate_boolean(wp_unslash($_POST['mstv_use_user_whitelist'] ?? false));
        $userIds = [];
        if (isset($_POST['mstv_allowed_users'])) {
            $userIds = array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['mstv_allowed_users']))));
        } elseif (isset($_POST['pdm_allowed_users'])) {
            $userIds = array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['pdm_allowed_users']))));
        }

        $interfaceLanguage = MSTV_I18n::sanitize_language(
            isset($_POST['mstv_interface_language'])
                ? sanitize_text_field(wp_unslash($_POST['mstv_interface_language']))
                : 'auto'
        );

        $rawAllowedExtensions = isset($_POST['mstv_allowed_extensions'])
            ? sanitize_text_field(wp_unslash($_POST['mstv_allowed_extensions']))
            : '';

        $allowedExtensions = is_string($rawAllowedExtensions)
            ? $this->settings->sanitize_extensions($rawAllowedExtensions)
            : '';

        $maxFileSize = isset($_POST['mstv_max_file_size'])
            ? absint(wp_unslash($_POST['mstv_max_file_size']))
            : 52428800;

        $clampedMaxFileSize = $this->settings->clamp_max_file_size($maxFileSize);
        $maxFileSizeAdjusted = $clampedMaxFileSize !== $maxFileSize;
        $maxFileSize = $clampedMaxFileSize;

        if ($whitelistEnabled) {
            $whitelistCheck = $this->settings->validate_whitelist_selection($userIds, get_current_user_id());

            if ($whitelistCheck instanceof \WP_Error) {
                set_transient('mstv_settings_error_' . get_current_user_id(), $whitelistCheck->get_error_message(), MINUTE_IN_SECONDS);
                wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-settings'));
                exit;
            }
        }

        $this->settings->sync_capabilities_on_whitelist_change($userIds, $whitelistEnabled);

        update_option('mstv_interface_language', $interfaceLanguage);
        update_option('mstv_allowed_extensions', $allowedExtensions);
        update_option('mstv_max_file_size', $maxFileSize);
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option('mstv_pdf_preview_enabled', wp_validate_boolean(wp_unslash($_POST['mstv_pdf_preview_enabled'] ?? false)));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option('mstv_log_enabled', wp_validate_boolean(wp_unslash($_POST['mstv_log_enabled'] ?? false)));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option('mstv_trash_enabled', wp_validate_boolean(wp_unslash($_POST['mstv_trash_enabled'] ?? false)));

        $trashRetention = isset($_POST['mstv_trash_retention_days'])
            ? absint(wp_unslash($_POST['mstv_trash_retention_days']))
            : 30;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option(
            MSTV_Trash::OPTION_RETENTION_DAYS,
            in_array($trashRetention, MSTV_Trash::RETENTION_CHOICES, true) ? $trashRetention : 30
        );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option(MSTV_File_Versions::OPTION_ENABLED, wp_validate_boolean(wp_unslash($_POST['mstv_versioning_enabled'] ?? false)));

        $versionRetention = isset($_POST['mstv_versioning_retention'])
            ? absint(wp_unslash($_POST['mstv_versioning_retention']))
            : 5;
        update_option(
            MSTV_File_Versions::OPTION_RETENTION,
            in_array($versionRetention, MSTV_File_Versions::RETENTION_CHOICES, true) ? $versionRetention : 5
        );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_boolean sanitizes the value per WP plugin review requirement.
        update_option('mstv_remove_data_on_uninstall', wp_validate_boolean(wp_unslash($_POST['mstv_remove_data_on_uninstall'] ?? false)));

        $savedMessage = __('Settings saved successfully.', 'mikesoft-teamvault');

        if ($maxFileSizeAdjusted) {
            $savedMessage = sprintf(
                /* translators: %s: maximum file size allowed by the server. */
                __('Settings saved successfully. Maximum file size was limited to %s, the maximum allowed by the server.', 'mikesoft-teamvault'),
                MSTV_Helpers::format_filesize($maxFileSize)
            );
        }

        set_transient('mstv_settings_saved_' . get_current_user_id(), $savedMessage, MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-settings'));
        exit;
    }

    public function handle_cleanup_orphans(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_cleanup_orphans_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_cleanup_orphans_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_cleanup_orphans')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $deletedCount = $this->maintenance()->cleanup_orphans();

        set_transient('mstv_cleanup_orphans_' . get_current_user_id(), [
            'deleted_count' => $deletedCount,
        ], MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-settings'));
        exit;
    }

    public function handle_reindex_storage(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_reindex_storage_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_reindex_storage_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_reindex_storage')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $result = $this->maintenance()->reindex_storage(get_current_user_id());

        set_transient('mstv_reindex_storage_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-settings'));
        exit;
    }

    public function handle_trash_restore(): void
    {
        $this->guard_trash_action();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by guard_trash_action().
        $trashId = isset($_POST['trash_id']) ? absint(wp_unslash($_POST['trash_id'])) : 0;
        $trash = $this->trash();
        $entry = $trash->find($trashId);
        $result = $trash->restore($trashId);

        if ($result['success'] && $entry) {
            $this->logger()->log('restore', 'file', (int) ($result['file_id'] ?? 0), [
                'name' => (string) $entry->display_name,
            ]);
        }

        $this->trash_notice(
            $result['success'] ? 'success' : 'error',
            $result['success']
                ? __('The item was restored.', 'mikesoft-teamvault')
                : (string) ($result['error'] ?? __('Unable to restore the item.', 'mikesoft-teamvault'))
        );

        $this->trash_redirect();
    }

    public function handle_trash_purge(): void
    {
        $this->guard_trash_action();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified by guard_trash_action().
        $trashId = isset($_POST['trash_id']) ? absint(wp_unslash($_POST['trash_id'])) : 0;
        $trash = $this->trash();
        $entry = $trash->find($trashId);
        $result = $trash->purge($trashId);

        if ($result['success'] && $entry) {
            $this->logger()->log('purge', 'file', (int) $entry->original_file_id, [
                'name' => (string) $entry->display_name,
            ]);
        }

        $this->trash_notice(
            $result['success'] ? 'success' : 'error',
            $result['success']
                ? __('The item was permanently deleted.', 'mikesoft-teamvault')
                : (string) ($result['error'] ?? __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'))
        );

        $this->trash_redirect();
    }

    public function handle_trash_empty(): void
    {
        $this->guard_trash_action();

        $purged = $this->trash()->empty_all();
        $this->logger()->log('purge', 'file', null, ['count' => $purged]);

        $this->trash_notice('success', __('The trash was emptied.', 'mikesoft-teamvault'));
        $this->trash_redirect();
    }

    private function guard_trash_action(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_trash_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_trash_nonce'])) : '';

        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_trash_action')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }
    }

    private function trash_notice(string $type, string $message): void
    {
        set_transient('mstv_trash_notice_' . get_current_user_id(), [
            'type' => $type,
            'message' => $message,
        ], MINUTE_IN_SECONDS);
    }

    private function trash_redirect(): void
    {
        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-trash'));
        exit;
    }

    public function handle_download_file(): void
    {
        $this->guard_stream_request();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified in guard_stream_request().
        $fileId = isset($_REQUEST['file_id']) ? absint(wp_unslash($_REQUEST['file_id'])) : 0;
        if ($fileId <= 0) {
            wp_die(esc_html__('File not found.', 'mikesoft-teamvault'), esc_html__('Error', 'mikesoft-teamvault'), ['response' => 404]);
        }

        $services = $this->build_files_services();
        $services['download']->serve($fileId);
    }

    public function handle_preview_file(): void
    {
        $this->guard_stream_request();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified in guard_stream_request().
        $fileId = isset($_REQUEST['file_id']) ? absint(wp_unslash($_REQUEST['file_id'])) : 0;
        if ($fileId <= 0) {
            wp_die(esc_html__('File not found.', 'mikesoft-teamvault'), esc_html__('Error', 'mikesoft-teamvault'), ['response' => 404]);
        }

        $services = $this->build_files_services();
        $services['preview']->serve($fileId);
    }

    public function handle_export_all(): void
    {
        $this->guard_stream_request();

        $services = $this->build_files_services();
        $export = new MSTV_Export($services['storage'], $services['files_repo'], $services['folder_repo'], $services['auth'], $services['permissions']);
        $export->export_all();
    }

    public function handle_export_folder(): void
    {
        $this->guard_stream_request();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified in guard_stream_request().
        $folderId = isset($_REQUEST['folder_id']) ? absint(wp_unslash($_REQUEST['folder_id'])) : 0;
        $services = $this->build_files_services();
        $export = new MSTV_Export($services['storage'], $services['files_repo'], $services['folder_repo'], $services['auth'], $services['permissions']);
        $export->export_folder($folderId > 0 ? $folderId : null);
    }

    public function handle_export_selection(): void
    {
        if (!$this->current_user_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_export_selection_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_export_selection_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_export_selection')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $folderIds = [];

        if (isset($_POST['folder_ids']) && is_array($_POST['folder_ids'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is sanitized with sanitize_text_field and then cast to int with absint.
            $folderIds = array_map('absint', array_map('sanitize_text_field', wp_unslash($_POST['folder_ids'])));
        }

        $services = $this->build_files_services();
        $export = new MSTV_Export($services['storage'], $services['files_repo'], $services['folder_repo'], $services['auth'], $services['permissions']);
        $export->export_selection($folderIds);
    }

    public function render_import_page(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $notice = get_transient('mstv_import_notice_' . get_current_user_id());

        if (is_array($notice)) {
            delete_transient('mstv_import_notice_' . get_current_user_id());
        }

        $mstv_import_notice = is_array($notice) ? $notice : null;
        $mstv_import_folders = (new MSTV_Repository_Folders())->find_all_with_hierarchy();

        $services = $this->build_files_services();
        $mediaImport = new MSTV_Media_Import(
            $this->settings,
            $services['storage'],
            $services['folder_repo'],
            $services['files_repo'],
            new MSTV_Validator($this->settings),
            new MSTV_Quota($this->settings, $services['files_repo'], new MSTV_Repository_Groups(), new MSTV_Repository_Trash(), new MSTV_Repository_File_Versions())
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination and search on an admin page.
        $mstv_media_page = isset($_GET['mstv_media_page']) ? max(1, absint(wp_unslash($_GET['mstv_media_page']))) : 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search on an admin page.
        $mstv_media_search = isset($_GET['mstv_media_search']) ? sanitize_text_field(wp_unslash($_GET['mstv_media_search'])) : '';
        $mstv_media_result = $mediaImport->list_attachments($mstv_media_page, 25, $mstv_media_search);
        $mstv_media_items = $mstv_media_result['items'];
        $mstv_media_total = $mstv_media_result['total'];
        $mstv_media_per_page = $mstv_media_result['per_page'];
        $mstv_media_pages = max(1, (int) ceil($mstv_media_total / max(1, $mstv_media_per_page)));

        include MSTV_PLUGIN_DIR . 'admin/views/import-page.php';
    }

    public function handle_import_media(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_import_media_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_import_media_nonce'])) : '';

        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_import_media')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $attachmentIds = [];

        if (isset($_POST['attachment_ids']) && is_array($_POST['attachment_ids'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is sanitized with sanitize_text_field and then cast to int with absint.
            $attachmentIds = array_map('absint', array_map('sanitize_text_field', wp_unslash($_POST['attachment_ids'])));
        }

        $targetFolder = isset($_POST['target_folder_id']) ? absint(wp_unslash($_POST['target_folder_id'])) : 0;
        $services = $this->build_files_services();
        $import = new MSTV_Media_Import(
            $this->settings,
            $services['storage'],
            $services['folder_repo'],
            $services['files_repo'],
            new MSTV_Validator($this->settings),
            new MSTV_Quota($this->settings, $services['files_repo'], new MSTV_Repository_Groups(), new MSTV_Repository_Trash(), new MSTV_Repository_File_Versions())
        );

        $result = $import->import_attachments(
            $attachmentIds,
            $targetFolder > 0 ? $targetFolder : null,
            get_current_user_id()
        );

        if (is_wp_error($result)) {
            $this->import_notice('error', $result->get_error_message());
            $this->import_redirect();
        }

        $this->import_notice('success', sprintf(
            /* translators: 1: restored files, 2: skipped entries. */
            __('Import completed: %1$d files restored, %2$d skipped.', 'mikesoft-teamvault'),
            (int) $result['restored'],
            (int) $result['skipped']
        ));

        $this->import_redirect();
    }

    public function handle_import_zip(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_import_zip_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_import_zip_nonce'])) : '';

        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_import_zip')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        if (empty($_FILES['mstv_import_zip']) || !is_array($_FILES['mstv_import_zip'])) {
            $this->import_notice('error', __('No ZIP file was uploaded.', 'mikesoft-teamvault'));
            $this->import_redirect();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File arrays are passed to wp_handle_upload, which validates the upload.
        $file = $_FILES['mstv_import_zip'];

        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->import_notice('error', __('No ZIP file was uploaded.', 'mikesoft-teamvault'));
            $this->import_redirect();
        }

        $checkedType = wp_check_filetype((string) ($file['name'] ?? ''));

        if (strtolower((string) ($checkedType['ext'] ?? '')) !== 'zip') {
            $this->import_notice('error', __('The uploaded file must be a ZIP archive.', 'mikesoft-teamvault'));
            $this->import_redirect();
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $uploaded = wp_handle_upload($file, [
            'test_form' => false,
            'mimes' => ['zip' => 'application/zip'],
        ]);

        if (!is_array($uploaded) || isset($uploaded['error'])) {
            $this->import_notice('error', __('The uploaded file must be a ZIP archive.', 'mikesoft-teamvault'));
            $this->import_redirect();
        }

        $targetFolder = isset($_POST['target_folder_id']) ? absint(wp_unslash($_POST['target_folder_id'])) : 0;
        $services = $this->build_files_services();
        $import = new MSTV_Import(
            $this->settings,
            $services['storage'],
            $services['folder_repo'],
            $services['files_repo'],
            new MSTV_Validator($this->settings)
        );

        $result = $import->import_zip(
            (string) $uploaded['file'],
            $targetFolder > 0 ? $targetFolder : null,
            get_current_user_id()
        );

        wp_delete_file((string) $uploaded['file']);

        if (is_wp_error($result)) {
            $this->import_notice('error', $result->get_error_message());
            $this->import_redirect();
        }

        $this->import_notice('success', sprintf(
            /* translators: 1: restored files, 2: skipped entries. */
            __('Import completed: %1$d files restored, %2$d skipped.', 'mikesoft-teamvault'),
            (int) $result['restored'],
            (int) $result['skipped']
        ));

        $this->import_redirect();
    }

    private function import_notice(string $type, string $message): void
    {
        set_transient('mstv_import_notice_' . get_current_user_id(), [
            'type' => $type,
            'message' => $message,
        ], MINUTE_IN_SECONDS);
    }

    private function import_redirect(): void
    {
        wp_safe_redirect(admin_url('admin.php?page=mikesoft-teamvault-import'));
        exit;
    }

    public function handle_export_files(): void
    {
        if (!$this->current_user_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'));
        }

        $nonce = isset($_POST['mstv_export_files_nonce']) ? sanitize_text_field(wp_unslash($_POST['mstv_export_files_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_export_files')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        $fileIds = [];

        if (isset($_POST['file_ids']) && is_array($_POST['file_ids'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each element is sanitized with sanitize_text_field and then cast to int with absint.
            $fileIds = array_map('absint', array_map('sanitize_text_field', wp_unslash($_POST['file_ids'])));
        }

        $services = $this->build_files_services();
        $export = new MSTV_Export($services['storage'], $services['files_repo'], $services['folder_repo'], $services['auth'], $services['permissions']);
        $export->export_file_ids($fileIds);
    }

    public function handle_export_audit_csv(): void
    {
        if (!$this->current_user_can_admin()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'), esc_html__('Error', 'mikesoft-teamvault'), ['response' => 403]);
        }

        $nonce = isset($_GET['mstv_audit_csv_nonce']) ? sanitize_text_field(wp_unslash($_GET['mstv_audit_csv_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'mstv_audit_csv')) {
            wp_die(esc_html__('Invalid security token.', 'mikesoft-teamvault'));
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified above; reading read-only filter values.
        $filters = [];
        foreach (['date_from', 'date_to', 'log_action', 'file_type'] as $key) {
            if (isset($_GET[$key]) && $_GET[$key] !== '') {
                $filterKey = $key === 'log_action' ? 'action' : $key;
                $filters[$filterKey] = sanitize_text_field(wp_unslash($_GET[$key]));
            }
        }
        if (isset($_GET['user_id']) && $_GET['user_id'] !== '') {
            $filters['user_id'] = absint(wp_unslash($_GET['user_id']));
        }
        if (isset($_GET['folder_id']) && $_GET['folder_id'] !== '') {
            $filters['folder_id'] = absint(wp_unslash($_GET['folder_id']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $repo = new MSTV_Repository_Logs();

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="teamvault-audit-' . gmdate('Ymd-His') . '.csv"');
        header('X-Content-Type-Options: nosniff');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming CSV directly to the client output buffer.
        $out = fopen('php://output', 'w');
        fputcsv($out, ['date', 'user_login', 'user_id', 'action', 'target_type', 'target_id', 'name', 'ip_address']);

        $page = 1;
        do {
            $result = $repo->find_filtered($filters, $page, 200);
            foreach ($result['items'] as $log) {
                fputcsv($out, $this->build_audit_csv_row($log));
            }
            $page++;
        } while ($page <= ($result['pagination']['total_pages'] ?? 0));

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the output stream.
        fclose($out);
        exit;
    }

    private function build_audit_csv_row(object $log): array
    {
        $context = json_decode($log->context ?? '{}', true);
        $name = '';
        if (is_array($context)) {
            $name = $context['filename'] ?? $context['name'] ?? $context['display_name'] ?? '';
        }

        $row = [
            $log->created_at,
            $log->user_login ?? '',
            (int) $log->user_id,
            $log->action,
            $log->target_type,
            $log->target_id !== null ? (int) $log->target_id : '',
            $name,
            $log->ip_address ?? '',
        ];

        return array_map([$this, 'sanitize_csv_cell'], $row);
    }

    private function sanitize_csv_cell(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    private function guard_stream_request(): void
    {
        if (!$this->current_user_can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'mikesoft-teamvault'), esc_html__('Error', 'mikesoft-teamvault'), ['response' => 403]);
        }

        check_admin_referer('mstv_stream_action', 'mstv_stream_nonce');
    }

    private function build_files_services(): array
    {
        $auth = new MSTV_Auth($this->settings);
        $storage = new MSTV_Storage($this->settings);
        $storage->ensure_storage_directory();
        $filesRepo = new MSTV_Repository_Files();
        $folderRepo = new MSTV_Repository_Folders();
        $logRepo = new MSTV_Repository_Logs();
        $logger = new MSTV_Logger($logRepo, $this->settings);
        $permissions = new MSTV_Permissions(
            $folderRepo,
            new MSTV_Repository_Groups(),
            new MSTV_Repository_Permissions(),
            $this->settings
        );

        return [
            'auth' => $auth,
            'storage' => $storage,
            'files_repo' => $filesRepo,
            'folder_repo' => $folderRepo,
            'permissions' => $permissions,
            'download' => new MSTV_Download($storage, $filesRepo, $auth, $logger, $permissions),
            'preview' => new MSTV_Preview($storage, $filesRepo, $auth, $this->settings, $permissions, $logger),
        ];
    }

    private function count_orphaned_files(): int
    {
        return $this->maintenance()->count_orphaned_files();
    }

    private function maintenance(): MSTV_Maintenance
    {
        $services = $this->build_files_services();

        return new MSTV_Maintenance(
            $this->settings,
            $services['storage'],
            $services['files_repo'],
            $services['folder_repo']
        );
    }

    private function trash(): MSTV_Trash
    {
        $services = $this->build_files_services();

        return new MSTV_Trash(
            $this->settings,
            $services['storage'],
            $services['files_repo'],
            $services['folder_repo'],
            new MSTV_Repository_Trash()
        );
    }

    private function logger(): MSTV_Logger
    {
        return new MSTV_Logger(new MSTV_Repository_Logs(), $this->settings);
    }

    private function current_user_can_manage(): bool
    {
        $auth = new MSTV_Auth($this->settings);

        return $auth->can_access();
    }

    private function current_user_can_admin(): bool
    {
        $auth = new MSTV_Auth($this->settings);

        return $auth->can_admin();
    }
}
