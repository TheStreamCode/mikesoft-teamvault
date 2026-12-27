<?php

defined('ABSPATH') || exit;

class MSTV_REST_Controller
{
    private const NAMESPACE = 'mstv/v1';
    private const DEFAULT_PER_PAGE = 50;
    private const MAX_PER_PAGE = 200;
    private const MAX_BULK_ITEMS = 200;

    private MSTV_Settings $settings;
    private MSTV_Auth $auth;
    private MSTV_Storage $storage;
    private MSTV_Validator $validator;
    private MSTV_Repository_Folders $folderRepo;
    private MSTV_Repository_Files $filesRepo;
    private MSTV_Download $download;
    private MSTV_Preview $preview;
    private MSTV_Logger $logger;
    private ?MSTV_Permissions $permissions;
    private ?MSTV_Quota $quota;
    private ?MSTV_Trash $trash;
    private ?MSTV_Share_Links $shareLinks;
    private ?MSTV_File_Versions $fileVersions;
    private bool $databaseTransactionActive = false;

    /** @var array<int,bool> set of folder ids that carry explicit permission rules */
    private array $ruledFolderIds = [];

    public function __construct(
        MSTV_Settings $settings,
        MSTV_Auth $auth,
        MSTV_Storage $storage,
        MSTV_Validator $validator,
        MSTV_Repository_Folders $folderRepo,
        MSTV_Repository_Files $filesRepo,
        MSTV_Download $download,
        MSTV_Preview $preview,
        MSTV_Logger $logger,
        ?MSTV_Permissions $permissions = null,
        ?MSTV_Quota $quota = null,
        ?MSTV_Trash $trash = null,
        ?MSTV_Share_Links $shareLinks = null,
        ?MSTV_File_Versions $fileVersions = null
    ) {
        $this->settings = $settings;
        $this->auth = $auth;
        $this->storage = $storage;
        $this->validator = $validator;
        $this->folderRepo = $folderRepo;
        $this->filesRepo = $filesRepo;
        $this->download = $download;
        $this->preview = $preview;
        $this->logger = $logger;
        $this->permissions = $permissions;
        $this->quota = $quota;
        $this->trash = $trash;
        $this->shareLinks = $shareLinks;
        $this->fileVersions = $fileVersions;
    }

    /**
     * Per-folder permission guard for handlers. Returns a 403 WP_Error when the current
     * user lacks the action on the folder, or null to proceed. When no permission engine
     * is wired (e.g. unit tests) the check is a no-op, preserving prior behavior.
     */
    private function guard_folder_action(?int $folderId, string $action): ?\WP_Error
    {
        if (!$this->permissions) {
            return null;
        }

        if ($this->permissions->current_user_can($folderId, $action)) {
            return null;
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_access_denied($this->auth->get_current_user_id(), $folderId, $action);
        }

        return new \WP_Error(
            'mstv_forbidden',
            __('You do not have permission to perform this action.', 'mikesoft-teamvault'),
            ['status' => 403]
        );
    }

    private function folder_id_of_file(object $file): ?int
    {
        return $file->folder_id ? (int) $file->folder_id : null;
    }

    private function cleanup_folder_permissions(int $folderId): bool
    {
        if (class_exists('MSTV_Repository_Permissions')) {
            if (!(new MSTV_Repository_Permissions())->delete_for_folder($folderId)) {
                return false;
            }
        }

        return true;
    }

    private function cleanup_folder_notification_override(int $folderId): void
    {
        $folderNotifications = get_option('mstv_folder_notifications', []);
        if (is_array($folderNotifications) && isset($folderNotifications[$folderId])) {
            unset($folderNotifications[$folderId]);
            if (!update_option('mstv_folder_notifications', $folderNotifications)) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The deleted folder is gone, but a stale inert notification override needs operator attention.
                error_log('TeamVault: unable to remove the notification override for a deleted folder.');
            }
        }
    }

    private function begin_database_transaction(): bool
    {
        global $wpdb;

        if (!is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return true;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control for coordinated custom-table updates.
        $this->databaseTransactionActive = $wpdb->query('START TRANSACTION') !== false;
        return $this->databaseTransactionActive;
    }

    private function commit_database_transaction(): bool
    {
        global $wpdb;

        if (!$this->databaseTransactionActive) {
            return true;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control for coordinated custom-table updates.
        $committed = $wpdb->query('COMMIT') !== false;

        if (!$committed) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction recovery after a failed commit.
            $wpdb->query('ROLLBACK');
        }

        $this->databaseTransactionActive = false;
        return $committed;
    }

    private function rollback_database_transaction(): void
    {
        global $wpdb;

        if ($this->databaseTransactionActive) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction recovery for coordinated custom-table updates.
            $wpdb->query('ROLLBACK');
            $this->databaseTransactionActive = false;
        }
    }

    private function database_write_error(): \WP_Error
    {
        return new \WP_Error(
            'database_error',
            __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ['status' => 500]
        );
    }

    public function register_routes(): void
    {
        register_rest_route(self::NAMESPACE, '/browser', [
            'methods' => 'GET',
            'callback' => [$this, 'get_browser_data'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'folder_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, absint($value));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'per_page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, min(self::MAX_PER_PAGE, absint($value)));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'order_by' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => 'display_name',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'order' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => 'ASC',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/folders', [
            'methods' => 'POST',
            'callback' => [$this, 'create_folder'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'name' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'parent_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/folders/(?P<id>\d+)', [
            'methods' => 'PATCH',
            'callback' => [$this, 'update_folder'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'name' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/folders/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'delete_folder'],
            'permission_callback' => [$this->auth, 'verify_delete_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/folders/(?P<id>\d+)/move', [
            'methods' => 'POST',
            'callback' => [$this, 'move_folder'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'parent_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/bulk', [
            'methods' => 'POST',
            'callback' => [$this, 'bulk_files'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'action' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_key',
                ],
                'ids' => [
                    'required' => true,
                    'type' => 'array',
                ],
                'target_folder_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/upload', [
            'methods' => 'POST',
            'callback' => [$this, 'upload_file'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)', [
            'methods' => 'PATCH',
            'callback' => [$this, 'update_file'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'display_name' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'delete_file'],
            'permission_callback' => [$this->auth, 'verify_delete_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/move', [
            'methods' => 'POST',
            'callback' => [$this, 'move_file'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'folder_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/download', [
            'methods' => 'GET',
            'callback' => [$this, 'download_files'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/preview', [
            'methods' => 'GET',
            'callback' => [$this, 'preview_files'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/share', [
            'methods' => 'POST',
            'callback' => [$this, 'create_share'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'password' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'expires_in' => [
                    'required' => false,
                    'type' => 'integer',
                    'sanitize_callback' => static function ($value) {
                        return absint($value);
                    },
                ],
                'max_downloads' => [
                    'required' => false,
                    'type' => 'integer',
                    'sanitize_callback' => static function ($value) {
                        return absint($value);
                    },
                ],
                'note' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/shares', [
            'methods' => 'GET',
            'callback' => [$this, 'list_shares'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/shares/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'revoke_share'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/versions', [
            'methods' => 'GET',
            'callback' => [$this, 'list_versions'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/files/(?P<id>\d+)/versions', [
            'methods' => 'POST',
            'callback' => [$this, 'create_version'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/versions/(?P<id>\d+)/restore', [
            'methods' => 'POST',
            'callback' => [$this, 'restore_version'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/trash', [
            'methods' => 'GET',
            'callback' => [$this, 'get_trash'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, absint($value));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'per_page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, min(self::MAX_PER_PAGE, absint($value)));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/trash', [
            'methods' => 'DELETE',
            'callback' => [$this, 'empty_trash'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/trash/(?P<id>\d+)/restore', [
            'methods' => 'POST',
            'callback' => [$this, 'restore_trash'],
            'permission_callback' => [$this->auth, 'verify_write_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
                'target_folder_id' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return ($value === null || $value === '') ? null : absint($value);
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/trash/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'purge_trash'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/search', [
            'methods' => 'GET',
            'callback' => [$this, 'search'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'q' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'order_by' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => 'display_name',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'order' => [
                    'required' => false,
                    'type' => 'string',
                    'default' => 'ASC',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, absint($value));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'per_page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, min(self::MAX_PER_PAGE, absint($value)));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/settings', [
            'methods' => 'GET',
            'callback' => [$this, 'get_settings'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/settings', [
            'methods' => 'POST',
            'callback' => [$this, 'update_settings'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/logs', [
            'methods' => 'GET',
            'callback' => [$this, 'get_logs'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
            'args' => [
                'page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, absint($value));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
                'per_page' => [
                    'required' => false,
                    'sanitize_callback' => static function ($value) {
                        return max(1, min(self::MAX_PER_PAGE, absint($value)));
                    },
                    'validate_callback' => static function ($value) {
                        return $value === null || $value === '' || is_numeric($value);
                    },
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/users/search', [
            'methods' => 'GET',
            'callback' => [$this, 'search_users'],
            'permission_callback' => [$this->auth, 'verify_admin_request'],
            'args' => [
                'q' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/export', [
            'methods' => 'GET',
            'callback' => [$this, 'export_all'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
        ]);

        register_rest_route(self::NAMESPACE, '/folders/(?P<id>\d+)/export', [
            'methods' => 'GET',
            'callback' => [$this, 'export_folder'],
            'permission_callback' => [$this->auth, 'verify_read_request'],
            'args' => [
                'id' => ['required' => true, 'type' => 'integer'],
            ],
        ]);
    }

    public function get_browser_data(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $this->maybe_auto_restore_storage_index();

        $folderId = $request->get_param('folder_id');
        $folderId = $folderId ? (int) $folderId : null;
        $orderBy = sanitize_text_field($request->get_param('order_by') ?: 'display_name');
        $order = sanitize_text_field($request->get_param('order') ?: 'ASC');
        $page = $this->get_page_param($request);
        $perPage = $this->get_per_page_param($request);

        if ($denied = $this->guard_folder_action($folderId, MSTV_Permissions::ACTION_VIEW)) {
            return $denied;
        }

        $this->ruledFolderIds = $this->permissions
            ? array_fill_keys($this->permissions->ruled_folder_ids(), true)
            : [];

        $folders = $this->filter_folders_by_view($this->folderRepo->find_by_parent($folderId));
        $filesPage = $this->filesRepo->find_by_folder_paginated($folderId, $orderBy, $order, $page, $perPage);
        $allFolders = $this->filter_tree_by_view($this->folderRepo->find_all_with_hierarchy());
        $breadcrumb = $folderId
            ? $this->filter_breadcrumb_by_view($this->folderRepo->get_breadcrumb_data($folderId))
            : [];

        $formattedFolders = array_map([$this, 'format_folder'], $folders);
        $formattedFiles = array_map([$this, 'format_file'], $filesPage['items']);

        return $this->with_no_store(new \WP_REST_Response([
            'success' => true,
            'data' => [
                'current_folder' => $folderId,
                'folders' => $formattedFolders,
                'files' => $formattedFiles,
                'pagination' => $filesPage['pagination'],
                'folder_tree' => $allFolders,
                'breadcrumb' => $breadcrumb,
                'storage_stats' => $this->storage->get_storage_stats($this->filesRepo),
                'permissions' => $this->permissions_for($folderId),
                'can_manage_root_rules' => $this->can_manage_rules(null),
                'has_root_rules' => isset($this->ruledFolderIds[0]),
            ],
        ]));
    }

    /**
     * Effective actions of the current user on a folder, as a JS-friendly map.
     * `can_manage_rules` gates the folder-permission editor in the UI: only
     * administrators or users with an explicit manage rule may manage rules,
     * mirroring the governance REST guard. When no engine is wired (tests),
     * every action is granted (prior behavior).
     */
    private function permissions_for(?int $folderId): array
    {
        if (!$this->permissions) {
            return array_fill_keys(MSTV_Permissions::ACTIONS, true) + ['can_manage_rules' => true];
        }

        return $this->permissions->effective_actions($this->auth->get_current_user_id(), $folderId) + [
            'can_manage_rules' => $this->can_manage_rules($folderId),
        ];
    }

    private function can_manage_rules(?int $folderId): bool
    {
        if (!$this->permissions) {
            return true;
        }

        $userId = $this->auth->get_current_user_id();
        $user = $userId > 0 ? get_user_by('id', $userId) : null;
        $isAdmin = $user && $user->has_cap('manage_options');

        return $isAdmin || $this->permissions->has_rule_based_manage($userId, $folderId);
    }

    /**
     * Folders the current user may VIEW, plus whether root-level items are visible.
     * Returns null when no permission engine is wired (tests / legacy free access),
     * meaning "no restriction" so callers keep their historical behavior.
     *
     * @return array{ids: int[], root: bool}|null
     */
    private function viewable_folder_scope(): ?array
    {
        if (!$this->permissions) {
            return null;
        }

        $userId = $this->auth->get_current_user_id();
        $ids = [];

        foreach ($this->folderRepo->find_all() as $folder) {
            $folderId = (int) $folder->id;

            if ($this->permissions->user_can($userId, $folderId, MSTV_Permissions::ACTION_VIEW)) {
                $ids[] = $folderId;
            }
        }

        return [
            'ids' => $ids,
            'root' => $this->permissions->user_can($userId, null, MSTV_Permissions::ACTION_VIEW),
        ];
    }

    /**
     * @param object[] $folders
     * @return object[]
     */
    private function filter_folders_by_view(array $folders): array
    {
        if (!$this->permissions) {
            return $folders;
        }

        $userId = $this->auth->get_current_user_id();

        return array_values(array_filter($folders, function ($folder) use ($userId) {
            return $this->permissions->user_can($userId, (int) $folder->id, MSTV_Permissions::ACTION_VIEW);
        }));
    }

    /**
     * Recursively filter tree nodes without hiding explicitly shared descendants.
     * Descendants of a hidden node are promoted to a redacted shared root.
     */
    private function filter_tree_by_view(array $nodes): array
    {
        if (!$this->permissions) {
            return $nodes;
        }

        $userId = $this->auth->get_current_user_id();
        $filtered = [];

        foreach ($nodes as $node) {
            $children = !empty($node['children'])
                ? $this->filter_tree_by_view($node['children'])
                : [];

            if (!$this->permissions->user_can($userId, (int) $node['id'], MSTV_Permissions::ACTION_VIEW)) {
                foreach ($children as $child) {
                    $child['parent_id'] = null;
                    $child['is_shared_root'] = true;
                    $filtered[] = $child;
                }
                continue;
            }

            $node['has_rules'] = isset($this->ruledFolderIds[(int) $node['id']]);
            $node['children'] = $children;
            $node['has_children'] = !empty($children);

            $filtered[] = $node;
        }

        return $filtered;
    }

    private function filter_breadcrumb_by_view(array $items): array
    {
        if (!$this->permissions) {
            return $items;
        }

        $userId = $this->auth->get_current_user_id();

        return array_values(array_filter($items, function ($item) use ($userId): bool {
            $folderId = is_array($item) ? (int) ($item['id'] ?? 0) : (int) ($item->id ?? 0);

            return $folderId > 0
                && $this->permissions->user_can($userId, $folderId, MSTV_Permissions::ACTION_VIEW);
        }));
    }

    public function create_folder(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $this->maybe_auto_restore_storage_index();

        $name = sanitize_text_field($request->get_param('name'));
        $parentId = $request->get_param('parent_id');
        $parentId = $parentId ? (int) $parentId : null;

        if ($denied = $this->guard_folder_action($parentId, MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        $validation = $this->validator->validate_folder_name($name);
        if (!$validation['valid']) {
            return new \WP_Error('validation_error', implode(' ', $validation['errors']), ['status' => 400]);
        }

        if ($this->folderRepo->exists_by_name_and_parent($name, $parentId)) {
            return new \WP_Error('duplicate_error', __('Folder already exists.', 'mikesoft-teamvault'), ['status' => 409]);
        }

        $result = $this->storage->create_folder($name, $parentId, $this->folderRepo);
        if (!$result['success']) {
            return new \WP_Error('storage_error', $result['error'], ['status' => 500]);
        }

        $folderId = $this->folderRepo->create([
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => $result['slug'],
            'relative_path' => $result['relative_path'],
            'created_by' => $this->auth->get_current_user_id(),
        ]);

        if ($folderId <= 0) {
            // A concurrent request created the same sibling first and the unique key
            // rejected this row. Keep the directory, which now belongs to the
            // surviving folder, and report a conflict instead of a database error.
            if ($this->folderRepo->find_by_relative_path((string) $result['relative_path']) !== null) {
                return new \WP_Error('duplicate_error', __('Folder already exists.', 'mikesoft-teamvault'), ['status' => 409]);
            }

            $this->storage->get_filesystem()->delete_directory((string) $result['relative_path']);
            return $this->database_write_error();
        }

        $this->logger->log_folder_create($folderId, $name);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_folder_created($folderId, [
                'name' => $name,
                'parent_id' => $parentId,
                'relative_path' => $result['relative_path'],
            ]);
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_folder($this->folderRepo->find($folderId)),
        ]);
    }

    public function update_folder(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $name = sanitize_text_field($request->get_param('name'));

        $folder = $this->folderRepo->find($id);
        if (!$folder) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($id, MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        $validation = $this->validator->validate_folder_name($name);
        if (!$validation['valid']) {
            return new \WP_Error('validation_error', implode(' ', $validation['errors']), ['status' => 400]);
        }

        $result = $this->storage->rename_folder($id, $name, $this->folderRepo);
        if (!$result['success']) {
            return new \WP_Error('storage_error', $result['error'], ['status' => 500]);
        }

        if (!$this->begin_database_transaction()) {
            $this->storage->get_filesystem()->rename_directory($result['new_relative_path'], (string) $folder->relative_path);
            return $this->database_write_error();
        }

        $folderUpdated = $this->folderRepo->update($id, [
            'name' => $name,
            'slug' => $result['new_slug'],
            'relative_path' => $result['new_relative_path'],
        ]);

        $filesUpdated = $folderUpdated
            ? $this->filesRepo->update_relative_paths_for_folder_rename((string) $folder->relative_path, $result['new_relative_path'])
            : -1;
        $foldersUpdated = $filesUpdated >= 0
            && $this->folderRepo->update_relative_paths($id, $result['new_relative_path']);

        if (!$folderUpdated || $filesUpdated < 0 || !$foldersUpdated || !$this->commit_database_transaction()) {
            $this->rollback_database_transaction();
            $this->storage->get_filesystem()->rename_directory($result['new_relative_path'], (string) $folder->relative_path);
            return $this->database_write_error();
        }
        $this->logger->log_rename('folder', $id, $folder->name, $name);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_folder_renamed($id, $folder->name, $name);
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_folder($this->folderRepo->find($id)),
        ]);
    }

    public function delete_folder(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        $folder = $this->folderRepo->find($id);
        if (!$folder) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($id, MSTV_Permissions::ACTION_DELETE)) {
            return $denied;
        }

        if (!$this->begin_database_transaction()) {
            return $this->database_write_error();
        }

        $result = $this->storage->delete_folder($id, $this->folderRepo, $this->filesRepo);
        if (!$result['success']) {
            $this->rollback_database_transaction();
            return new \WP_Error('storage_error', $result['error'], ['status' => 400]);
        }

        if (!$this->folderRepo->delete($id)
            || !$this->cleanup_folder_permissions($id)
            || !$this->commit_database_transaction()) {
            $this->rollback_database_transaction();
            $this->storage->get_filesystem()->create_directory((string) $folder->relative_path);
            return $this->database_write_error();
        }
        $this->cleanup_folder_notification_override($id);
        $this->logger->log_delete('folder', $id, $folder->name);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_folder_deleted($id, $folder->name);
        }

        return new \WP_REST_Response(['success' => true]);
    }

    public function move_folder(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $targetParentId = $this->resolve_folder_id($request->get_param('parent_id'));

        if ($targetParentId instanceof \WP_Error) {
            return $targetParentId;
        }

        $folder = $this->folderRepo->find($id);
        if (!$folder) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($id, MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        if ($denied = $this->guard_folder_action($targetParentId, MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        $result = $this->storage->move_folder($id, $targetParentId, $this->folderRepo);
        if (!$result['success']) {
            return new \WP_Error('storage_error', $result['error'], ['status' => 400]);
        }

        if (!$this->begin_database_transaction()) {
            $this->storage->get_filesystem()->rename_directory($result['new_relative_path'], (string) $folder->relative_path);
            return $this->database_write_error();
        }

        $oldParentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;
        $oldRelativePath = (string) $folder->relative_path;

        $folderUpdated = $this->folderRepo->update($id, [
            'parent_id' => $targetParentId,
            'relative_path' => $result['new_relative_path'],
        ]);

        $filesUpdated = $folderUpdated
            ? $this->filesRepo->update_relative_paths_for_folder_rename($oldRelativePath, $result['new_relative_path'])
            : -1;
        $foldersUpdated = $filesUpdated >= 0
            && $this->folderRepo->update_relative_paths($id, $result['new_relative_path']);

        if (!$folderUpdated || $filesUpdated < 0 || !$foldersUpdated || !$this->commit_database_transaction()) {
            $this->rollback_database_transaction();
            $this->storage->get_filesystem()->rename_directory($result['new_relative_path'], $oldRelativePath);
            return $this->database_write_error();
        }
        $this->logger->log_folder_move($id, $folder->name, $oldParentId, $targetParentId);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_folder_moved($id, $oldParentId, $targetParentId);
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_folder($this->folderRepo->find($id)),
        ]);
    }

    /**
     * Sanitize uploaded file array
     *
     * @param array $files The $_FILES array element
     * @return array Sanitized file array
     */
    private function sanitize_files_array(array $files): array
    {
        return [
            'name' => isset($files['name']) ? sanitize_file_name($files['name']) : '',
            'type' => isset($files['type']) ? sanitize_mime_type($files['type']) : '',
            'tmp_name' => isset($files['tmp_name']) ? (string) $files['tmp_name'] : '',
            'error' => isset($files['error']) ? absint($files['error']) : UPLOAD_ERR_NO_FILE,
            'size' => isset($files['size']) ? absint($files['size']) : 0,
        ];
    }

    private function get_effective_upload_limit(): int
    {
        $limits = array_filter([
            $this->parse_php_size((string) ini_get('post_max_size')),
            $this->parse_php_size((string) ini_get('upload_max_filesize')),
            (int) $this->settings->get_max_file_size(),
        ]);

        return !empty($limits) ? min($limits) : (int) $this->settings->get_max_file_size();
    }

    private function is_missing_upload_likely_size_limit(): bool
    {
        $contentLength = $this->get_request_content_length();

        if ($contentLength <= 0) {
            return false;
        }

        return $contentLength > $this->get_effective_upload_limit();
    }

    private function get_request_content_length(): int
    {
        if (!isset($_SERVER['CONTENT_LENGTH']) || is_array($_SERVER['CONTENT_LENGTH'])) {
            return 0;
        }

        return absint(wp_unslash($_SERVER['CONTENT_LENGTH']));
    }

    private function parse_php_size(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        switch ($unit) {
            case 'g':
                $number *= 1024;
                // no break
            case 'm':
                $number *= 1024;
                // no break
            case 'k':
                $number *= 1024;
                break;
        }

        return max(0, (int) $number);
    }

    public function upload_file(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        ob_start();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST nonce is enforced in the permission callback.
        if (empty($_FILES['file'])) {
            ob_end_clean();
            if ($this->is_missing_upload_likely_size_limit()) {
                $limitFormatted = MSTV_Helpers::format_filesize($this->get_effective_upload_limit());
                return new \WP_Error('upload_too_large', sprintf(
                    /* translators: %s: maximum allowed file size (e.g. "50 MB"). */
                    __('The file exceeds the maximum allowed size (%s). Please upload a smaller file.', 'mikesoft-teamvault'),
                    $limitFormatted
                ), ['status' => 400]);
            }

            return new \WP_Error('no_files', __('No file uploaded.', 'mikesoft-teamvault'), ['status' => 400]);
        }

        if (!$this->storage->ensure_storage_directory()) {
            ob_end_clean();
            return new \WP_Error('storage_error', __('Unable to initialize the storage directory.', 'mikesoft-teamvault'), ['status' => 500]);
        }

        // Sanitize uploaded files array using WordPress sanitization functions.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- REST nonce enforced in permission callback, files sanitized via sanitize_files_array().
        $files = $this->sanitize_files_array($_FILES['file']);
        $folderId = $this->resolve_folder_id($request->get_param('folder_id'));

        if ($folderId instanceof \WP_Error) {
            ob_end_clean();
            return $folderId;
        }

        if ($denied = $this->guard_folder_action($folderId, MSTV_Permissions::ACTION_UPLOAD)) {
            ob_end_clean();
            return $denied;
        }

        $validation = $this->validator->validate_upload_full($files);
        if (!$validation['valid']) {
            ob_end_clean();
            return new \WP_Error('validation_error', implode(' ', $validation['errors']), ['status' => 400]);
        }

        $rawDisplayName = $request->get_param('display_name');
        $rawDisplayName = is_string($rawDisplayName) && $rawDisplayName !== ''
            ? sanitize_text_field($rawDisplayName)
            : pathinfo((string) $files['name'], PATHINFO_FILENAME);

        $fileNameValidation = $this->validator->validate_file_name($rawDisplayName);
        if (!$fileNameValidation['valid']) {
            ob_end_clean();
            return new \WP_Error('validation_error', implode(' ', $fileNameValidation['errors']), ['status' => 400]);
        }

        $displayName = MSTV_Helpers::resolve_file_display_name((string) $rawDisplayName, (string) $files['name']);

        if (class_exists('MSTV_Hooks')) {
            $displayName = MSTV_Helpers::resolve_file_display_name((string) MSTV_Hooks::filter_file_name($displayName, (string) $files['name']), (string) $files['name']);
        }

        if ($displayName === '') {
            ob_end_clean();
            return new \WP_Error('validation_error', __('The file name cannot be empty.', 'mikesoft-teamvault'), ['status' => 400]);
        }

        // Serialize the quota check and the metadata insert so two concurrent uploads
        // cannot both pass the check before either row is committed and jointly exceed
        // the quota. The lock spans check→store→insert and is always released.
        if ($this->quota) {
            if (!$this->quota->acquire_upload_lock()) {
                ob_end_clean();
                return new \WP_Error(
                    'quota_lock_unavailable',
                    __('Unable to save the file.', 'mikesoft-teamvault'),
                    ['status' => 503]
                );
            }
        }

        try {
            if ($this->quota) {
                $quotaError = $this->quota->check_upload($this->auth->get_current_user_id(), (int) $validation['size']);
                if ($quotaError instanceof \WP_Error) {
                    ob_end_clean();
                    return $quotaError;
                }
            }

            $result = $this->storage->store_uploaded_file($files, $folderId, $this->folderRepo);
            if (!$result['success']) {
                $errorCode = isset($result['error_code']) && is_string($result['error_code'])
                    ? $result['error_code']
                    : 'storage_error';
                ob_end_clean();
                return new \WP_Error($errorCode, $result['error'], ['status' => 500]);
            }

            $storedFileSize = !empty($result['file_size']) ? (int) $result['file_size'] : (int) $validation['size'];

            $fileId = $this->filesRepo->create([
                'folder_id' => $folderId,
                'original_name' => $files['name'],
                'stored_name' => $result['stored_name'],
                'display_name' => $displayName,
                'relative_path' => $result['relative_path'],
                'extension' => $validation['extension'],
                'mime_type' => $validation['mime_type'],
                'file_size' => $storedFileSize,
                'checksum' => $result['checksum'],
                'created_by' => $this->auth->get_current_user_id(),
            ]);

            if ($fileId <= 0) {
                // A concurrent request already owns this exact storage path: keep the
                // file because the surviving row references it, and report a conflict
                // instead of a database error.
                if ($this->filesRepo->find_by_relative_path((string) $result['relative_path']) !== null) {
                    ob_end_clean();
                    return new \WP_Error(
                        'duplicate_file',
                        __('A file with this storage path already exists.', 'mikesoft-teamvault'),
                        ['status' => 409]
                    );
                }

                $this->storage->get_filesystem()->delete_file((string) $result['relative_path']);
                ob_end_clean();
                return $this->database_write_error();
            }
        } finally {
            if ($this->quota) {
                $this->quota->release_upload_lock();
            }
        }

        $this->logger->log_upload($fileId, $displayName);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_uploaded($fileId, [
                'display_name' => $displayName,
                'folder_id' => $folderId,
                'extension' => $validation['extension'],
                'mime_type' => $validation['mime_type'],
                'file_size' => $storedFileSize,
            ]);
        }

        ob_end_clean();

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_file($this->filesRepo->find($fileId)),
        ]);
    }

    public function update_file(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $rawDisplayName = (string) $request->get_param('display_name');
        $fileNameValidation = $this->validator->validate_file_name($rawDisplayName);

        if (!$fileNameValidation['valid']) {
            return new \WP_Error('validation_error', implode(' ', $fileNameValidation['errors']), ['status' => 400]);
        }

        $displayName = MSTV_Helpers::sanitize_file_display_name($rawDisplayName);

        $files = $this->filesRepo->find($id);
        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        if (empty($displayName)) {
            return new \WP_Error('validation_error', __('The name cannot be empty.', 'mikesoft-teamvault'), ['status' => 400]);
        }

        $oldName = $files->display_name;
        if (!$this->filesRepo->rename($id, $displayName)) {
            return $this->database_write_error();
        }
        $this->logger->log_rename('file', $id, $oldName, $displayName);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_renamed($id, $oldName, $displayName);
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_file($this->filesRepo->find($id)),
        ]);
    }

    public function delete_file(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        $files = $this->filesRepo->find($id);
        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $result = $this->delete_file_record($files);

        if (!$result['success']) {
            return new \WP_Error(
                $result['code'] ?? 'storage_error',
                (string) ($result['error'] ?? __('Unable to save the changes. Please try again.', 'mikesoft-teamvault')),
                ['status' => (int) ($result['status'] ?? 500)]
            );
        }

        return new \WP_REST_Response(['success' => true]);
    }

    /**
     * @return array{success:bool,error?:string,code?:string,status?:int}
     */
    private function delete_file_record(object $files): array
    {
        $id = (int) $files->id;

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_DELETE)) {
            return [
                'success' => false,
                'error' => $denied->get_error_message(),
                'code' => $denied->get_error_code(),
                'status' => (int) ($denied->data['status'] ?? 403),
            ];
        }

        $result = $this->storage->delete_file($id, $this->filesRepo);
        if (!$result['success']) {
            return [
                'success' => false,
                'error' => (string) $result['error'],
            ];
        }

        if ($this->trash !== null && $this->trash->is_enabled()) {
            $trashed = $this->trash->finalize_into_trash(
                $files,
                (string) $result['staged_relative_path'],
                get_current_user_id()
            );

            if (!$trashed['success']) {
                return [
                    'success' => false,
                    'error' => (string) ($trashed['error'] ?? __('Unable to save the changes. Please try again.', 'mikesoft-teamvault')),
                ];
            }

            $this->logger->log('trash', 'file', $id, ['display_name' => $files->display_name]);
        } else {
            if (!$this->filesRepo->delete($id)) {
                $restored = $this->storage->restore_staged_file(
                    (string) $result['staged_relative_path'],
                    (string) $result['original_relative_path']
                );

                if (!$restored) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Recovery failure requires an operator-visible server diagnostic.
                    error_log('TeamVault: unable to restore a staged file after a database deletion failure.');
                }

                return [
                    'success' => false,
                    'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
                ];
            }

            if (!$this->storage->finalize_staged_file_deletion((string) $result['staged_relative_path'])) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The file is logically deleted but private-storage cleanup needs attention.
                error_log('TeamVault: unable to finalize a staged file deletion.');
            }

            // A trashed file keeps its own `trash` entry above; only a permanent
            // deletion adds the legacy `delete` entry.
            $this->logger->log_delete('file', $id, $files->display_name);
        }

        if ($this->shareLinks !== null) {
            $this->shareLinks->revoke_for_file($id);
        }

        if ($this->fileVersions !== null) {
            $this->fileVersions->delete_for_file($id);
        }

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_deleted($id, [
                'display_name' => $files->display_name,
                'folder_id' => $files->folder_id ? (int) $files->folder_id : null,
                'relative_path' => $files->relative_path,
            ]);
        }

        return ['success' => true];
    }

    public function bulk_files(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $action = sanitize_key((string) $request->get_param('action'));

        if (!in_array($action, ['delete', 'move'], true)) {
            return new \WP_Error(
                'mstv_bulk_action',
                __('Unknown bulk action.', 'mikesoft-teamvault'),
                ['status' => 400]
            );
        }

        $rawIds = $request->get_param('ids');
        $ids = is_array($rawIds)
            ? array_values(array_unique(array_filter(array_map(
                static fn ($id): int => is_scalar($id) ? absint($id) : 0,
                $rawIds
            ))))
            : [];

        if (empty($ids)) {
            return new \WP_Error(
                'mstv_bulk_empty',
                __('Select at least one item.', 'mikesoft-teamvault'),
                ['status' => 400]
            );
        }

        if (count($ids) > self::MAX_BULK_ITEMS) {
            return new \WP_Error(
                'mstv_bulk_limit',
                __('Too many items selected.', 'mikesoft-teamvault'),
                ['status' => 400]
            );
        }

        $targetFolderId = null;

        if ($action === 'move') {
            $resolved = $this->resolve_folder_id($request->get_param('target_folder_id'));

            if ($resolved instanceof \WP_Error) {
                return $resolved;
            }

            if ($resolved === null) {
                return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
            }

            $targetFolderId = $resolved;
        }

        $results = [];

        foreach ($ids as $id) {
            $files = $this->filesRepo->find($id);

            if (!$files) {
                $results[] = [
                    'id' => $id,
                    'success' => false,
                    'error' => __('File not found.', 'mikesoft-teamvault'),
                ];
                continue;
            }

            $outcome = $action === 'delete'
                ? $this->delete_file_record($files)
                : $this->move_file_record($files, $targetFolderId);

            $results[] = [
                'id' => $id,
                'success' => $outcome['success'],
                'error' => $outcome['success'] ? '' : (string) ($outcome['error'] ?? ''),
            ];
        }

        $succeeded = count(array_filter($results, static fn (array $item): bool => $item['success']));

        return new \WP_REST_Response([
            'results' => $results,
            'succeeded' => $succeeded,
            'failed' => count($results) - $succeeded,
        ]);
    }

    public function create_share(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->shareLinks === null) {
            return new \WP_Error(
                'mstv_shares_unavailable',
                __('Share links are disabled.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $id = (int) $request->get_param('id');
        $files = $this->filesRepo->find($id);

        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_DOWNLOAD)) {
            return $denied;
        }

        $maxDownloads = $request->get_param('max_downloads');
        $result = $this->shareLinks->create(
            $id,
            get_current_user_id(),
            (string) ($request->get_param('password') ?? ''),
            (int) ($request->get_param('expires_in') ?? 0),
            ($maxDownloads === null || $maxDownloads === '') ? null : (int) $maxDownloads,
            (string) ($request->get_param('note') ?? '')
        );

        if (is_wp_error($result)) {
            return $result;
        }

        $this->logger->log('share_created', 'file', $id, ['share_id' => (int) $result['id']]);

        return new \WP_REST_Response($result);
    }

    public function list_shares(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->shareLinks === null) {
            return new \WP_REST_Response(['items' => []]);
        }

        $items = [];

        foreach ($this->shareLinks->list_for_user(get_current_user_id(), $this->auth->can_admin()) as $link) {
            $file = $this->filesRepo->find((int) $link->file_id);

            $items[] = [
                'id' => (int) $link->id,
                'file_id' => (int) $link->file_id,
                'file_name' => $file ? (string) $file->display_name : '',
                'expires_at' => $link->expires_at !== null ? (string) $link->expires_at : null,
                'max_downloads' => $link->max_downloads !== null ? (int) $link->max_downloads : null,
                'download_count' => (int) $link->download_count,
                'created_by' => (int) $link->created_by,
                'created_at' => (string) $link->created_at,
                'revoked_at' => $link->revoked_at !== null ? (string) $link->revoked_at : null,
                'note' => (string) $link->note,
            ];
        }

        return new \WP_REST_Response(['items' => $items]);
    }

    public function revoke_share(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->shareLinks === null) {
            return new \WP_Error(
                'mstv_shares_unavailable',
                __('Share links are disabled.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $id = (int) $request->get_param('id');
        $link = $this->shareLinks->find($id);

        if (!$link) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if (!$this->shareLinks->revoke($id, get_current_user_id(), $this->auth->can_admin())) {
            return new \WP_Error(
                'mstv_share_forbidden',
                __('You do not have permission to perform this action.', 'mikesoft-teamvault'),
                ['status' => 403]
            );
        }

        $this->logger->log('share_revoked', 'file', (int) $link->file_id, ['share_id' => $id]);

        return new \WP_REST_Response(['success' => true]);
    }

    public function list_versions(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->fileVersions === null) {
            return new \WP_REST_Response(['items' => []]);
        }

        $id = (int) $request->get_param('id');
        $files = $this->filesRepo->find($id);

        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_DOWNLOAD)) {
            return $denied;
        }

        $items = [];

        foreach ($this->fileVersions->list_for_file($id) as $version) {
            $items[] = [
                'id' => (int) $version->id,
                'version_no' => (int) $version->version_no,
                'file_size' => (int) $version->file_size,
                'created_by' => (int) $version->created_by,
                'created_at' => (string) $version->created_at,
            ];
        }

        return new \WP_REST_Response(['items' => $items]);
    }

    public function create_version(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->fileVersions === null) {
            return new \WP_Error(
                'mstv_versioning_unavailable',
                __('Versioning is disabled.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $id = (int) $request->get_param('id');
        $files = $this->filesRepo->find($id);

        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_UPLOAD)) {
            return $denied;
        }

        $fileParams = $request->get_file_params();
        $upload = is_array($fileParams['file'] ?? null) ? $fileParams['file'] : null;

        if ($upload === null || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return new \WP_Error(
                'mstv_version_upload',
                __('No file was uploaded.', 'mikesoft-teamvault'),
                ['status' => 400]
            );
        }

        $tmpName = (string) ($upload['tmp_name'] ?? '');

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return new \WP_Error(
                'mstv_version_upload',
                __('No file was uploaded.', 'mikesoft-teamvault'),
                ['status' => 400]
            );
        }

        $result = $this->fileVersions->replace_with_version(
            $id,
            $tmpName,
            sanitize_file_name((string) ($upload['name'] ?? '')),
            get_current_user_id()
        );

        if (is_wp_error($result)) {
            return $result;
        }

        $this->logger->log('version_created', 'file', $id, [
            'version_id' => (int) ($result['version_id'] ?? 0),
        ]);

        return new \WP_REST_Response(['success' => true]);
    }

    public function restore_version(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->fileVersions === null) {
            return new \WP_Error(
                'mstv_versioning_unavailable',
                __('Versioning is disabled.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $versionId = (int) $request->get_param('id');
        $version = $this->fileVersions->find($versionId);

        if (!$version) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $files = $this->filesRepo->find((int) $version->file_id);

        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_MANAGE)) {
            return $denied;
        }

        $result = $this->fileVersions->restore($versionId, get_current_user_id());

        if (is_wp_error($result)) {
            return $result;
        }

        $this->logger->log('version_restored', 'file', (int) $files->id, [
            'version_id' => $versionId,
        ]);

        return new \WP_REST_Response(['success' => true]);
    }

    public function get_trash(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {        if ($this->trash === null) {            return new \WP_REST_Response([
                'items' => [],
                'total' => 0,
                'page' => 1,
                'per_page' => self::MAX_PER_PAGE,
            ]);
        }

        $page = max(1, (int) ($request->get_param('page') ?: 1));
        $perPage = (int) ($request->get_param('per_page') ?: 50);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $offset = ($page - 1) * $perPage;

        $items = [];
        foreach ($this->trash->list_entries($perPage, $offset) as $entry) {
            $items[] = $this->format_trash_entry($entry);
        }

        return new \WP_REST_Response([
            'items' => $items,
            'total' => $this->trash->count(),
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function restore_trash(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->trash === null) {
            return new \WP_Error(
                'mstv_trash_unavailable',
                __('Trash is not available.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $id = (int) $request->get_param('id');
        $entry = $this->trash->find($id);

        if (!$entry) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $originalFolderId = !empty($entry->folder_id) ? (int) $entry->folder_id : null;

        if ($originalFolderId !== null && $this->folderRepo->find($originalFolderId)) {
            if ($denied = $this->guard_folder_action($originalFolderId, MSTV_Permissions::ACTION_DELETE)) {
                return $denied;
            }
        }

        $targetParam = $request->get_param('target_folder_id');
        $targetFolderId = ($targetParam === null || $targetParam === '') ? null : (int) absint($targetParam);

        if ($targetFolderId !== null) {
            if ($denied = $this->guard_folder_action($targetFolderId, MSTV_Permissions::ACTION_UPLOAD)) {
                return $denied;
            }
        }

        $result = $this->trash->restore($id, $targetFolderId);

        if (!$result['success']) {
            return new \WP_Error(
                'mstv_restore_failed',
                (string) ($result['error'] ?? __('Unable to restore the item.', 'mikesoft-teamvault')),
                ['status' => (int) ($result['status'] ?? 500)]
            );
        }

        $fileId = (int) ($result['file_id'] ?? 0);
        $this->logger->log('restore', 'file', $fileId, ['name' => (string) $entry->display_name]);

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_file($this->filesRepo->find($fileId)),
        ]);
    }

    public function purge_trash(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if ($this->trash === null) {
            return new \WP_Error(
                'mstv_trash_unavailable',
                __('Trash is not available.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $id = (int) $request->get_param('id');
        $entry = $this->trash->find($id);

        if (!$entry) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $result = $this->trash->purge($id);

        if (!$result['success']) {
            return new \WP_Error(
                'mstv_purge_failed',
                (string) ($result['error'] ?? __('Unable to save the changes. Please try again.', 'mikesoft-teamvault')),
                ['status' => (int) ($result['status'] ?? 500)]
            );
        }

        $this->logger->log('purge', 'file', (int) $entry->original_file_id, ['name' => (string) $entry->display_name]);

        return new \WP_REST_Response(['success' => true]);
    }

    public function empty_trash(): \WP_REST_Response|\WP_Error
    {
        if ($this->trash === null) {
            return new \WP_Error(
                'mstv_trash_unavailable',
                __('Trash is not available.', 'mikesoft-teamvault'),
                ['status' => 501]
            );
        }

        $purged = $this->trash->empty_all();
        $this->logger->log('purge', 'file', null, ['count' => $purged]);

        return new \WP_REST_Response([
            'success' => true,
            'purged' => $purged,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function format_trash_entry(object $entry): array
    {
        return [
            'id' => (int) $entry->id,
            'original_file_id' => (int) $entry->original_file_id,
            'display_name' => (string) $entry->display_name,
            'folder_id' => $entry->folder_id !== null ? (int) $entry->folder_id : null,
            'folder_path' => (string) $entry->folder_path,
            'file_size' => (int) $entry->file_size,
            'deleted_by' => (int) $entry->deleted_by,
            'deleted_at' => (string) $entry->deleted_at,
            'expires_at' => $entry->expires_at !== null ? (string) $entry->expires_at : null,
        ];
    }

    public function move_file(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $targetFolderId = $this->resolve_folder_id($request->get_param('folder_id'));

        if ($targetFolderId instanceof \WP_Error) {
            return $targetFolderId;
        }

        $files = $this->filesRepo->find($id);
        if (!$files) {
            return new \WP_Error('not_found', __('File not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $result = $this->move_file_record($files, $targetFolderId);

        if (!$result['success']) {
            return new \WP_Error(
                $result['code'] ?? 'storage_error',
                (string) ($result['error'] ?? __('Unable to save the changes. Please try again.', 'mikesoft-teamvault')),
                ['status' => (int) ($result['status'] ?? 400)]
            );
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $this->format_file($this->filesRepo->find($id)),
        ]);
    }

    /**
     * @return array{success:bool,error?:string,code?:string,status?:int}
     */
    private function move_file_record(object $files, ?int $targetFolderId): array
    {
        $id = (int) $files->id;

        if ($denied = $this->guard_folder_action($this->folder_id_of_file($files), MSTV_Permissions::ACTION_MANAGE)) {
            return [
                'success' => false,
                'error' => $denied->get_error_message(),
                'code' => $denied->get_error_code(),
                'status' => (int) ($denied->data['status'] ?? 403),
            ];
        }

        if ($denied = $this->guard_folder_action($targetFolderId, MSTV_Permissions::ACTION_UPLOAD)) {
            return [
                'success' => false,
                'error' => $denied->get_error_message(),
                'code' => $denied->get_error_code(),
                'status' => (int) ($denied->data['status'] ?? 403),
            ];
        }

        $result = $this->storage->move_file($id, $targetFolderId, $this->filesRepo, $this->folderRepo);
        if (!$result['success']) {
            return [
                'success' => false,
                'error' => (string) $result['error'],
            ];
        }

        $oldFolderId = $files->folder_id;

        if (!$this->filesRepo->move_to_folder($id, $targetFolderId, $result['new_relative_path'])) {
            $this->storage->get_filesystem()->move_file($result['new_relative_path'], (string) $files->relative_path);

            return [
                'success' => false,
                'error' => __('Unable to save the changes. Please try again.', 'mikesoft-teamvault'),
            ];
        }

        $this->logger->log_move($id, $files->display_name, $oldFolderId, $targetFolderId);

        if (class_exists('MSTV_Hooks')) {
            MSTV_Hooks::do_file_moved($id, $oldFolderId ? (int) $oldFolderId : null, $targetFolderId);
        }

        return ['success' => true];
    }

    public function download_files(\WP_REST_Request $request): void
    {
        $id = (int) $request->get_param('id');
        $this->download->serve($id);
    }

    private function resolve_folder_id($rawFolderId): int|\WP_Error|null
    {
        if ($rawFolderId === null || $rawFolderId === '') {
            return null;
        }

        if (!is_string($rawFolderId) && !is_int($rawFolderId)) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if (is_string($rawFolderId) && !preg_match('/^\d+$/', $rawFolderId)) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        $folderId = (int) $rawFolderId;

        if ($folderId <= 0) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        if (!$this->folderRepo->find($folderId)) {
            return new \WP_Error('not_found', __('Folder not found.', 'mikesoft-teamvault'), ['status' => 404]);
        }

        return $folderId;
    }

    public function preview_files(\WP_REST_Request $request): void
    {
        $id = (int) $request->get_param('id');
        $this->preview->serve($id);
    }

    public function search(\WP_REST_Request $request): \WP_REST_Response
    {
        $query = sanitize_text_field($request->get_param('q'));
        $page = $this->get_page_param($request);
        $perPage = $this->get_per_page_param($request);
        $orderBy = sanitize_text_field($request->get_param('order_by') ?: 'display_name');
        $order = sanitize_text_field($request->get_param('order') ?: 'ASC');

        if (strlen($query) < 2) {
            return $this->with_no_store(new \WP_REST_Response([
                'success' => true,
                'data' => [
                    'folders' => [],
                    'files' => [],
                    'pagination' => $this->empty_pagination($perPage),
                ],
            ]));
        }

        $folders = $this->filter_folders_by_view($this->folderRepo->search_by_name($query));
        $scope = $this->viewable_folder_scope();
        $filesPage = $scope === null
            ? $this->filesRepo->search_paginated($query, null, $orderBy, $order, $page, $perPage)
            : $this->filesRepo->search_paginated($query, null, $orderBy, $order, $page, $perPage, $scope['ids'], $scope['root']);

        return $this->with_no_store(new \WP_REST_Response([
            'success' => true,
            'data' => [
                'folders' => array_map([$this, 'format_folder'], $folders),
                'files' => array_map([$this, 'format_file'], $filesPage['items']),
                'pagination' => $filesPage['pagination'],
            ],
        ]));
    }

    private function get_page_param(\WP_REST_Request $request): int
    {
        return max(1, (int) ($request->get_param('page') ?: 1));
    }

    private function get_per_page_param(\WP_REST_Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) ($request->get_param('per_page') ?: self::DEFAULT_PER_PAGE)));
    }

    private function empty_pagination(int $perPage): array
    {
        return [
            'page' => 1,
            'per_page' => $perPage,
            'total_items' => 0,
            'total_pages' => 0,
            'has_prev' => false,
            'has_next' => false,
            'from_item' => 0,
            'to_item' => 0,
        ];
    }

    private function with_no_store(\WP_REST_Response $response): \WP_REST_Response
    {
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');

        return $response;
    }

    private function maybe_auto_restore_storage_index(): void
    {
        $lock = new MSTV_Reindex_Lock();

        if (!$lock->acquire()) {
            return;
        }

        // Normal create/upload/move/delete operations keep the database in sync, so a full
        // recursive storage scan is only needed to self-heal an empty index (for example after
        // the database was reset or migrated without its records). Once the index is populated
        // we skip the scan, keeping it off the request path during normal use on large vaults.
        // The claim stays until it goes stale, which throttles repeated scans when every stored
        // file is rejected by the upload policy.
        if ($this->filesRepo->get_count() > 0 || $this->folderRepo->find_all() !== []) {
            return;
        }

        if (!$this->storage->has_reindexable_content()) {
            return;
        }

        $result = $this->storage->reindex_storage_records(
            $this->folderRepo,
            $this->filesRepo,
            $this->auth->get_current_user_id()
        );

        if (empty($result['success'])) {
            // Release the claim so the next request can retry the self-healing scan.
            $lock->release();
        }
    }

    public function get_settings(\WP_REST_Request $request): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'success' => true,
            'data' => [
                'allowed_extensions' => $this->settings->get_allowed_extensions(),
                'max_file_size' => $this->settings->get_max_file_size(),
                'max_file_size_formatted' => MSTV_Helpers::format_filesize($this->settings->get_max_file_size()),
                'log_enabled' => $this->settings->is_log_enabled(),
                'pdf_preview_enabled' => $this->settings->is_pdf_preview_enabled(),
                'remove_data_on_uninstall' => $this->settings->should_remove_data_on_uninstall(),
            ],
        ]);
    }

    public function update_settings(\WP_REST_Request $request): \WP_REST_Response
    {
        $settings = $request->get_json_params();

        if (isset($settings['allowed_extensions'])) {
            $allowedExtensions = $settings['allowed_extensions'];

            if (is_array($allowedExtensions)) {
                $allowedExtensions = implode(',', array_map(
                    static fn($extension): string => is_scalar($extension) ? trim((string) $extension) : '',
                    $allowedExtensions
                ));
            }

            $this->settings->update(
                'mstv_allowed_extensions',
                $this->settings->sanitize_extensions(is_scalar($allowedExtensions) ? (string) $allowedExtensions : '')
            );
        }

        if (isset($settings['max_file_size'])) {
            $this->settings->update(
                'mstv_max_file_size',
                $this->settings->clamp_max_file_size(absint($settings['max_file_size']))
            );
        }

        if (isset($settings['log_enabled'])) {
            $this->settings->update('mstv_log_enabled', wp_validate_boolean($settings['log_enabled']));
        }

        if (isset($settings['pdf_preview_enabled'])) {
            $this->settings->update('mstv_pdf_preview_enabled', wp_validate_boolean($settings['pdf_preview_enabled']));
        }

        if (isset($settings['remove_data_on_uninstall'])) {
            $this->settings->update('mstv_remove_data_on_uninstall', wp_validate_boolean($settings['remove_data_on_uninstall']));
        }

        return new \WP_REST_Response(['success' => true]);
    }

    public function get_logs(\WP_REST_Request $request): \WP_REST_Response
    {
        $repo = new MSTV_Repository_Logs();
        $page = $this->get_page_param($request);
        $perPage = $this->get_per_page_param($request);
        $filters = $this->collect_log_filters($request);

        $logsPage = empty($filters)
            ? $repo->find_recent_paginated($page, $perPage)
            : $repo->find_filtered($filters, $page, $perPage);

        return new \WP_REST_Response([
            'success' => true,
            'data' => [
                'items' => array_map([$this, 'format_log'], $logsPage['items']),
                'pagination' => $logsPage['pagination'],
            ],
        ]);
    }

    private function collect_log_filters(\WP_REST_Request $request): array
    {
        $filters = [];

        foreach (['date_from', 'date_to', 'action', 'file_type'] as $key) {
            $value = $request->get_param($key);
            if (is_string($value) && $value !== '') {
                $filters[$key] = sanitize_text_field($value);
            }
        }

        $userId = $request->get_param('user_id');
        if ($userId !== null && $userId !== '') {
            $filters['user_id'] = absint($userId);
        }

        $folderId = $request->get_param('folder_id');
        if ($folderId !== null && $folderId !== '') {
            $filters['folder_id'] = absint($folderId);
        }

        return $filters;
    }

    public function search_users(\WP_REST_Request $request): \WP_REST_Response
    {
        $query = sanitize_text_field($request->get_param('q'));

        if (strlen($query) < 2) {
            return new \WP_REST_Response([
                'success' => true,
                'data' => [],
            ]);
        }

        $users = get_users([
            'search' => "*{$query}*",
            'search_columns' => ['user_login', 'display_name'],
            'number' => 10,
            'orderby' => 'display_name',
            'order' => 'ASC',
        ]);

        $formatted = array_map(function ($user) {
            return [
                'id' => $user->ID,
                'login' => $user->user_login,
                'display_name' => $user->display_name,
                'avatar' => get_avatar_url($user->ID, ['size' => 32]),
            ];
        }, $users);

        return new \WP_REST_Response([
            'success' => true,
            'data' => $formatted,
        ]);
    }

    public function export_all(\WP_REST_Request $request): void
    {
        $export = new MSTV_Export(
            $this->storage,
            $this->filesRepo,
            $this->folderRepo,
            $this->auth,
            $this->permissions
        );

        $export->export_all();
    }

    public function export_folder(\WP_REST_Request $request): void
    {
        $folderId = (int) $request->get_param('id');

        $export = new MSTV_Export(
            $this->storage,
            $this->filesRepo,
            $this->folderRepo,
            $this->auth,
            $this->permissions
        );

        $export->export_folder($folderId);
    }

    private function format_folder(object $folder): array
    {
        return [
            'id' => (int) $folder->id,
            'parent_id' => $folder->parent_id ? (int) $folder->parent_id : null,
            'name' => $folder->name,
            'slug' => $folder->slug,
            'created_at' => $folder->created_at,
            'created_at_human' => MSTV_Helpers::human_time_diff_mysql($folder->created_at),
            'has_children' => $this->folderRepo->count_children((int) $folder->id) > 0,
            'has_rules' => isset($this->ruledFolderIds[(int) $folder->id]),
            'permissions' => $this->permissions_for((int) $folder->id),
        ];
    }

    private function format_file(object $files): array
    {
        $runtime = $this->get_file_runtime_state($files);

        $previewable = $runtime['exists_on_disk'] && $this->preview->can_preview((object) [
            'extension' => $files->extension,
            'mime_type' => $runtime['mime_type'],
        ]);

        return [
            'id' => (int) $files->id,
            'folder_id' => $files->folder_id ? (int) $files->folder_id : null,
            'original_name' => $files->original_name,
            'display_name' => MSTV_Helpers::resolve_file_display_name((string) $files->display_name, (string) $files->original_name),
            'extension' => $files->extension,
            'mime_type' => $runtime['mime_type'],
            'file_size' => $runtime['file_size'],
            'file_size_formatted' => MSTV_Helpers::format_filesize($runtime['file_size']),
            'icon' => MSTV_Helpers::get_file_icon($files->extension),
            'exists_on_disk' => $runtime['exists_on_disk'],
            'is_previewable' => $previewable,
            'is_image' => $runtime['exists_on_disk'] && strpos($runtime['mime_type'], 'image/') === 0,
            'preview_url' => $previewable ? $this->preview->get_preview_url((int) $files->id) : null,
            'download_url' => $runtime['exists_on_disk'] ? $this->download->get_download_url((int) $files->id) : null,
            'created_at' => $files->created_at,
            'created_at_human' => MSTV_Helpers::human_time_diff_mysql($files->created_at),
            'created_by' => (int) $files->created_by,
        ];
    }

    private function get_file_runtime_state(object $files): array
    {
        // Trust the metadata persisted at upload/reindex time for listing performance.
        // A single existence check keeps the "missing from storage" indicator accurate
        // without a per-file MIME read (finfo) and extra path resolutions, which would
        // otherwise run for every row on a page (up to 200) and become the dominant cost
        // on network-backed or large storage.
        $filesystem = $this->storage->get_filesystem();
        $relativePath = (string) $files->relative_path;

        return [
            'exists_on_disk' => $filesystem->is_file($relativePath),
            'mime_type' => (string) $files->mime_type,
            'file_size' => (int) $files->file_size,
        ];
    }

    private function format_log(object $log): array
    {
        return [
            'id' => (int) $log->id,
            'user_id' => (int) $log->user_id,
            'user_login' => $log->user_login ?? '',
            'action' => $log->action,
            'target_type' => $log->target_type,
            'target_id' => $log->target_id ? (int) $log->target_id : null,
            'context' => json_decode($log->context ?? '{}', true),
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at,
            'created_at_human' => MSTV_Helpers::human_time_diff_mysql($log->created_at),
        ];
    }
}
