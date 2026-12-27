<?php

defined('ABSPATH') || exit;

/** @var array<int,object> $mstv_trash_entries */
/** @var int $mstv_trash_total */
/** @var int $mstv_trash_retention_days */
/** @var array{type:string,message:string}|null $mstv_trash_notice */

$mstv_format_datetime = static function (?string $value): string {
    if ($value === null || $value === '') {
        return '';
    }

    $dateFormat = (string) get_option('date_format');
    $timeFormat = (string) get_option('time_format');
    $dateFormat = $dateFormat !== '' ? $dateFormat : 'Y-m-d';
    $timeFormat = $timeFormat !== '' ? $timeFormat : 'H:i';

    return (string) mysql2date($dateFormat . ' ' . $timeFormat, $value);
};

$mstv_page_title = __('Trash', 'mikesoft-teamvault');
$mstv_page_description = $mstv_trash_retention_days > 0
    ? sprintf(
        /* translators: %d: retention period in days. */
        __('Files are kept for %d days before being permanently deleted.', 'mikesoft-teamvault'),
        (int) $mstv_trash_retention_days
    )
    : __('Files are kept until they are permanently deleted.', 'mikesoft-teamvault');

$mstv_page_actions = [];

if (!empty($mstv_trash_entries)) {
    $mstv_page_actions[] = [
        'id' => 'mstv-trash-empty-btn',
        'label' => __('Empty trash', 'mikesoft-teamvault'),
        'style' => 'danger',
        'type' => 'submit',
        'icon' => 'trash-2',
        'attrs' => 'form="mstv-trash-empty-form"',
    ];
}

$mstv_page_mark = __('Trash', 'mikesoft-teamvault');
$mstv_page_accent = 'coral';
$mstv_page_notice = $mstv_trash_notice;
?>
<div class="wrap pdm-governance-wrap">
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-header.php'; ?>
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-notice.php'; ?>

    <?php if (!empty($mstv_trash_entries)) : ?>
        <form
            id="mstv-trash-empty-form"
            method="post"
            action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
            data-mstv-confirm="<?php echo esc_attr__('Permanently delete all items in the trash? This cannot be undone.', 'mikesoft-teamvault'); ?>"
            data-mstv-confirm-label="<?php echo esc_attr__('Empty trash', 'mikesoft-teamvault'); ?>"
        >
            <input type="hidden" name="action" value="mstv_trash_empty">
            <?php wp_nonce_field('mstv_trash_action', 'mstv_trash_nonce'); ?>
        </form>
    <?php endif; ?>

    <?php if (empty($mstv_trash_entries)) : ?>
        <div class="pdm-empty-state">
            <?php echo wp_kses(MSTV_Icons::svg('trash-2', ['size' => 56, 'stroke' => 1.5]), MSTV_Icons::allowed_html()); ?>
            <h3><?php esc_html_e('Trash is empty.', 'mikesoft-teamvault'); ?></h3>
            <p><?php esc_html_e('Deleted files will appear here and can be restored until they expire.', 'mikesoft-teamvault'); ?></p>
        </div>
    <?php else : ?>
        <div class="pdm-table-responsive">
            <table class="pdm-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Name', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Folder', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Size', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Deleted by', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Expires', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'mikesoft-teamvault'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mstv_trash_entries as $mstv_entry) : ?>
                        <?php
                        $mstv_deleted_by = (int) $mstv_entry->deleted_by;
                        $mstv_deleted_user = $mstv_deleted_by > 0 && function_exists('get_userdata')
                            ? get_userdata($mstv_deleted_by)
                            : false;
                        $mstv_deleted_label = $mstv_deleted_user ? (string) $mstv_deleted_user->display_name : '—';
                        $mstv_folder_label = trim((string) $mstv_entry->folder_path);
                        $mstv_folder_label = $mstv_folder_label !== '' ? $mstv_folder_label : __('Root', 'mikesoft-teamvault');
                        ?>
                        <tr>
                            <td><?php echo esc_html((string) $mstv_entry->display_name); ?></td>
                            <td><?php echo esc_html($mstv_folder_label); ?></td>
                            <td><?php echo esc_html(MSTV_Helpers::format_filesize((int) $mstv_entry->file_size)); ?></td>
                            <td><?php echo esc_html($mstv_deleted_label); ?></td>
                            <td><?php echo esc_html($mstv_format_datetime((string) $mstv_entry->deleted_at)); ?></td>
                            <td>
                                <?php
                                echo esc_html(
                                    $mstv_entry->expires_at !== null && $mstv_entry->expires_at !== ''
                                        ? $mstv_format_datetime((string) $mstv_entry->expires_at)
                                        : __('Never', 'mikesoft-teamvault')
                                );
                                ?>
                            </td>
                            <td>
                                <div class="pdm-table-actions">
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <input type="hidden" name="action" value="mstv_trash_restore">
                                        <input type="hidden" name="trash_id" value="<?php echo esc_attr((string) $mstv_entry->id); ?>">
                                        <?php wp_nonce_field('mstv_trash_action', 'mstv_trash_nonce'); ?>
                                        <button type="submit" class="pdm-btn pdm-btn-secondary pdm-btn-sm">
                                            <?php esc_html_e('Restore', 'mikesoft-teamvault'); ?>
                                        </button>
                                    </form>

                                    <form
                                        method="post"
                                        action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                        data-mstv-confirm="<?php echo esc_attr__('Permanently delete this item? This cannot be undone.', 'mikesoft-teamvault'); ?>"
                                        data-mstv-confirm-label="<?php echo esc_attr__('Delete permanently', 'mikesoft-teamvault'); ?>"
                                    >
                                        <input type="hidden" name="action" value="mstv_trash_purge">
                                        <input type="hidden" name="trash_id" value="<?php echo esc_attr((string) $mstv_entry->id); ?>">
                                        <?php wp_nonce_field('mstv_trash_action', 'mstv_trash_nonce'); ?>
                                        <button type="submit" class="pdm-btn pdm-btn-danger pdm-btn-sm">
                                            <?php esc_html_e('Delete permanently', 'mikesoft-teamvault'); ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
