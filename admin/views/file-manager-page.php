<?php

defined('ABSPATH') || exit;

$mstv_allowed_extensions = $settings->get_allowed_extensions();
$mstv_accept_attribute = implode(',', array_map(static fn($ext) => '.' . $ext, $mstv_allowed_extensions));
$mstv_logo_src = MSTV_PLUGIN_URL . 'assets/logo-teamvault.svg';
?>
<div class="pdm-wrapper">
    <h1 class="screen-reader-text"><?php esc_html_e('File Manager', 'mikesoft-teamvault'); ?></h1>
    <div class="pdm-app" id="pdm-app">
        <div class="pdm-sidebar" id="pdm-sidebar">
            <div class="pdm-sidebar-header">
                <img class="pdm-sidebar-logo" src="<?php echo esc_url($mstv_logo_src); ?>" alt="TeamVault">
                <div class="pdm-sidebar-header-actions">
                    <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-sidebar-close" id="pdm-sidebar-close" title="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                        <?php echo wp_kses(MSTV_Icons::svg('x', ['size' => 20]), MSTV_Icons::allowed_html()); ?>
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-new-folder-btn" title="<?php echo esc_attr__('New folder', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('New folder', 'mikesoft-teamvault'); ?>">
                        <?php echo wp_kses(MSTV_Icons::svg('plus', ['size' => 20]), MSTV_Icons::allowed_html()); ?>
                    </button>
                </div>
            </div>
            <div class="pdm-sidebar-search">
                <input type="search" class="pdm-input" id="pdm-search-input" placeholder="<?php echo esc_attr__('Search files...', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Search files...', 'mikesoft-teamvault'); ?>">
            </div>
            <div class="pdm-folder-tree" id="pdm-folder-tree" role="tree" aria-label="<?php echo esc_attr__('Folders', 'mikesoft-teamvault'); ?>">
                <div class="pdm-loading">
                    <div class="pdm-spinner"></div>
                    <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
                </div>
            </div>
            <div class="pdm-storage-indicator" id="pdm-storage-indicator">
                <div class="pdm-storage-title"><?php esc_html_e('Storage', 'mikesoft-teamvault'); ?></div>
                <div class="pdm-storage-bar">
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--teamvault" id="pdm-storage-bar-teamvault" style="width: 0%;"></div>
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--other" id="pdm-storage-bar-other" style="width: 0%;"<?php echo current_user_can('manage_options') ? '' : ' hidden'; ?>></div>
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--free" id="pdm-storage-bar-free" style="width: 0%;"<?php echo current_user_can('manage_options') ? '' : ' hidden'; ?>></div>
                </div>
                <div class="pdm-storage-legend" aria-hidden="true"<?php echo current_user_can('manage_options') ? '' : ' hidden'; ?>>
                    <div class="pdm-storage-legend-item">
                        <span class="pdm-storage-legend-swatch pdm-storage-legend-swatch--teamvault"></span>
                        <span><?php esc_html_e('TeamVault', 'mikesoft-teamvault'); ?></span>
                    </div>
                    <div class="pdm-storage-legend-item">
                        <span class="pdm-storage-legend-swatch pdm-storage-legend-swatch--other"></span>
                        <span><?php esc_html_e('Other usage', 'mikesoft-teamvault'); ?></span>
                    </div>
                    <div class="pdm-storage-legend-item">
                        <span class="pdm-storage-legend-swatch pdm-storage-legend-swatch--free"></span>
                        <span><?php esc_html_e('Available', 'mikesoft-teamvault'); ?></span>
                    </div>
                </div>
                <span class="screen-reader-text" id="pdm-storage-summary" aria-live="polite"></span>
                <div class="pdm-storage-stats">
                    <div class="pdm-storage-stat">
                        <span class="pdm-storage-stat-value" id="pdm-storage-teamvault">--</span>
                        <span class="pdm-storage-stat-label"><?php esc_html_e('Used by TeamVault', 'mikesoft-teamvault'); ?></span>
                    </div>
                    <div class="pdm-storage-stat"<?php echo current_user_can('manage_options') ? '' : ' hidden'; ?>>
                        <span class="pdm-storage-stat-value" id="pdm-storage-free">--</span>
                        <span class="pdm-storage-stat-label" id="pdm-storage-free-label"><?php esc_html_e('Available (volume)', 'mikesoft-teamvault'); ?></span>
                    </div>
                    <div class="pdm-storage-stat"<?php echo current_user_can('manage_options') ? '' : ' hidden'; ?>>
                        <span class="pdm-storage-stat-value" id="pdm-storage-total">--</span>
                        <span class="pdm-storage-stat-label" id="pdm-storage-total-label"><?php esc_html_e('Capacity (volume)', 'mikesoft-teamvault'); ?></span>
                    </div>
                </div>
                <?php if (current_user_can('manage_options')) : ?>
                <p class="pdm-storage-note" id="pdm-storage-note-volume"><?php esc_html_e('Capacity and available space refer to the whole server volume and may be larger than your hosting account quota.', 'mikesoft-teamvault'); ?></p>
                <p class="pdm-storage-note" id="pdm-storage-note-account" hidden><?php esc_html_e('Account quota values; other usage includes WordPress, email, databases, and other account files.', 'mikesoft-teamvault'); ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="pdm-main">
            <div class="pdm-toolbar">
                <div class="pdm-toolbar-left">
                    <button type="button" class="pdm-btn pdm-btn-ghost pdm-sidebar-toggle" id="pdm-sidebar-toggle" aria-label="<?php echo esc_attr__('Folders', 'mikesoft-teamvault'); ?>" aria-expanded="false" aria-controls="pdm-sidebar">
                        <?php echo wp_kses(MSTV_Icons::svg('menu', ['size' => 20]), MSTV_Icons::allowed_html()); ?>
                    </button>
                    <nav class="pdm-breadcrumb" id="pdm-breadcrumb">
                        <a href="#" class="pdm-breadcrumb-item" data-folder-id="">
                            <?php echo wp_kses(MSTV_Icons::svg('house', ['size' => 16]), MSTV_Icons::allowed_html()); ?>
                            <span><?php esc_html_e('Home', 'mikesoft-teamvault'); ?></span>
                        </a>
                    </nav>
                </div>
                <div class="pdm-toolbar-right">
                    <div class="pdm-toolbar-filters">
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-filters-toggle" id="pdm-filters-toggle" title="<?php echo esc_attr__('Filter', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Filter', 'mikesoft-teamvault'); ?>" aria-expanded="false" aria-controls="pdm-filters-dropdown">
                            <?php echo wp_kses(MSTV_Icons::svg('filter', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        </button>
                        <div class="pdm-toolbar-filters-dropdown" id="pdm-filters-dropdown">
                            <div class="pdm-toolbar-filters-row">
                                <label class="pdm-toolbar-filters-label" for="pdm-filters-sort"><?php esc_html_e('Sort by', 'mikesoft-teamvault'); ?></label>
                                <select class="pdm-toolbar-filters-select pdm-filters-sort" id="pdm-filters-sort">
                                    <option value="display_name"><?php esc_html_e('Name', 'mikesoft-teamvault'); ?></option>
                                    <option value="created_at"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></option>
                                    <option value="file_size"><?php esc_html_e('Size', 'mikesoft-teamvault'); ?></option>
                                </select>
                            </div>
                            <div class="pdm-toolbar-filters-row">
                                <label class="pdm-toolbar-filters-label" for="pdm-filters-per-page"><?php esc_html_e('Per page', 'mikesoft-teamvault'); ?></label>
                                <select class="pdm-toolbar-filters-select pdm-filters-per-page" id="pdm-filters-per-page">
                                    <option value="25">25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                    <option value="200">200</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="pdm-sort-dropdown">
                        <select class="pdm-select" id="pdm-sort-select" aria-label="<?php echo esc_attr__('Sort by', 'mikesoft-teamvault'); ?>">
                            <option value="display_name"><?php esc_html_e('Name', 'mikesoft-teamvault'); ?></option>
                            <option value="created_at"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></option>
                            <option value="file_size"><?php esc_html_e('Size', 'mikesoft-teamvault'); ?></option>
                        </select>
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-sort-order" title="<?php echo esc_attr__('Order', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Order', 'mikesoft-teamvault'); ?>">
                            <?php echo wp_kses(MSTV_Icons::svg('arrow-up-down', ['size' => 16]), MSTV_Icons::allowed_html()); ?>
                        </button>
                    </div>
                    <div class="pdm-page-size-control">
                        <label class="pdm-toolbar-label" for="pdm-per-page-select"><?php esc_html_e('Per page', 'mikesoft-teamvault'); ?></label>
                        <select class="pdm-select" id="pdm-per-page-select">
                            <option value="25">25</option>
                            <option value="50" selected>50</option>
                            <option value="100">100</option>
                            <option value="200">200</option>
                        </select>
                    </div>
                    <div class="pdm-view-toggle">
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost active" id="pdm-view-grid" title="<?php echo esc_attr__('Grid view', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Grid view', 'mikesoft-teamvault'); ?>">
                            <?php echo wp_kses(MSTV_Icons::svg('layout-grid', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        </button>
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-view-list" title="<?php echo esc_attr__('List view', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('List view', 'mikesoft-teamvault'); ?>">
                            <?php echo wp_kses(MSTV_Icons::svg('list', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        </button>
                    </div>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-is-hidden" id="pdm-home-permissions-btn" title="<?php echo esc_attr__('Permissions', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Permissions', 'mikesoft-teamvault'); ?>">
                        <?php echo wp_kses(MSTV_Icons::svg('shield-check', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        <span><?php esc_html_e('Permissions', 'mikesoft-teamvault'); ?></span>
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary" id="pdm-export-btn">
                        <?php echo wp_kses(MSTV_Icons::svg('download', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        <span><?php esc_html_e('Export', 'mikesoft-teamvault'); ?></span>
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-primary" id="pdm-upload-btn">
                        <?php echo wp_kses(MSTV_Icons::svg('upload', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        <span><?php esc_html_e('Upload', 'mikesoft-teamvault'); ?></span>
                    </button>
                </div>
            </div>

            <div class="pdm-compact-location" id="pdm-compact-location" hidden>
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-compact-back" id="pdm-compact-back" aria-label="<?php echo esc_attr__('Back', 'mikesoft-teamvault'); ?>" title="<?php echo esc_attr__('Back', 'mikesoft-teamvault'); ?>">
                    <?php echo wp_kses(MSTV_Icons::svg('arrow-left', ['size' => 16]), MSTV_Icons::allowed_html()); ?>
                </button>
                <span class="pdm-compact-path" id="pdm-compact-path"></span>
            </div>

            <div class="pdm-bulk-bar pdm-hidden" id="pdm-bulk-bar">
                <span class="pdm-bulk-count" id="pdm-bulk-count" aria-live="polite"></span>
                <button type="button" class="pdm-btn pdm-btn-ghost pdm-bulk-clear" id="pdm-bulk-clear"><?php esc_html_e('Clear selection', 'mikesoft-teamvault'); ?></button>
                <button type="button" class="pdm-btn pdm-btn-secondary" id="pdm-bulk-download"><?php esc_html_e('Download', 'mikesoft-teamvault'); ?></button>
                <button type="button" class="pdm-btn pdm-btn-secondary" id="pdm-bulk-move"><?php esc_html_e('Move', 'mikesoft-teamvault'); ?></button>
                <button type="button" class="pdm-btn pdm-btn-danger" id="pdm-bulk-delete"><?php esc_html_e('Delete', 'mikesoft-teamvault'); ?></button>
            </div>

            <div class="pdm-content" id="pdm-content">
                <div class="pdm-loading">
                    <div class="pdm-spinner"></div>
                    <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
                </div>
            </div>
        </div>

        <div class="pdm-details pdm-details--empty" id="pdm-details" aria-live="polite">
            <div class="pdm-details-empty">
                <?php echo wp_kses(MSTV_Icons::svg('search', ['size' => 48, 'stroke' => 1.5]), MSTV_Icons::allowed_html()); ?>
                <p><?php esc_html_e('Select a file or folder to view details', 'mikesoft-teamvault'); ?></p>
            </div>
        </div>
    </div>

    <div class="pdm-upload-overlay" id="pdm-upload-overlay" role="dialog" aria-modal="true" aria-labelledby="pdm-upload-title" tabindex="-1">
        <div class="pdm-upload-dropzone">
            <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-upload-overlay-close" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>" title="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                <?php echo wp_kses(MSTV_Icons::svg('x', ['size' => 20]), MSTV_Icons::allowed_html()); ?>
            </button>
            <div class="pdm-upload-icon">
                <?php echo wp_kses(MSTV_Icons::svg('upload-cloud', ['size' => 64, 'stroke' => 1.5]), MSTV_Icons::allowed_html()); ?>
            </div>
            <p class="pdm-upload-text" id="pdm-upload-title"><?php esc_html_e('Drag files here to upload them', 'mikesoft-teamvault'); ?></p>
            <p class="pdm-upload-subtext"><?php esc_html_e('or', 'mikesoft-teamvault'); ?></p>
            <p class="pdm-upload-constraints">
                <span id="pdm-upload-allowed-types"><?php echo esc_html(sprintf(/* translators: %s: comma-separated list of allowed file extensions. */ __('Allowed file types: %s', 'mikesoft-teamvault'), implode(', ', $mstv_allowed_extensions))); ?></span>
                <span id="pdm-upload-limit" hidden></span>
            </p>
            <button type="button" class="pdm-btn pdm-btn-primary"><?php esc_html_e('Browse files', 'mikesoft-teamvault'); ?></button>
            <input type="file" id="pdm-file-input" multiple accept="<?php echo esc_attr($mstv_accept_attribute); ?>">
        </div>
    </div>

    <div class="pdm-modal" id="pdm-modal" role="dialog" aria-modal="true" aria-labelledby="pdm-modal-title">
        <div class="pdm-modal-backdrop"></div>
        <div class="pdm-modal-content" tabindex="-1">
            <div class="pdm-modal-header">
                <h3 class="pdm-modal-title" id="pdm-modal-title"></h3>
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-modal-close" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                    <?php echo wp_kses(MSTV_Icons::svg('x', ['size' => 20]), MSTV_Icons::allowed_html()); ?>
                </button>
            </div>
            <div class="pdm-modal-body" id="pdm-modal-body"></div>
            <div class="pdm-modal-footer" id="pdm-modal-footer"></div>
        </div>
    </div>

    <div class="pdm-toast-container" id="pdm-toast-container"></div>

    <div class="pdm-preview-modal" id="pdm-preview-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Preview', 'mikesoft-teamvault'); ?>" tabindex="-1">
        <div class="pdm-preview-backdrop"></div>
        <div class="pdm-preview-content">
            <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-preview-close" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                <?php echo wp_kses(MSTV_Icons::svg('x', ['size' => 24]), MSTV_Icons::allowed_html()); ?>
            </button>
            <div class="pdm-preview-header">
                <span class="pdm-preview-title" id="pdm-preview-title"></span>
                <span class="pdm-preview-meta" id="pdm-preview-meta"></span>
            </div>
            <div class="pdm-preview-container" id="pdm-preview-container"></div>
            <div class="pdm-preview-toolbar">
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-preview-download" id="pdm-preview-download">
                    <?php echo wp_kses(MSTV_Icons::svg('download', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                    <span><?php esc_html_e('Download', 'mikesoft-teamvault'); ?></span>
                </button>
            </div>
        </div>
    </div>
</div>
