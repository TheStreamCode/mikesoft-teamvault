<?php

defined('ABSPATH') || exit;

$mstv_interface_language = (string) get_option('mstv_interface_language', 'auto');
$mstv_use_user_whitelist = (bool) get_option('mstv_use_user_whitelist', false);
$mstv_allowed_users = get_option('mstv_allowed_users', []);
$mstv_allowed_extensions = implode(',', $settings->get_allowed_extensions());
$mstv_max_file_size = $settings->get_effective_max_file_size();
$mstv_pdf_preview_enabled = (bool) get_option('mstv_pdf_preview_enabled', true);
$mstv_log_enabled = (bool) get_option('mstv_log_enabled', true);
$mstv_trash_enabled = (bool) get_option('mstv_trash_enabled', true);
$mstv_trash_retention_days = (int) get_option('mstv_trash_retention_days', 30);
if (!in_array($mstv_trash_retention_days, MSTV_Trash::RETENTION_CHOICES, true)) {
    $mstv_trash_retention_days = 30;
}
$mstv_versioning_enabled = (bool) get_option(MSTV_File_Versions::OPTION_ENABLED, false);
$mstv_versioning_retention = (int) get_option(MSTV_File_Versions::OPTION_RETENTION, 5);
if (!in_array($mstv_versioning_retention, MSTV_File_Versions::RETENTION_CHOICES, true)) {
    $mstv_versioning_retention = 5;
}
$mstv_remove_data_on_uninstall = (bool) get_option('mstv_remove_data_on_uninstall', false);
$mstv_settings_saved = get_transient('mstv_settings_saved_' . get_current_user_id());
$mstv_settings_error = get_transient('mstv_settings_error_' . get_current_user_id());
$mstv_settings_saved_message = is_string($mstv_settings_saved) && $mstv_settings_saved !== ''
    ? $mstv_settings_saved
    : __('Settings saved successfully.', 'mikesoft-teamvault');

if (!empty($mstv_settings_saved)) {
    delete_transient('mstv_settings_saved_' . get_current_user_id());
}

if ($mstv_settings_error !== false) {
    delete_transient('mstv_settings_error_' . get_current_user_id());
}

$mstv_allowed_users = is_array($mstv_allowed_users) ? $mstv_allowed_users : [];
$mstv_current_storage_path = $settings->get_storage_path();
$mstv_roles_with_capability = MSTV_Capabilities::get_roles_with_capability();
$mstv_max_server_upload_size = $settings->get_server_max_upload_size();

$mstv_settings_nav = [
    ['id' => 'mstv-settings-language', 'label' => __('Interface language', 'mikesoft-teamvault'), 'accent' => 'marigold'],
    ['id' => 'mstv-settings-access', 'label' => __('User Access', 'mikesoft-teamvault'), 'accent' => 'coral'],
    ['id' => 'mstv-settings-files', 'label' => __('Files', 'mikesoft-teamvault'), 'accent' => 'sky'],
    ['id' => 'mstv-settings-preview', 'label' => __('Preview', 'mikesoft-teamvault'), 'accent' => 'mocha'],
    ['id' => 'mstv-settings-log', 'label' => __('Log', 'mikesoft-teamvault'), 'accent' => 'blue'],
    ['id' => 'mstv-settings-trash', 'label' => __('Trash', 'mikesoft-teamvault'), 'accent' => 'saffron'],
    ['id' => 'mstv-settings-versioning', 'label' => __('Versioning', 'mikesoft-teamvault'), 'accent' => 'vermillion'],
    ['id' => 'mstv-settings-maintenance', 'label' => __('Maintenance', 'mikesoft-teamvault'), 'accent' => 'graphite'],
    ['id' => 'mstv-settings-uninstall', 'label' => __('Uninstall', 'mikesoft-teamvault'), 'accent' => 'danger'],
];
?>
<div class="pdm-wrapper pdm-settings-wrapper">
    <?php if (!empty($mstv_settings_saved)) : ?>
        <div class="pdm-notice pdm-notice-success">
            <?php echo esc_html($mstv_settings_saved_message); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($mstv_settings_error)) : ?>
        <div class="pdm-notice pdm-notice-error">
            <?php echo esc_html((string) $mstv_settings_error); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($cleanup_result) && isset($cleanup_result['deleted_count'])) : ?>
        <div class="pdm-notice pdm-notice-success">
            <?php
            echo esc_html(
                sprintf(
                    /* translators: %d: number of deleted orphaned records. */
                    __('Cleanup completed. Removed %d orphaned file records.', 'mikesoft-teamvault'),
                    (int) $cleanup_result['deleted_count']
                )
            );
            ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($reindex_result) && !empty($reindex_result['success'])) : ?>
        <div class="pdm-notice pdm-notice-success">
            <?php
            echo esc_html(
                sprintf(
                    /* translators: 1: folder count, 2: file count. */
                    __('Reindex completed. Restored %1$d folders and %2$d files from storage.', 'mikesoft-teamvault'),
                    (int) ($reindex_result['folders_created'] ?? 0),
                    (int) ($reindex_result['files_created'] ?? 0)
                )
            );
            if (!empty($reindex_result['files_skipped'])) {
                echo ' ';
                echo esc_html(
                    sprintf(
                        /* translators: %d: skipped file count. */
                        __('Skipped %d unsafe or disallowed files.', 'mikesoft-teamvault'),
                        (int) $reindex_result['files_skipped']
                    )
                );
            }
            ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($reindex_result) && empty($reindex_result['success']) && !empty($reindex_result['error'])) : ?>
        <div class="pdm-notice pdm-notice-error">
            <?php echo esc_html((string) $reindex_result['error']); ?>
        </div>
    <?php endif; ?>

    <?php
    $mstv_page_title = __('TeamVault Settings', 'mikesoft-teamvault');
    $mstv_page_description = __('Configure the plugin options for private document management.', 'mikesoft-teamvault');
    $mstv_page_accent = 'peach';
    $mstv_page_class = 'pdm-settings-header';
    $mstv_page_title_class = 'pdm-settings-title';
    $mstv_page_desc_class = 'pdm-settings-desc';
    include __DIR__ . '/partials/page-header.php';
    ?>

    <div class="tv-settings-layout">
        <nav class="tv-settings-nav" aria-label="<?php echo esc_attr__('TeamVault Settings', 'mikesoft-teamvault'); ?>">
            <?php foreach ($mstv_settings_nav as $mstv_nav_item) : ?>
                <a href="#<?php echo esc_attr($mstv_nav_item['id']); ?>" data-accent="<?php echo esc_attr($mstv_nav_item['accent']); ?>">
                    <?php echo esc_html($mstv_nav_item['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="tv-settings-main">
            <form id="mstv-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pdm-settings-form">
                <input type="hidden" name="action" value="mstv_save_settings">
                <?php wp_nonce_field('mstv_settings_nonce', 'mstv_settings_nonce'); ?>

        <section class="pdm-settings-section tv-card" id="mstv-settings-language" data-accent="marigold">
            <h2 class="pdm-section-title"><?php esc_html_e('Interface language', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="screen-reader-text" for="mstv_interface_language">
                    <?php esc_html_e('Interface language', 'mikesoft-teamvault'); ?>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('Choose the plugin interface language. Automatic follows the WordPress language.', 'mikesoft-teamvault'); ?></p>
                <select id="mstv_interface_language" name="mstv_interface_language" class="pdm-select">
                    <option value="auto" <?php selected($mstv_interface_language, 'auto'); ?>><?php esc_html_e('Automatic (match WordPress language)', 'mikesoft-teamvault'); ?></option>
                    <option value="en" <?php selected($mstv_interface_language, 'en'); ?>><?php esc_html_e('English', 'mikesoft-teamvault'); ?></option>
                    <option value="it" <?php selected($mstv_interface_language, 'it'); ?>><?php esc_html_e('Italian', 'mikesoft-teamvault'); ?></option>
                    <option value="fr" <?php selected($mstv_interface_language, 'fr'); ?>><?php esc_html_e('French', 'mikesoft-teamvault'); ?></option>
                    <option value="es" <?php selected($mstv_interface_language, 'es'); ?>><?php esc_html_e('Spanish', 'mikesoft-teamvault'); ?></option>
                    <option value="de" <?php selected($mstv_interface_language, 'de'); ?>><?php esc_html_e('German', 'mikesoft-teamvault'); ?></option>
                </select>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-access" data-accent="coral">
            <h2 class="pdm-section-title"><?php esc_html_e('User Access', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label">
                    <input
                        type="checkbox"
                        id="mstv_use_user_whitelist"
                        name="mstv_use_user_whitelist"
                        value="1"
                        <?php checked($mstv_use_user_whitelist, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Limit access to specific users', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('If enabled, users still need the plugin capability and must also be present in this list. Include your current account before saving to avoid locking yourself out.', 'mikesoft-teamvault'); ?></p>
            </div>

            <div class="pdm-field pdm-user-whitelist-field<?php echo $mstv_use_user_whitelist ? '' : ' pdm-hidden'; ?>">
                <label class="pdm-field-label"><?php esc_html_e('Authorized users', 'mikesoft-teamvault'); ?></label>

                <div class="pdm-user-search">
                    <input
                        type="text"
                        id="pdm-user-search"
                        class="pdm-input"
                        placeholder="<?php echo esc_attr__('Search users...', 'mikesoft-teamvault'); ?>"
                        autocomplete="off"
                    >
                    <div id="pdm-user-results" class="pdm-user-results"></div>
                </div>

                <div id="pdm-allowed-users" class="pdm-allowed-users">
                    <?php foreach ($mstv_allowed_users as $mstv_user_id) : ?>
                        <?php $mstv_user = get_user_by('id', $mstv_user_id); ?>
                        <?php if ($mstv_user) : ?>
                            <div class="pdm-user-tag" data-user-id="<?php echo esc_attr($mstv_user_id); ?>">
                                <span class="pdm-user-name"><?php echo esc_html($mstv_user->display_name . ' (' . $mstv_user->user_login . ')'); ?></span>
                                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-remove-user" title="<?php echo esc_attr__('Remove', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Remove', 'mikesoft-teamvault'); ?>">
                                    <?php echo wp_kses(MSTV_Icons::svg('x', ['size' => 14]), MSTV_Icons::allowed_html()); ?>
                                </button>
                                <input type="hidden" name="mstv_allowed_users[]" value="<?php echo esc_attr($mstv_user_id); ?>">
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <p id="pdm-no-users" class="pdm-field-desc<?php echo empty($mstv_allowed_users) ? '' : ' pdm-hidden'; ?>">
                    <?php esc_html_e('No users selected', 'mikesoft-teamvault'); ?>
                </p>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-files" data-accent="sky">
            <h2 class="pdm-section-title"><?php esc_html_e('Files', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-field-label" for="mstv_allowed_extensions">
                    <?php esc_html_e('Allowed extensions', 'mikesoft-teamvault'); ?>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('Comma-separated list of allowed file extensions for upload.', 'mikesoft-teamvault'); ?></p>
                <textarea
                    id="mstv_allowed_extensions"
                    name="mstv_allowed_extensions"
                    class="pdm-textarea"
                    rows="3"
                ><?php echo esc_textarea($mstv_allowed_extensions); ?></textarea>
            </div>

            <div class="pdm-field">
                <label class="pdm-field-label" for="mstv_max_file_size">
                    <?php esc_html_e('Maximum file size (bytes)', 'mikesoft-teamvault'); ?>
                </label>
                <p class="pdm-field-desc">
                    <?php esc_html_e('Maximum size allowed for each file.', 'mikesoft-teamvault'); ?>
                    <br>
                    <?php esc_html_e('Current:', 'mikesoft-teamvault'); ?>
                    <strong><?php echo esc_html(MSTV_Helpers::format_filesize($mstv_max_file_size)); ?></strong>
                    -
                    <?php esc_html_e('Server limit:', 'mikesoft-teamvault'); ?>
                    <strong><?php echo esc_html(MSTV_Helpers::format_filesize($mstv_max_server_upload_size)); ?></strong>
                </p>
                <input
                    type="number"
                    id="mstv_max_file_size"
                    name="mstv_max_file_size"
                    class="pdm-input"
                    value="<?php echo esc_attr((string) $mstv_max_file_size); ?>"
                    min="1"
<?php if ($mstv_max_server_upload_size > 0) : ?>
                    max="<?php echo esc_attr((string) $mstv_max_server_upload_size); ?>"
<?php endif; ?>
                >
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-preview" data-accent="mocha">
            <h2 class="pdm-section-title"><?php esc_html_e('Preview', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label">
                    <input
                        type="checkbox"
                        id="mstv_pdf_preview_enabled"
                        name="mstv_pdf_preview_enabled"
                        value="1"
                        <?php checked($mstv_pdf_preview_enabled, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Enable inline PDF preview', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('If enabled, PDFs will be displayed directly in the browser. Some browsers may not support this feature.', 'mikesoft-teamvault'); ?></p>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-log" data-accent="blue">
            <h2 class="pdm-section-title"><?php esc_html_e('Log', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label">
                    <input
                        type="checkbox"
                        id="mstv_log_enabled"
                        name="mstv_log_enabled"
                        value="1"
                        <?php checked($mstv_log_enabled, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Enable activity log', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('Record upload, download, delete and move operations for files.', 'mikesoft-teamvault'); ?></p>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-trash" data-accent="saffron">
            <h2 class="pdm-section-title"><?php esc_html_e('Trash', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label">
                    <input
                        type="checkbox"
                        id="mstv_trash_enabled"
                        name="mstv_trash_enabled"
                        value="1"
                        <?php checked($mstv_trash_enabled, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Enable trash', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('Keep deleted files recoverable for a limited time.', 'mikesoft-teamvault'); ?></p>
            </div>

            <div class="pdm-field">
                <label class="pdm-field-label" for="mstv_trash_retention_days">
                    <?php esc_html_e('Retention (days)', 'mikesoft-teamvault'); ?>
                </label>
                <select id="mstv_trash_retention_days" name="mstv_trash_retention_days" class="pdm-select">
                    <option value="7" <?php selected($mstv_trash_retention_days, 7); ?>>7</option>
                    <option value="30" <?php selected($mstv_trash_retention_days, 30); ?>>30</option>
                    <option value="90" <?php selected($mstv_trash_retention_days, 90); ?>>90</option>
                    <option value="0" <?php selected($mstv_trash_retention_days, 0); ?>><?php esc_html_e('Never', 'mikesoft-teamvault'); ?></option>
                </select>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-versioning" data-accent="vermillion">
            <h2 class="pdm-section-title"><?php esc_html_e('Versioning', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label">
                    <input
                        type="checkbox"
                        id="mstv_versioning_enabled"
                        name="mstv_versioning_enabled"
                        value="1"
                        <?php checked($mstv_versioning_enabled, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Enable versioning', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc"><?php esc_html_e('Keep previous versions when a file is replaced.', 'mikesoft-teamvault'); ?></p>
            </div>

            <div class="pdm-field">
                <label class="pdm-field-label" for="mstv_versioning_retention">
                    <?php esc_html_e('Versions to keep', 'mikesoft-teamvault'); ?>
                </label>
                <select id="mstv_versioning_retention" name="mstv_versioning_retention" class="pdm-select">
                    <?php foreach (MSTV_File_Versions::RETENTION_CHOICES as $mstv_retention_choice) : ?>
                        <option value="<?php echo esc_attr((string) $mstv_retention_choice); ?>" <?php selected($mstv_versioning_retention, $mstv_retention_choice); ?>>
                            <?php echo esc_html((string) $mstv_retention_choice); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </section>

        <section class="pdm-settings-section tv-card" id="mstv-settings-maintenance" data-accent="graphite">
            <h2 class="pdm-section-title"><?php esc_html_e('Maintenance', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-field-label"><?php esc_html_e('Orphaned file records', 'mikesoft-teamvault'); ?></label>
                <p class="pdm-field-desc">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %d: number of orphaned records. */
                            __('Found %d database records whose files are missing from the private storage directory.', 'mikesoft-teamvault'),
                            (int) $orphaned_files_count
                        )
                    );
                    ?>
                </p>
                <p class="pdm-field-desc"><?php esc_html_e('Use cleanup after a local migration if the private storage folder was not copied.', 'mikesoft-teamvault'); ?></p>
                <div class="pdm-inline-form pdm-maintenance-form">
                    <button type="submit" form="mstv-cleanup-orphans-form" class="pdm-btn pdm-btn-secondary" <?php disabled((int) $orphaned_files_count, 0); ?>>
                        <?php esc_html_e('Clean orphaned records', 'mikesoft-teamvault'); ?>
                    </button>
                </div>
            </div>

            <div class="pdm-field">
                <label class="pdm-field-label"><?php esc_html_e('Reindex storage', 'mikesoft-teamvault'); ?></label>
                <p class="pdm-field-desc"><?php esc_html_e('Restore folder and file records that still exist on disk but are missing from the database.', 'mikesoft-teamvault'); ?></p>
                <p class="pdm-field-desc"><?php esc_html_e('Use this after an incomplete uninstall or a migration where the storage directory remained available.', 'mikesoft-teamvault'); ?></p>
                <div class="pdm-inline-form pdm-maintenance-form">
                    <button type="submit" form="mstv-reindex-storage-form" class="pdm-btn pdm-btn-secondary">
                        <?php esc_html_e('Reindex storage', 'mikesoft-teamvault'); ?>
                    </button>
                </div>
            </div>
        </section>

        <section class="pdm-settings-section pdm-settings-section--danger tv-card tv-card--danger" id="mstv-settings-uninstall" data-accent="danger">
            <h2 class="pdm-section-title"><?php esc_html_e('Uninstall', 'mikesoft-teamvault'); ?></h2>

            <div class="pdm-field">
                <label class="pdm-checkbox-label pdm-checkbox-label--danger">
                    <input
                        type="checkbox"
                        id="mstv_remove_data_on_uninstall"
                        name="mstv_remove_data_on_uninstall"
                        value="1"
                        <?php checked($mstv_remove_data_on_uninstall, true); ?>
                    >
                    <span class="pdm-checkbox-text"><?php esc_html_e('Delete all data on uninstall', 'mikesoft-teamvault'); ?></span>
                </label>
                <p class="pdm-field-desc">
                    <strong><?php esc_html_e('Warning:', 'mikesoft-teamvault'); ?></strong>
                    <?php esc_html_e('If enabled, uninstalling the plugin will remove all files, folders, logs and settings. This action is irreversible.', 'mikesoft-teamvault'); ?>
                </p>
            </div>
        </section>

    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="mstv-cleanup-orphans-form" class="pdm-maintenance-form-source">
        <input type="hidden" name="action" value="mstv_cleanup_orphans">
        <?php wp_nonce_field('mstv_cleanup_orphans', 'mstv_cleanup_orphans_nonce'); ?>
    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="mstv-reindex-storage-form" class="pdm-maintenance-form-source">
        <input type="hidden" name="action" value="mstv_reindex_storage">
        <?php wp_nonce_field('mstv_reindex_storage', 'mstv_reindex_storage_nonce'); ?>
    </form>

    <div class="pdm-settings-info tv-card tv-card--midnight">
        <h3><?php esc_html_e('Information', 'mikesoft-teamvault'); ?></h3>
        <ul>
            <li><strong><?php esc_html_e('Plugin version:', 'mikesoft-teamvault'); ?></strong> <?php echo esc_html(MSTV_VERSION); ?></li>
            <li><strong><?php esc_html_e('Interface language', 'mikesoft-teamvault'); ?>:</strong> <?php echo esc_html($mstv_interface_language); ?></li>
            <li><strong><?php esc_html_e('Storage directory:', 'mikesoft-teamvault'); ?></strong> <?php echo esc_html($mstv_current_storage_path); ?></li>
            <li><strong><?php esc_html_e('Required capability:', 'mikesoft-teamvault'); ?></strong> <code>manage_private_documents</code></li>
            <li><strong><?php esc_html_e('Authorized roles:', 'mikesoft-teamvault'); ?></strong> <?php echo esc_html(implode(', ', $mstv_roles_with_capability)); ?></li>
            <li>
                <strong><?php esc_html_e('Support the project:', 'mikesoft-teamvault'); ?></strong>
                <a href="https://github.com/sponsors/TheStreamCode" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Sponsor TeamVault on GitHub', 'mikesoft-teamvault'); ?> &hearts;
                </a>
                &middot;
                <a href="https://buymeacoffee.com/mikesoft" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Buy me a coffee', 'mikesoft-teamvault'); ?>
                </a>
                — <?php esc_html_e('TeamVault is free and all governance features are included at no cost. Sponsorships keep development going.', 'mikesoft-teamvault'); ?>
            </li>
        </ul>
    </div>

    <div class="pdm-settings-actions">
        <button type="submit" form="mstv-settings-form" class="pdm-btn pdm-btn-primary">
            <?php esc_html_e('Save Settings', 'mikesoft-teamvault'); ?>
        </button>
    </div>
        </div>
    </div>
</div>
