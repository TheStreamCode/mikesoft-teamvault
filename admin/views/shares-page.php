<?php

defined('ABSPATH') || exit;

/** @var array<int,array<string,mixed>> $mstv_shares */
/** @var array{type:string,message:string}|null $mstv_share_notice */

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

$mstv_page_title = __('Shared links', 'mikesoft-teamvault');
$mstv_page_description = __('Create a share link from the file details in the File Manager, then revoke it here at any time.', 'mikesoft-teamvault');
$mstv_page_accent = 'sky';
$mstv_page_actions = [
    [
        'id' => 'mstv-shares-open-manager',
        'label' => __('Open File Manager', 'mikesoft-teamvault'),
        'style' => 'secondary',
        'icon' => 'folder-open',
        'href' => admin_url('admin.php?page=mikesoft-teamvault'),
    ],
];
$mstv_page_notice = $mstv_share_notice;
?>
<div class="wrap pdm-governance-wrap">
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-header.php'; ?>
    <?php include MSTV_PLUGIN_DIR . 'admin/views/partials/page-notice.php'; ?>

    <?php if (empty($mstv_shares)) : ?>
        <div class="pdm-empty-state">
            <?php echo wp_kses(MSTV_Icons::svg('share-2', ['size' => 56, 'stroke' => 1.5]), MSTV_Icons::allowed_html()); ?>
            <h3><?php esc_html_e('No share links yet.', 'mikesoft-teamvault'); ?></h3>
            <p><?php esc_html_e('Create a share link from the file details in the File Manager.', 'mikesoft-teamvault'); ?></p>
        </div>
    <?php else : ?>
        <div class="pdm-table-responsive">
            <table class="pdm-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('File', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Expires', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Downloads', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><?php esc_html_e('Date', 'mikesoft-teamvault'); ?></th>
                        <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'mikesoft-teamvault'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mstv_shares as $mstv_share) : ?>
                        <?php
                        $mstv_status_label = match ((string) $mstv_share['status']) {
                            'revoked' => __('Revoked', 'mikesoft-teamvault'),
                            'expired' => __('Expired', 'mikesoft-teamvault'),
                            'exhausted' => __('Limit reached', 'mikesoft-teamvault'),
                            default => __('Active', 'mikesoft-teamvault'),
                        };
                        ?>
                        <tr>
                            <td><?php echo esc_html((string) $mstv_share['file_name']); ?></td>
                            <td>
                                <span class="pdm-status pdm-status--<?php echo esc_attr((string) $mstv_share['status']); ?>">
                                    <?php echo esc_html($mstv_status_label); ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                echo esc_html(
                                    !empty($mstv_share['expires_at'])
                                        ? $mstv_format_datetime((string) $mstv_share['expires_at'])
                                        : __('Never', 'mikesoft-teamvault')
                                );
                                ?>
                            </td>
                            <td>
                                <?php
                                $mstv_max = $mstv_share['max_downloads'];
                                echo esc_html(
                                    $mstv_max !== null && $mstv_max !== ''
                                        ? sprintf('%d / %d', (int) $mstv_share['download_count'], (int) $mstv_max)
                                        : (string) (int) $mstv_share['download_count']
                                );
                                ?>
                            </td>
                            <td><?php echo esc_html($mstv_format_datetime((string) $mstv_share['created_at'])); ?></td>
                            <td>
                                <?php if ((string) $mstv_share['status'] !== 'revoked') : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="pdm-inline-form">
                                        <input type="hidden" name="action" value="mstv_share_revoke">
                                        <input type="hidden" name="share_id" value="<?php echo esc_attr((string) $mstv_share['id']); ?>">
                                        <?php wp_nonce_field('mstv_share_revoke', 'mstv_share_revoke_nonce'); ?>
                                        <button type="submit" class="pdm-btn pdm-btn-danger pdm-btn-sm">
                                            <?php esc_html_e('Revoke', 'mikesoft-teamvault'); ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
