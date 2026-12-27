<?php

defined('ABSPATH') || exit;

class MSTV_Assets
{
    private MSTV_Settings $settings;

    public function __construct(MSTV_Settings $settings)
    {
        $this->settings = $settings;
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_filter('admin_body_class', [$this, 'add_admin_body_class']);
    }

    /**
     * Mark every TeamVault screen so admin.css can drop the WordPress admin chrome
     * (the footer band and the wrapper gaps) from all plugin pages, not just the
     * full-viewport File Manager.
     *
     * @param string $classes Space-separated admin body classes.
     * @return string
     */
    public function add_admin_body_class($classes): string
    {
        $classes = is_string($classes) ? trim($classes) : '';

        if (!$this->is_teamvault_screen()) {
            return $classes;
        }

        return $classes === '' ? 'pdm-admin-page' : $classes . ' pdm-admin-page';
    }

    private function is_teamvault_screen(): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen !== null
            && isset($screen->id)
            && strpos((string) $screen->id, 'mikesoft-teamvault') !== false;
    }

    public function enqueue_assets(string $hook): void
    {
        if (!$this->is_teamvault_screen()) {
            return;
        }

        wp_enqueue_style(
            'mstv-admin',
            MSTV_PLUGIN_URL . 'assets/css/admin.css',
            [],
            MSTV_VERSION
        );

        // admin-app is split across helper + icon + core + governance + app files
        // loaded in order: helpers expose window.PDMHelpers (pure, node-testable),
        // icons expose window.PDMIcons (Lucide subset), then core (state + file
        // browser + shared utilities) exposes window.PDM, then governance and the
        // settings/export/bootstrap layer augment it via Object.assign.
        wp_enqueue_script(
            'mstv-admin-helpers',
            MSTV_PLUGIN_URL . 'assets/js/admin-app-helpers.js',
            [],
            MSTV_VERSION,
            true
        );

        wp_enqueue_script(
            'mstv-admin-icons',
            MSTV_PLUGIN_URL . 'assets/js/admin-app-icons.js',
            [],
            MSTV_VERSION,
            true
        );

        wp_enqueue_script(
            'mstv-admin-core',
            MSTV_PLUGIN_URL . 'assets/js/admin-app-core.js',
            ['mstv-admin-helpers', 'mstv-admin-icons'],
            MSTV_VERSION,
            true
        );

        wp_enqueue_script(
            'mstv-admin-governance',
            MSTV_PLUGIN_URL . 'assets/js/admin-app-governance.js',
            ['mstv-admin-core'],
            MSTV_VERSION,
            true
        );

        wp_enqueue_script(
            'mstv-admin',
            MSTV_PLUGIN_URL . 'assets/js/admin-app.js',
            ['mstv-admin-governance'],
            MSTV_VERSION,
            true
        );

        wp_enqueue_script(
            'mstv-admin-notices',
            MSTV_PLUGIN_URL . 'assets/js/admin-notice-dismiss.js',
            [],
            MSTV_VERSION,
            true
        );

        wp_localize_script('mstv-admin-notices', 'mstvNoticeData', [
            'dismissNonce' => wp_create_nonce('mstv_dismiss_storage_notice'),
        ]);

        // Localized onto the first script so mstvConfig exists before admin-app-core
        // evaluates its state initializer (which reads mstvConfig.browserPerPage).
        wp_localize_script('mstv-admin-core', 'mstvConfig', [
            'restUrl' => trailingslashit(rest_url('mstv/v1')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'actionUrl' => admin_url('admin-post.php'),
            'streamNonce' => wp_create_nonce('mstv_stream_action'),
            'exportSelectionNonce' => wp_create_nonce('mstv_export_selection'),
            'exportFilesNonce' => wp_create_nonce('mstv_export_files'),
            'auditCsvNonce' => wp_create_nonce('mstv_audit_csv'),
            'browserPerPage' => 50,
            'isAdmin' => current_user_can('manage_options'),
            'maxFileSize' => $this->get_effective_client_upload_limit(
                (int) $this->settings->get_max_file_size(),
                (string) ini_get('post_max_size'),
                (string) ini_get('upload_max_filesize')
            ),
            'i18n' => [
                'confirmDelete' => __('Are you sure you want to delete this item?', 'mikesoft-teamvault'),
                'confirmDeleteFolder' => __('Are you sure you want to delete this folder? It must be empty.', 'mikesoft-teamvault'),
                'uploadSuccess' => __('File uploaded successfully.', 'mikesoft-teamvault'),
                'uploadError' => __('Error while uploading the file.', 'mikesoft-teamvault'),
                'uploading' => __('Uploading...', 'mikesoft-teamvault'),
                'uploadCancelled' => __('Upload cancelled.', 'mikesoft-teamvault'),
                'fileTooLarge' => __('"{fileName}" ({fileSize}) exceeds the maximum allowed size of {maxSize}.', 'mikesoft-teamvault'),
                'deleteSuccess' => __('Item deleted successfully.', 'mikesoft-teamvault'),
                'deleteError' => __('Error while deleting.', 'mikesoft-teamvault'),
                'renameSuccess' => __('Renamed successfully.', 'mikesoft-teamvault'),
                'renameError' => __('Error while renaming.', 'mikesoft-teamvault'),
                'moveSuccess' => __('File moved successfully.', 'mikesoft-teamvault'),
                'moveError' => __('Error while moving the file.', 'mikesoft-teamvault'),
                'folderMoveSuccess' => __('Folder moved successfully.', 'mikesoft-teamvault'),
                'folderMoveError' => __('Error while moving the folder.', 'mikesoft-teamvault'),
                'folderCreateSuccess' => __('Folder created successfully.', 'mikesoft-teamvault'),
                'folderCreateError' => __('Error while creating the folder.', 'mikesoft-teamvault'),
                'dragDropHere' => __('Drag files here to upload them', 'mikesoft-teamvault'),
                'or' => __('or', 'mikesoft-teamvault'),
                'browseFiles' => __('Browse files', 'mikesoft-teamvault'),
                'clearSelection' => __('Clear selection', 'mikesoft-teamvault'),
                'back' => __('Back', 'mikesoft-teamvault'),
                /* translators: %s: maximum upload size, for example "50 MB". */
                'uploadMaxSize' => __('Maximum file size: %s', 'mikesoft-teamvault'),
                /* translators: %s: comma-separated list of allowed file extensions. */
                'uploadAllowedTypes' => __('Allowed file types: %s', 'mikesoft-teamvault'),
                'confirmEmptyTrash' => __('Permanently delete all items in the trash? This cannot be undone.', 'mikesoft-teamvault'),
                'confirmPurgeTrash' => __('Permanently delete this item? This cannot be undone.', 'mikesoft-teamvault'),
                'emptyState' => __('This folder is empty', 'mikesoft-teamvault'),
                'emptyStateDesc' => __('Upload files or create a new folder to get started', 'mikesoft-teamvault'),
                'searchPlaceholder' => __('Search files...', 'mikesoft-teamvault'),
                'newFolder' => __('New folder', 'mikesoft-teamvault'),
                'rename' => __('Rename', 'mikesoft-teamvault'),
                'delete' => __('Delete', 'mikesoft-teamvault'),
                'download' => __('Download', 'mikesoft-teamvault'),
                'preview' => __('Preview', 'mikesoft-teamvault'),
                'move' => __('Move', 'mikesoft-teamvault'),
                'share' => __('Share', 'mikesoft-teamvault'),
                'shareCreate' => __('Create share link', 'mikesoft-teamvault'),
                'shareCreated' => __('Share link created.', 'mikesoft-teamvault'),
                'sharePassword' => __('Password (optional)', 'mikesoft-teamvault'),
                'shareExpiration' => __('Expiration', 'mikesoft-teamvault'),
                'shareMaxDownloads' => __('Maximum downloads (optional)', 'mikesoft-teamvault'),
                'shareNever' => __('Never', 'mikesoft-teamvault'),
                'shareHour' => __('1 hour', 'mikesoft-teamvault'),
                'shareDay' => __('24 hours', 'mikesoft-teamvault'),
                'shareWeek' => __('7 days', 'mikesoft-teamvault'),
                'shareMonth' => __('30 days', 'mikesoft-teamvault'),
                'shareCopy' => __('Share link', 'mikesoft-teamvault'),
                'shareError' => __('Error while creating the share link.', 'mikesoft-teamvault'),
                'shareCopyLink' => __('Copy link', 'mikesoft-teamvault'),
                'shareCopied' => __('Copied', 'mikesoft-teamvault'),
                'versionHistory' => __('Version history', 'mikesoft-teamvault'),
                'versionUpload' => __('Upload new version', 'mikesoft-teamvault'),
                'versionRestore' => __('Restore this version', 'mikesoft-teamvault'),
                'versionRestoreConfirm' => __('Restore this version? The current content will be saved as a new version.', 'mikesoft-teamvault'),
                'versionNone' => __('No previous versions.', 'mikesoft-teamvault'),
                'versionSaved' => __('Version saved.', 'mikesoft-teamvault'),
                'versionRestored' => __('Version restored.', 'mikesoft-teamvault'),
                'versionError' => __('Error while saving the version.', 'mikesoft-teamvault'),
                'cancel' => __('Cancel', 'mikesoft-teamvault'),
                'confirm' => __('Confirm', 'mikesoft-teamvault'),
                'close' => __('Close', 'mikesoft-teamvault'),
                'name' => __('Name', 'mikesoft-teamvault'),
                'size' => __('Size', 'mikesoft-teamvault'),
                'type' => __('Type', 'mikesoft-teamvault'),
                'availability' => __('Availability', 'mikesoft-teamvault'),
                'created' => __('Created', 'mikesoft-teamvault'),
                'folder' => __('Folder', 'mikesoft-teamvault'),
                'file' => __('File', 'mikesoft-teamvault'),
                'files' => __('files', 'mikesoft-teamvault'),
                'folders' => __('folders', 'mikesoft-teamvault'),
                'missing' => __('Missing', 'mikesoft-teamvault'),
                'selected' => __('selected', 'mikesoft-teamvault'),
                'gridView' => __('Grid view', 'mikesoft-teamvault'),
                'listView' => __('List view', 'mikesoft-teamvault'),
                'sortBy' => __('Sort by', 'mikesoft-teamvault'),
                'sortName' => __('Name', 'mikesoft-teamvault'),
                'sortDate' => __('Date', 'mikesoft-teamvault'),
                'sortSize' => __('Size', 'mikesoft-teamvault'),
                'sortAsc' => __('Ascending', 'mikesoft-teamvault'),
                'sortDesc' => __('Descending', 'mikesoft-teamvault'),
                'previous' => __('Previous', 'mikesoft-teamvault'),
                'next' => __('Next', 'mikesoft-teamvault'),
                'page' => __('Page', 'mikesoft-teamvault'),
                'of' => __('of', 'mikesoft-teamvault'),
                'results' => __('results', 'mikesoft-teamvault'),
                'rootFolder' => __('Home', 'mikesoft-teamvault'),
                'open' => __('Open', 'mikesoft-teamvault'),
                'status' => __('Status', 'mikesoft-teamvault'),
                'folderHasChildren' => __('Contains subfolders', 'mikesoft-teamvault'),
                'folderEmpty' => __('No subfolders', 'mikesoft-teamvault'),
                'expand' => __('Expand', 'mikesoft-teamvault'),
                'collapse' => __('Collapse', 'mikesoft-teamvault'),
                'selectItem' => __('Select a file or folder to view details', 'mikesoft-teamvault'),
                'viewOnlyHint' => __('You have view-only access in this folder.', 'mikesoft-teamvault'),
                'untitledFolder' => __('New folder', 'mikesoft-teamvault'),
                'moveTo' => __('Move to...', 'mikesoft-teamvault'),
                'selectDestination' => __('Select destination', 'mikesoft-teamvault'),
                'loading' => __('Loading...', 'mikesoft-teamvault'),
                'errorGeneric' => __('An error occurred. Please try again.', 'mikesoft-teamvault'),
                'sessionExpired' => __('Your session has expired. Reload the page to continue.', 'mikesoft-teamvault'),
                'noResults' => __('No results found', 'mikesoft-teamvault'),
                'searchNoResultsDesc' => __('Try a different keyword or clear the search.', 'mikesoft-teamvault'),
                'fileMissing' => __('File missing from storage', 'mikesoft-teamvault'),
                'fileMissingDesc' => __('This record exists in the database, but the binary file is missing from the private storage directory.', 'mikesoft-teamvault'),
                'fileMissingShort' => __('Missing from storage', 'mikesoft-teamvault'),
                'previewUnavailable' => __('Preview is not available for this file type.', 'mikesoft-teamvault'),
                'diskSpace' => __('Storage', 'mikesoft-teamvault'),
                'used' => __('Used', 'mikesoft-teamvault'),
                'free' => __('Free', 'mikesoft-teamvault'),
                'total' => __('Total', 'mikesoft-teamvault'),
                'storage' => __('Storage', 'mikesoft-teamvault'),
                'teamVault' => __('TeamVault', 'mikesoft-teamvault'),
                'usedByTeamVault' => __('Used by TeamVault', 'mikesoft-teamvault'),
                'otherUsage' => __('Other usage', 'mikesoft-teamvault'),
                'available' => __('Available', 'mikesoft-teamvault'),
                'availableVolume' => __('Available (volume)', 'mikesoft-teamvault'),
                'availableAccount' => __('Available (account)', 'mikesoft-teamvault'),
                'capacity' => __('Capacity', 'mikesoft-teamvault'),
                'capacityVolume' => __('Capacity (volume)', 'mikesoft-teamvault'),
                'capacityAccount' => __('Capacity (account)', 'mikesoft-teamvault'),
                'searchUsers' => __('Search users...', 'mikesoft-teamvault'),
                'noUsersSelected' => __('No users selected', 'mikesoft-teamvault'),
                'userNotFound' => __('User not found', 'mikesoft-teamvault'),
                'userAlreadyInList' => __('User is already in the list', 'mikesoft-teamvault'),
                'remove' => __('Remove', 'mikesoft-teamvault'),
                'export' => __('Export', 'mikesoft-teamvault'),
                'exportAll' => __('Export All', 'mikesoft-teamvault'),
                'exportFolder' => __('Export Folder', 'mikesoft-teamvault'),
                'exportAllDesc' => __('Create a ZIP archive with the full private document library.', 'mikesoft-teamvault'),
                'exportSelectedFolders' => __('Export Selected Folders', 'mikesoft-teamvault'),
                'exportSelectedFoldersDesc' => __('Choose one or more folders to include in the ZIP archive.', 'mikesoft-teamvault'),
                'exportNoFoldersSelected' => __('Select at least one folder to export.', 'mikesoft-teamvault'),
                'exporting' => __('Exporting...', 'mikesoft-teamvault'),
                'noFoldersAvailable' => __('No folders available for selective export.', 'mikesoft-teamvault'),
                'exportError' => __('Error during export', 'mikesoft-teamvault'),
                // Governance: folder permissions.
                'permissions' => __('Permissions', 'mikesoft-teamvault'),
                'folderRestricted' => __('Custom permissions', 'mikesoft-teamvault'),
                'permTitle' => __('Folder permissions', 'mikesoft-teamvault'),
                'permIntro' => __('Grant access to specific users or groups. With no rules, the folder follows the default access (capability and optional whitelist).', 'mikesoft-teamvault'),
                'permPrincipal' => __('User / Group', 'mikesoft-teamvault'),
                'permUser' => __('User', 'mikesoft-teamvault'),
                'permGroup' => __('Group', 'mikesoft-teamvault'),
                'permView' => __('View', 'mikesoft-teamvault'),
                'permUpload' => __('Upload', 'mikesoft-teamvault'),
                'permDownload' => __('Download', 'mikesoft-teamvault'),
                'permDelete' => __('Delete', 'mikesoft-teamvault'),
                'permManage' => __('Manage', 'mikesoft-teamvault'),
                'permNoRules' => __('No explicit rules. Default access applies.', 'mikesoft-teamvault'),
                'permNoGroups' => __('No groups available', 'mikesoft-teamvault'),
                'permAdd' => __('Add', 'mikesoft-teamvault'),
                'permReset' => __('Reset', 'mikesoft-teamvault'),
                'permResetConfirm' => __('Remove all permission rules for this folder?', 'mikesoft-teamvault'),
                'permSave' => __('Save permissions', 'mikesoft-teamvault'),
                'permSaved' => __('Permissions updated.', 'mikesoft-teamvault'),
                'permAlreadyAdded' => __('This user or group is already in the list.', 'mikesoft-teamvault'),
                'permDefaultOpenWarning' => __('Heads up: some folders have rules but the Home (root) folder has none. Any folder without a rule in its parent chain stays accessible to every vault user. Add a rule on Home to restrict the default access.', 'mikesoft-teamvault'),
                'permConfigureHome' => __('Configure Home permissions', 'mikesoft-teamvault'),
                'permHomeHint' => __('Only listed users and groups can access Home and folders without their own rules. Grant View and Download to those who should keep access; administrators always keep full access.', 'mikesoft-teamvault'),
                // Governance: groups.
                'groupsEmpty' => __('No groups yet. Create one to organize document access.', 'mikesoft-teamvault'),
                'groupsMember' => __('member', 'mikesoft-teamvault'),
                'groupsMembers' => __('members', 'mikesoft-teamvault'),
                'groupsMembersLabel' => __('Members', 'mikesoft-teamvault'),
                'groupsName' => __('Group name', 'mikesoft-teamvault'),
                'groupsDescription' => __('Description', 'mikesoft-teamvault'),
                'groupsNew' => __('New group', 'mikesoft-teamvault'),
                'groupsEdit' => __('Edit group', 'mikesoft-teamvault'),
                'groupsNameRequired' => __('The group name cannot be empty.', 'mikesoft-teamvault'),
                'groupsSaved' => __('Group saved.', 'mikesoft-teamvault'),
                'groupsDeleteConfirm' => __('Delete this group? Members and its folder permissions will be removed.', 'mikesoft-teamvault'),
                'groupsDeleted' => __('Group deleted.', 'mikesoft-teamvault'),
                // Governance: quotas.
                'quotasEmpty' => __('No quotas set. All users have unlimited storage.', 'mikesoft-teamvault'),
                'quotasLimit' => __('Limit', 'mikesoft-teamvault'),
                'quotasUsed' => __('Used', 'mikesoft-teamvault'),
                'quotasSave' => __('Save quotas', 'mikesoft-teamvault'),
                'quotasSaved' => __('Quotas updated.', 'mikesoft-teamvault'),
                // Governance: reports.
                'reportEvents' => __('Events', 'mikesoft-teamvault'),
                'reportLastAccess' => __('Last access', 'mikesoft-teamvault'),
                // Governance: notifications.
                'notifEnable' => __('Enable email notifications', 'mikesoft-teamvault'),
                'notifEvents' => __('Events', 'mikesoft-teamvault'),
                'notifRecipients' => __('Recipients', 'mikesoft-teamvault'),
                'notifAdmins' => __('All administrators', 'mikesoft-teamvault'),
                'notifFolderAware' => __('Only notify people who can access the folder', 'mikesoft-teamvault'),
                'notifUsers' => __('Specific users', 'mikesoft-teamvault'),
                'notifGroups' => __('Groups', 'mikesoft-teamvault'),
                'notifAccessDenied' => __('Access denied', 'mikesoft-teamvault'),
                'notifSave' => __('Save notifications', 'mikesoft-teamvault'),
                'notifSaved' => __('Notification settings saved.', 'mikesoft-teamvault'),
            ],
        ]);
    }

    private function get_effective_client_upload_limit(int $pluginLimit, string $postMaxSize, string $uploadMaxFilesize): int
    {
        $limits = array_filter([
            $pluginLimit,
            $this->parse_php_size($postMaxSize),
            $this->parse_php_size($uploadMaxFilesize),
        ]);

        return !empty($limits) ? min($limits) : $pluginLimit;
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
}
