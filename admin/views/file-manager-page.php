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
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-new-folder-btn" title="<?php echo esc_attr__('New folder', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('New folder', 'mikesoft-teamvault'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                </button>
            </div>
            <div class="pdm-sidebar-search">
                <input type="search" class="pdm-input" id="pdm-search-input" placeholder="<?php echo esc_attr__('Search files...', 'mikesoft-teamvault'); ?>">
            </div>
            <div class="pdm-folder-tree" id="pdm-folder-tree">
                <div class="pdm-loading">
                    <div class="pdm-spinner"></div>
                    <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
                </div>
            </div>
            <div class="pdm-storage-indicator" id="pdm-storage-indicator">
                <div class="pdm-storage-title"><?php esc_html_e('Storage', 'mikesoft-teamvault'); ?></div>
                <div class="pdm-storage-bar">
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--teamvault" id="pdm-storage-bar-teamvault" style="width: 0%;"></div>
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--other" id="pdm-storage-bar-other" style="width: 0%;"></div>
                    <div class="pdm-storage-bar-fill pdm-storage-bar-fill--free" id="pdm-storage-bar-free" style="width: 0%;"></div>
                </div>
                <div class="pdm-storage-legend" aria-hidden="true">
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
                    <div class="pdm-storage-stat">
                        <span class="pdm-storage-stat-value" id="pdm-storage-free">--</span>
                        <span class="pdm-storage-stat-label" id="pdm-storage-free-label"><?php esc_html_e('Available (volume)', 'mikesoft-teamvault'); ?></span>
                    </div>
                    <div class="pdm-storage-stat">
                        <span class="pdm-storage-stat-value" id="pdm-storage-total">--</span>
                        <span class="pdm-storage-stat-label" id="pdm-storage-total-label"><?php esc_html_e('Capacity (volume)', 'mikesoft-teamvault'); ?></span>
                    </div>
                </div>
                <p class="pdm-storage-note" id="pdm-storage-note-volume"><?php esc_html_e('Capacity and available space refer to the whole server volume and may be larger than your hosting account quota.', 'mikesoft-teamvault'); ?></p>
                <p class="pdm-storage-note" id="pdm-storage-note-account" hidden><?php esc_html_e('Account quota values; other usage includes WordPress, email, databases, and other account files.', 'mikesoft-teamvault'); ?></p>
            </div>
        </div>

        <div class="pdm-main">
            <div class="pdm-toolbar">
                <div class="pdm-toolbar-left">
                    <button type="button" class="pdm-btn pdm-btn-ghost pdm-sidebar-toggle" id="pdm-sidebar-toggle" aria-label="<?php echo esc_attr__('Folders', 'mikesoft-teamvault'); ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 12h18M3 6h18M3 18h18"/>
                        </svg>
                    </button>
                    <nav class="pdm-breadcrumb" id="pdm-breadcrumb">
                        <a href="#" class="pdm-breadcrumb-item" data-folder-id="">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            </svg>
                            <span><?php esc_html_e('Home', 'mikesoft-teamvault'); ?></span>
                        </a>
                    </nav>
                </div>
                <div class="pdm-toolbar-right">
                    <div class="pdm-toolbar-filters">
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-filters-toggle" id="pdm-filters-toggle" title="<?php echo esc_attr__('Filter', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Filter', 'mikesoft-teamvault'); ?>" aria-expanded="false" aria-controls="pdm-filters-dropdown">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                            </svg>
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
                        <select class="pdm-select" id="pdm-sort-select">
                            <option value="display_name"><?php esc_html_e('Name', 'mikesoft-teamvault'); ?></option>
                            <option value="created_at"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></option>
                            <option value="file_size"><?php esc_html_e('Size', 'mikesoft-teamvault'); ?></option>
                        </select>
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-sort-order" title="<?php echo esc_attr__('Order', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('Order', 'mikesoft-teamvault'); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M11 5h10M11 9h7M11 13h4M3 17l4 4 4-4M7 3v18"/>
                            </svg>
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
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="3" width="7" height="7"/>
                                <rect x="14" y="3" width="7" height="7"/>
                                <rect x="3" y="14" width="7" height="7"/>
                                <rect x="14" y="14" width="7" height="7"/>
                            </svg>
                        </button>
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost" id="pdm-view-list" title="<?php echo esc_attr__('List view', 'mikesoft-teamvault'); ?>" aria-label="<?php echo esc_attr__('List view', 'mikesoft-teamvault'); ?>">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>
                            </svg>
                        </button>
                    </div>
                    <button type="button" class="pdm-btn pdm-btn-secondary" id="pdm-export-btn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        <span><?php esc_html_e('Export', 'mikesoft-teamvault'); ?></span>
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-primary" id="pdm-upload-btn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>
                        </svg>
                        <span><?php esc_html_e('Upload', 'mikesoft-teamvault'); ?></span>
                    </button>
                </div>
            </div>

            <div class="pdm-content" id="pdm-content">
                <div class="pdm-loading">
                    <div class="pdm-spinner"></div>
                    <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
                </div>
            </div>
        </div>

        <div class="pdm-details" id="pdm-details" aria-live="polite">
            <div class="pdm-details-empty">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <circle cx="11" cy="11" r="8"/>
                    <path d="m21 21-4.35-4.35"/>
                </svg>
                <p><?php esc_html_e('Select a file or folder to view details', 'mikesoft-teamvault'); ?></p>
            </div>
        </div>
    </div>

    <div class="pdm-upload-overlay" id="pdm-upload-overlay">
        <div class="pdm-upload-dropzone">
            <div class="pdm-upload-icon">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>
                </svg>
            </div>
            <p class="pdm-upload-text"><?php esc_html_e('Drag files here to upload them', 'mikesoft-teamvault'); ?></p>
            <p class="pdm-upload-subtext"><?php esc_html_e('or', 'mikesoft-teamvault'); ?></p>
            <button type="button" class="pdm-btn pdm-btn-primary"><?php esc_html_e('Browse files', 'mikesoft-teamvault'); ?></button>
            <input type="file" id="pdm-file-input" multiple accept="<?php echo esc_attr($mstv_accept_attribute); ?>">
        </div>
    </div>

    <div class="pdm-modal" id="pdm-modal" role="dialog" aria-modal="true" aria-labelledby="pdm-modal-title">
        <div class="pdm-modal-backdrop"></div>
        <div class="pdm-modal-content">
            <div class="pdm-modal-header">
                <h3 class="pdm-modal-title" id="pdm-modal-title"></h3>
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-modal-close" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 6L6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="pdm-modal-body" id="pdm-modal-body"></div>
            <div class="pdm-modal-footer" id="pdm-modal-footer"></div>
        </div>
    </div>

    <div class="pdm-toast-container" id="pdm-toast-container"></div>

    <div class="pdm-preview-modal" id="pdm-preview-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Preview', 'mikesoft-teamvault'); ?>">
        <div class="pdm-preview-backdrop"></div>
        <div class="pdm-preview-content">
            <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-preview-close" aria-label="<?php echo esc_attr__('Close', 'mikesoft-teamvault'); ?>">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6L6 18M6 6l12 12"/>
                </svg>
            </button>
            <div class="pdm-preview-container" id="pdm-preview-container"></div>
            <div class="pdm-preview-toolbar">
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-preview-download" id="pdm-preview-download">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>
                    </svg>
                    <span><?php esc_html_e('Download', 'mikesoft-teamvault'); ?></span>
                </button>
            </div>
        </div>
    </div>
</div>
