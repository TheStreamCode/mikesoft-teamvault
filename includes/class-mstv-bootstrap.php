<?php

defined('ABSPATH') || exit;

final class MSTV_Bootstrap
{
    private static $instance = null;

    private $services = [];

    public static function instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
    }

    /**
     * Bootstrap the plugin: load all class files and register WP hooks.
     * Called directly from the plugin entry point after the singleton is created.
     */
    public function init(): void
    {
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function load_dependencies(): void
    {
        $includes = [
            'class-mstv-helpers',
            'class-mstv-icons',
            'class-mstv-i18n',
            'class-mstv-activator',
            'class-mstv-deactivator',
            'class-mstv-capabilities',
            'class-mstv-settings',
            'class-mstv-filesystem',
            'class-mstv-hosting-quota',
            'class-mstv-validator',
            'class-mstv-storage',
            'class-mstv-maintenance',
            'class-mstv-archive-guard',
            'class-mstv-import',
            'class-mstv-media-import',
            'class-mstv-auth',
            'class-mstv-repository-folders',
            'class-mstv-repository-files',
            'class-mstv-repository-logs',
            'class-mstv-repository-groups',
            'class-mstv-repository-permissions',
            'class-mstv-repository-trash',
            'class-mstv-repository-share-links',
            'class-mstv-repository-file-versions',
            'class-mstv-permissions',
            'class-mstv-quota',
            'class-mstv-trash',
            'class-mstv-share-links',
            'class-mstv-file-versions',
            'class-mstv-permissions',
            'class-mstv-reindex-lock',
            'class-mstv-notifications',
            'trait-mstv-binary-stream',
            'class-mstv-download',
            'class-mstv-share-handler',
            'class-mstv-preview',
            'class-mstv-export',
            'class-mstv-hooks',
            'class-mstv-rest-controller',
            'class-mstv-rest-governance',
            'class-mstv-admin',
            'class-mstv-assets',
            'class-mstv-logger',
            'class-mstv-cli',
        ];

        foreach ($includes as $files) {
            require_once MSTV_PLUGIN_DIR . 'includes/' . $files . '.php';
        }
    }

    private function init_hooks(): void
    {
        register_activation_hook(MSTV_PLUGIN_FILE, [$this, 'activate']);
        register_deactivation_hook(MSTV_PLUGIN_FILE, [$this, 'deactivate']);

        add_action('init', [$this, 'maybe_upgrade'], 1);
        add_action('init', [$this, 'init_services'], 5);
        add_action('mstv_trash_purge', [$this, 'run_trash_purge']);
        add_action('rest_api_init', [$this, 'init_rest_api']);

        if (defined('WP_CLI') && WP_CLI) {
            MSTV_CLI::register();
        }
        add_action('wp_initialize_site', [$this, 'initialize_site'], 10, 1);
        add_action('deleted_user', [$this, 'on_deleted_user'], 10, 1);
    }

    /**
     * Remove governance data tied to a WordPress user that has been deleted:
     * group memberships, per-user permission rules and per-user quota.
     */
    public function on_deleted_user($userId): void
    {
        $userId = (int) $userId;

        if ($userId <= 0) {
            return;
        }

        (new MSTV_Repository_Groups())->delete_memberships_for_user($userId);
        (new MSTV_Repository_Permissions())->delete_for_principal('user', $userId);

        $quotas = get_option('mstv_quotas', []);
        $key = 'user:' . $userId;

        if (is_array($quotas) && isset($quotas[$key])) {
            unset($quotas[$key]);
            update_option('mstv_quotas', $quotas);
        }
    }

    public function activate(bool $networkWide = false): void
    {
        MSTV_Activator::activate($networkWide);
    }

    public function deactivate(): void
    {
        MSTV_Deactivator::deactivate();
    }

    /**
     * Instantiate core services and wire their WP hooks.
     *
     * Runs on `init` at priority 5 (after maybe_upgrade at priority 1). Admin-only services
     * (MSTV_Admin, MSTV_Assets) are only instantiated when is_admin() is true to avoid loading
     * unnecessary code on front-end requests.
     */
    public function init_services(): void
    {
        if (!isset($this->services['settings'])) {
            $this->services['settings'] = new MSTV_Settings();
        }

        if (!isset($this->services['i18n'])) {
            $this->services['i18n'] = new MSTV_I18n();
            $this->services['i18n']->init();
        }

        if (!isset($this->services['logger'])) {
            $this->services['logger'] = new MSTV_Logger(null, $this->services['settings']);
        }

        if (!isset($this->services['share_handler'])) {
            $shareLinks = new MSTV_Share_Links(
                $this->services['settings'],
                new MSTV_Repository_Share_Links(),
                new MSTV_Repository_Files()
            );
            $this->services['share_handler'] = new MSTV_Share_Handler(
                $shareLinks,
                new MSTV_Storage($this->services['settings']),
                new MSTV_Repository_Files(),
                $this->services['logger']
            );
            $this->services['share_handler']->register();
        }

        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event')
            && !wp_next_scheduled('mstv_trash_purge')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'mstv_trash_purge');
        }

        // Record completed exports in the activity log (export is bulk download).
        add_action(MSTV_Hooks::EXPORT_COMPLETED, [$this, 'log_export_completed'], 10, 3);

        if (!isset($this->services['permissions'])) {
            $this->services['permissions'] = new MSTV_Permissions(
                new MSTV_Repository_Folders(),
                new MSTV_Repository_Groups(),
                new MSTV_Repository_Permissions(),
                $this->services['settings']
            );
        }

        if (!isset($this->services['notifications'])) {
            $this->services['notifications'] = new MSTV_Notifications(
                new MSTV_Repository_Groups(),
                $this->services['permissions']
            );
            $this->services['notifications']->register();
        }

        if (is_admin()) {
            $this->services['admin'] = new MSTV_Admin($this->services['settings']);
            $this->services['assets'] = new MSTV_Assets($this->services['settings']);
        }
    }

    public function maybe_upgrade(): void
    {
        MSTV_Activator::maybe_upgrade();
        MSTV_Activator::maybe_install_trash_table();
        MSTV_Activator::maybe_install_share_links_table();
        MSTV_Activator::maybe_install_file_versions_table();
    }

    public function log_export_completed($folderId, $zipPath, $filesCount): void
    {        $settings = $this->services['settings'] ?? new MSTV_Settings();
        $logger = new MSTV_Logger(new MSTV_Repository_Logs(), $settings);
        $logger->log('export', 'folder', $folderId ? (int) $folderId : null, [
            'files' => (int) $filesCount,
        ]);
    }

    public function initialize_site(\WP_Site $newSite): void
    {
        if (empty($newSite->blog_id) || !$this->is_network_active()) {
            return;
        }

        MSTV_Activator::initialize_site((int) $newSite->blog_id);
    }

    public function run_trash_purge(): void
    {
        $maintenance = $this->service('maintenance');

        if (!$maintenance instanceof MSTV_Maintenance) {
            return;
        }

        $purged = $maintenance->purge_expired_trash();

        if ($purged > 0) {
            $logger = new MSTV_Logger(new MSTV_Repository_Logs(), new MSTV_Settings());
            $logger->log('purge', 'file', null, ['count' => $purged]);
        }
    }

    private function is_network_active(): bool
    {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return function_exists('is_plugin_active_for_network')
            && is_plugin_active_for_network(MSTV_PLUGIN_BASENAME);
    }

    /**
     * Wire the REST API controllers with all required dependencies.
     *
     * Runs on `rest_api_init`. Builds the full dependency graph (settings → auth → storage →
     * repos → permissions → quota → download/preview) and registers routes for both
     * MSTV_REST_Controller (browser, files, exports) and MSTV_REST_Governance_Controller
     * (groups, permissions, quotas, reports).
     */
    public function init_rest_api(): void
    {
        $settings = $this->service('settings');

        if (!$settings instanceof MSTV_Settings) {
            $settings = new MSTV_Settings();
            $this->services['settings'] = $settings;
        }

        $auth = new MSTV_Auth($settings);
        $storage = new MSTV_Storage($settings);
        $storage->ensure_storage_directory();
        $validator = new MSTV_Validator($settings);
        $folderRepo = new MSTV_Repository_Folders();
        $filesRepo = new MSTV_Repository_Files();
        $logRepo = new MSTV_Repository_Logs();
        $logger = new MSTV_Logger($logRepo, $settings);
        $groupsRepo = new MSTV_Repository_Groups();
        $permissionsRepo = new MSTV_Repository_Permissions();
        $trashRepo = new MSTV_Repository_Trash();
        $shareRepo = new MSTV_Repository_Share_Links();
        $versionsRepo = new MSTV_Repository_File_Versions();
        $permissions = new MSTV_Permissions($folderRepo, $groupsRepo, $permissionsRepo, $settings);
        $quota = new MSTV_Quota($settings, $filesRepo, $groupsRepo, $trashRepo, $versionsRepo);
        $trash = new MSTV_Trash($settings, $storage, $filesRepo, $folderRepo, $trashRepo);
        $shareLinks = new MSTV_Share_Links($settings, $shareRepo, $filesRepo);
        $fileVersions = new MSTV_File_Versions($settings, $storage, $filesRepo, $versionsRepo, $validator, $quota);
        $download = new MSTV_Download($storage, $filesRepo, $auth, $logger, $permissions);
        $preview = new MSTV_Preview($storage, $filesRepo, $auth, $settings, $permissions, $logger);

        $controller = new MSTV_REST_Controller(
            $settings,
            $auth,
            $storage,
            $validator,
            $folderRepo,
            $filesRepo,
            $download,
            $preview,
            $logger,
            $permissions,
            $quota,
            $trash,
            $shareLinks,
            $fileVersions
        );
        $controller->register_routes();

        $governance = new MSTV_REST_Governance_Controller(
            $auth,
            $groupsRepo,
            $permissionsRepo,
            $folderRepo,
            $permissions,
            $quota
        );
        $governance->register_routes();
    }

    public function service(string $name)
    {
        if ($name === 'maintenance' && !isset($this->services['maintenance'])) {
            $settings = $this->services['settings'] ?? null;

            if (!$settings instanceof MSTV_Settings) {
                $settings = new MSTV_Settings();
                $this->services['settings'] = $settings;
            }

            $this->services['maintenance'] = new MSTV_Maintenance($settings);
        }

        return $this->services[$name] ?? null;
    }

    private function __clone()
    {
    }

    public function __wakeup()
    {
        throw new \Exception('Cannot unserialize singleton');
    }
}
