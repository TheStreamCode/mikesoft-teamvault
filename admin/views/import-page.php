<?php

defined('ABSPATH') || exit;

/** @var array<int,array<string,mixed>> $mstv_import_folders */
/** @var array{type:string,message:string}|null $mstv_import_notice */
/** @var array<int,array<string,mixed>> $mstv_media_items */
/** @var int $mstv_media_total */
/** @var int $mstv_media_page */
/** @var int $mstv_media_pages */
/** @var string $mstv_media_search */

$mstv_page_title = __('Import', 'mikesoft-teamvault');
$mstv_page_description = __('Restore a TeamVault ZIP export or copy attachments from the Media Library.', 'mikesoft-teamvault');
$mstv_page_actions = '';
$mstv_page_notice = $mstv_import_notice;

$mstv_render_folder_options = static function (array $nodes, int $depth) use (&$mstv_render_folder_options): void {
    foreach ($nodes as $node) {
        echo '<option value="' . esc_attr((string) $node['id']) . '">'
            . esc_html(str_repeat('— ', $depth) . (string) $node['name'])
            . '</option>';

        if (!empty($node['children'])) {
            $mstv_render_folder_options($node['children'], $depth + 1);
        }
    }
};
?>
<div class="wrap pdm-governance-wrap">
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-header.php'; ?>
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-notice.php'; ?>

    <div class="pdm-settings-section">
        <h2 class="pdm-section-title"><?php esc_html_e('Import ZIP archive', 'mikesoft-teamvault'); ?></h2>
        <p class="pdm-field-desc">
            <?php esc_html_e('Upload a TeamVault ZIP export. Folder structure, names and checksums are restored.', 'mikesoft-teamvault'); ?>
        </p>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="mstv_import_zip">
            <?php wp_nonce_field('mstv_import_zip', 'mstv_import_zip_nonce'); ?>

            <div class="pdm-field">
                <label class="pdm-field-label" for="mstv_import_zip">
                    <?php esc_html_e('ZIP archive', 'mikesoft-teamvault'); ?>
                </label>
                <input
                    type="file"
                    id="mstv_import_zip"
                    name="mstv_import_zip"
                    class="pdm-file-field"
                    accept=".zip,application/zip"
                    required
                >
            </div>

            <div class="pdm-field">
                <label class="pdm-field-label" for="target_folder_id">
                    <?php esc_html_e('Target folder', 'mikesoft-teamvault'); ?>
                </label>
                <select id="target_folder_id" name="target_folder_id" class="pdm-select mstv-folder-select">
                    <option value="0"><?php esc_html_e('Root', 'mikesoft-teamvault'); ?></option>
                    <?php $mstv_render_folder_options($mstv_import_folders, 0); ?>
                </select>
            </div>

            <button type="submit" class="pdm-btn pdm-btn-primary">
                <?php esc_html_e('Import', 'mikesoft-teamvault'); ?>
            </button>
        </form>
    </div>

    <div class="pdm-settings-section">
        <h2 class="pdm-section-title"><?php esc_html_e('Media Library', 'mikesoft-teamvault'); ?></h2>
        <p class="pdm-field-desc">
            <?php esc_html_e('Copy attachments from the Media Library into the vault. Originals stay in the Media Library.', 'mikesoft-teamvault'); ?>
        </p>

        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="mikesoft-teamvault-import">
            <div class="pdm-search-row">
                <label class="screen-reader-text" for="mstv_media_search"><?php esc_html_e('Search attachments', 'mikesoft-teamvault'); ?></label>
                <input
                    type="search"
                    id="mstv_media_search"
                    name="mstv_media_search"
                    class="pdm-input"
                    value="<?php echo esc_attr($mstv_media_search); ?>"
                    placeholder="<?php esc_attr_e('Search attachments', 'mikesoft-teamvault'); ?>"
                >
                <button type="submit" class="pdm-btn pdm-btn-secondary"><?php esc_html_e('Search', 'mikesoft-teamvault'); ?></button>
            </div>
        </form>

        <?php if (empty($mstv_media_items)) : ?>
            <div class="pdm-empty-state">
                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2"/>
                    <circle cx="8.5" cy="8.5" r="1.5"/>
                    <polyline points="21 15 16 10 5 21"/>
                </svg>
                <h3><?php esc_html_e('No attachments found.', 'mikesoft-teamvault'); ?></h3>
                <p><?php esc_html_e('Search the Media Library or upload files there first.', 'mikesoft-teamvault'); ?></p>
            </div>
        <?php else : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mstv_import_media">
                <?php wp_nonce_field('mstv_import_media', 'mstv_import_media_nonce'); ?>

                <div class="pdm-table-responsive">
                    <table class="pdm-table">
                        <thead>
                            <tr>
                                <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Select', 'mikesoft-teamvault'); ?></span></th>
                                <th scope="col"><?php esc_html_e('Name', 'mikesoft-teamvault'); ?></th>
                                <th scope="col"><?php esc_html_e('Type', 'mikesoft-teamvault'); ?></th>
                                <th scope="col"><?php esc_html_e('Size', 'mikesoft-teamvault'); ?></th>
                                <th scope="col"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mstv_media_items as $mstv_media_item) : ?>
                                <tr>
                                    <td>
                                        <input
                                            type="checkbox"
                                            name="attachment_ids[]"
                                            value="<?php echo esc_attr((string) $mstv_media_item['id']); ?>"
                                            aria-label="<?php echo esc_attr((string) $mstv_media_item['title']); ?>"
                                        >
                                    </td>
                                    <td><?php echo esc_html((string) $mstv_media_item['title']); ?></td>
                                    <td><?php echo esc_html((string) $mstv_media_item['extension']); ?></td>
                                    <td><?php echo esc_html(MSTV_Helpers::format_filesize((int) $mstv_media_item['size'])); ?></td>
                                    <td><?php echo esc_html((string) $mstv_media_item['date']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pdm-field">
                    <label class="pdm-field-label" for="mstv_media_target_folder">
                        <?php esc_html_e('Target folder', 'mikesoft-teamvault'); ?>
                    </label>
                    <select id="mstv_media_target_folder" name="target_folder_id" class="pdm-select mstv-folder-select">
                        <option value="0"><?php esc_html_e('Root', 'mikesoft-teamvault'); ?></option>
                        <?php $mstv_render_folder_options($mstv_import_folders, 0); ?>
                    </select>
                </div>

                <button type="submit" class="pdm-btn pdm-btn-primary">
                    <?php esc_html_e('Import', 'mikesoft-teamvault'); ?>
                </button>
            </form>

            <?php if ($mstv_media_pages > 1) : ?>
                <div class="pdm-table-pagination">
                    <span class="pdm-field-desc">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: current page, 2: total pages. */
                            __('Page %1$d of %2$d', 'mikesoft-teamvault'),
                            $mstv_media_page,
                            $mstv_media_pages
                        ));
                        ?>
                    </span>
                    <div class="pdm-inline-form">
                        <?php if ($mstv_media_page > 1) : ?>
                            <a class="pdm-btn pdm-btn-secondary pdm-btn-sm" href="<?php echo esc_url(add_query_arg([
                                'page' => 'mikesoft-teamvault-import',
                                'mstv_media_search' => $mstv_media_search,
                                'mstv_media_page' => $mstv_media_page - 1,
                            ], admin_url('admin.php'))); ?>">
                                <?php esc_html_e('Previous', 'mikesoft-teamvault'); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($mstv_media_page < $mstv_media_pages) : ?>
                            <a class="pdm-btn pdm-btn-secondary pdm-btn-sm" href="<?php echo esc_url(add_query_arg([
                                'page' => 'mikesoft-teamvault-import',
                                'mstv_media_search' => $mstv_media_search,
                                'mstv_media_page' => $mstv_media_page + 1,
                            ], admin_url('admin.php'))); ?>">
                                <?php esc_html_e('Next', 'mikesoft-teamvault'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
