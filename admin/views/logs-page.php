<?php

defined('ABSPATH') || exit;

if (!function_exists('mstv_get_action_label')) {
    function mstv_get_action_label(string $action): string
    {
        $labels = [
            'upload' => __('Upload', 'mikesoft-teamvault'),
            'download' => __('Download', 'mikesoft-teamvault'),
            'delete' => __('Delete', 'mikesoft-teamvault'),
            'rename' => __('Rename', 'mikesoft-teamvault'),
            'move' => __('Move', 'mikesoft-teamvault'),
            'create' => __('Create', 'mikesoft-teamvault'),
            'preview' => __('Preview', 'mikesoft-teamvault'),
            'export' => __('Export', 'mikesoft-teamvault'),
            'trash' => __('Trash', 'mikesoft-teamvault'),
            'restore' => __('Restore', 'mikesoft-teamvault'),
            'purge' => __('Delete permanently', 'mikesoft-teamvault'),
            'import' => __('Import', 'mikesoft-teamvault'),
            'share_created' => __('Share link created', 'mikesoft-teamvault'),
            'share_revoked' => __('Share link revoked', 'mikesoft-teamvault'),
            'share_access' => __('Share link used', 'mikesoft-teamvault'),
            'version_created' => __('Version created', 'mikesoft-teamvault'),
            'version_restored' => __('Version restored', 'mikesoft-teamvault'),
        ];

        return $labels[$action] ?? str_replace('_', ' ', $action);
    }
}

if (!function_exists('mstv_format_log_context')) {
    /**
     * Render a log context row as readable "key: value" pairs instead of raw JSON.
     *
     * @param array<string,mixed> $context
     */
    function mstv_format_log_context(array $context): string
    {
        $labels = [
            'filename' => __('File', 'mikesoft-teamvault'),
            'display_name' => __('File', 'mikesoft-teamvault'),
            'name' => __('Name', 'mikesoft-teamvault'),
            'folder' => __('Folder', 'mikesoft-teamvault'),
            'from_folder' => __('From folder', 'mikesoft-teamvault'),
            'to_folder' => __('To folder', 'mikesoft-teamvault'),
            'files' => __('Files', 'mikesoft-teamvault'),
            'count' => __('Count', 'mikesoft-teamvault'),
            'share_id' => __('Share link', 'mikesoft-teamvault'),
            'version_id' => __('Version', 'mikesoft-teamvault'),
        ];

        $parts = [];

        foreach ($context as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_map('strval', array_filter($value, 'is_scalar')));
            }

            if (!is_scalar($value) || (string) $value === '') {
                continue;
            }

            $label = $labels[(string) $key] ?? ucfirst(str_replace('_', ' ', (string) $key));
            $parts[] = $label . ': ' . (string) $value;
        }

        return $parts === [] ? '-' : implode(' · ', $parts);
    }
}

if (!function_exists('mstv_get_logs_page_url')) {
    function mstv_get_logs_page_url(int $page, int $perPage): string
    {
        return add_query_arg([
            'page' => 'mikesoft-teamvault-logs',
            'paged' => $page,
            'per_page' => $perPage,
        ], admin_url('admin.php'));
    }
}

if (!function_exists('mstv_get_log_target_label')) {
    function mstv_get_log_target_label(string $targetType): string
    {
        return in_array($targetType, ['file', 'files'], true)
            ? __('File', 'mikesoft-teamvault')
            : __('Folder', 'mikesoft-teamvault');
    }
}
?>
<div class="pdm-wrapper pdm-logs-wrapper">
    <?php
    $mstv_page_title = __('Activity Log', 'mikesoft-teamvault');
    $mstv_page_description = __('History of operations performed on private documents.', 'mikesoft-teamvault');
    $mstv_page_accent = 'sky';
    $mstv_page_class = 'pdm-logs-header';
    $mstv_page_title_class = 'pdm-logs-title';
    $mstv_page_desc_class = 'pdm-logs-desc';
    include __DIR__ . '/partials/page-header.php';
    ?>

    <div class="pdm-logs-toolbar">
        <div class="pdm-pagination-summary">
            <?php if ($mstv_pagination['total_items'] > 0) : ?>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: first entry shown, 2: last entry shown, 3: total entries. */
                    __('Showing %1$d-%2$d of %3$d entries', 'mikesoft-teamvault'),
                    (int) $mstv_pagination['from_item'],
                    (int) $mstv_pagination['to_item'],
                    (int) $mstv_pagination['total_items']
                ));
                ?>
            <?php else : ?>
                <?php echo esc_html(__('No entries', 'mikesoft-teamvault')); ?>
            <?php endif; ?>
        </div>

        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="pdm-inline-form">
            <input type="hidden" name="page" value="mikesoft-teamvault-logs">
            <input type="hidden" name="paged" value="1">
            <label class="pdm-toolbar-label" for="pdm-logs-per-page"><?php esc_html_e('Per page', 'mikesoft-teamvault'); ?></label>
            <select class="pdm-select" name="per_page" id="pdm-logs-per-page">
                <?php foreach ($mstv_allowed_per_page as $mstv_per_page_option) : ?>
                    <option value="<?php echo esc_attr((string) $mstv_per_page_option); ?>" <?php selected($mstv_selected_per_page, $mstv_per_page_option); ?>>
                        <?php echo esc_html((string) $mstv_per_page_option); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="pdm-btn pdm-btn-secondary"><?php esc_html_e('Apply', 'mikesoft-teamvault'); ?></button>
        </form>
    </div>

    <div class="pdm-logs-content">
        <?php if (empty($mstv_logs)) : ?>
            <div class="pdm-empty-state">
                <?php echo wp_kses(MSTV_Icons::svg('scroll-text', ['size' => 64, 'stroke' => 1.5]), MSTV_Icons::allowed_html()); ?>
                <h3><?php esc_html_e('No logs available', 'mikesoft-teamvault'); ?></h3>
                <p><?php esc_html_e('Document operations will be recorded here.', 'mikesoft-teamvault'); ?></p>
            </div>
        <?php else : ?>
            <div class="pdm-table-responsive">
                <table class="pdm-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Date/Time', 'mikesoft-teamvault'); ?></th>
                            <th><?php esc_html_e('User', 'mikesoft-teamvault'); ?></th>
                            <th><?php esc_html_e('Action', 'mikesoft-teamvault'); ?></th>
                            <th><?php esc_html_e('Type', 'mikesoft-teamvault'); ?></th>
                            <th><?php esc_html_e('Details', 'mikesoft-teamvault'); ?></th>
                            <th><?php esc_html_e('IP', 'mikesoft-teamvault'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mstv_logs as $mstv_log) : ?>
                            <?php $mstv_context = json_decode($mstv_log->context ?? '{}', true); ?>
                            <tr>
                                <td>
                                    <span class="pdm-log-date"><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $mstv_log->created_at)); ?></span>
                                </td>
                                <td>
                                    <span class="pdm-log-user"><?php echo esc_html($mstv_log->user_login ?: 'N/A'); ?></span>
                                </td>
                                <td>
                                    <span class="pdm-log-action pdm-log-action--<?php echo esc_attr($mstv_log->action); ?>">
                                        <?php echo esc_html(mstv_get_action_label($mstv_log->action)); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="pdm-log-type">
                                        <?php echo esc_html(mstv_get_log_target_label((string) $mstv_log->target_type)); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($mstv_context)) : ?>
                                        <?php $mstv_context_text = mstv_format_log_context($mstv_context); ?>
                                        <span class="pdm-log-context" title="<?php echo esc_attr($mstv_context_text); ?>"><?php echo esc_html($mstv_context_text); ?></span>
                                    <?php else : ?>
                                        <span class="pdm-log-context">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="pdm-log-ip"><?php echo esc_html($mstv_log->ip_address ?: '-'); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($mstv_pagination['total_pages'] > 1) : ?>
                <div class="pdm-pagination">
                    <div class="pdm-pagination-summary">
                        <?php echo esc_html(sprintf(
                                                /* translators: 1: first entry shown, 2: last entry shown, 3: total entries. */
                                                __('Showing %1$d-%2$d of %3$d entries', 'mikesoft-teamvault'),
                                                (int) $mstv_pagination['from_item'],
                                                (int) $mstv_pagination['to_item'],
                                                (int) $mstv_pagination['total_items']
                                            )); ?>
                    </div>
                    <div class="pdm-pagination-controls">
                        <?php if ($mstv_pagination['has_prev']) : ?>
                            <a class="pdm-btn pdm-btn-ghost pdm-pagination-link" href="<?php echo esc_url(mstv_get_logs_page_url($mstv_pagination['page'] - 1, $mstv_pagination['per_page'])); ?>">
                                <?php esc_html_e('Previous', 'mikesoft-teamvault'); ?>
                            </a>
                        <?php else : ?>
                            <button type="button" class="pdm-btn pdm-btn-ghost" disabled><?php esc_html_e('Previous', 'mikesoft-teamvault'); ?></button>
                        <?php endif; ?>

                        <span class="pdm-pagination-status">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: 1: current page number, 2: total number of pages. */
                                __('Page %1$d of %2$d', 'mikesoft-teamvault'),
                                (int) $mstv_pagination['page'],
                                (int) $mstv_pagination['total_pages']
                            ));
                            ?>
                        </span>

                        <?php if ($mstv_pagination['has_next']) : ?>
                            <a class="pdm-btn pdm-btn-ghost pdm-pagination-link" href="<?php echo esc_url(mstv_get_logs_page_url($mstv_pagination['page'] + 1, $mstv_pagination['per_page'])); ?>">
                                <?php esc_html_e('Next', 'mikesoft-teamvault'); ?>
                            </a>
                        <?php else : ?>
                            <button type="button" class="pdm-btn pdm-btn-ghost" disabled><?php esc_html_e('Next', 'mikesoft-teamvault'); ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
