<?php

defined('ABSPATH') || exit;
?>
<div class="wrap pdm-governance-wrap">
    <div class="mstv-quotas-app" id="mstv-quotas-app">
        <?php
        $mstv_page_title = __('Storage quotas', 'mikesoft-teamvault');
        $mstv_page_description = __('Set per-user or per-group upload limits on your own storage. Uploads that would exceed a limit are blocked; existing files stay accessible. Administrators are never limited.', 'mikesoft-teamvault');
        $mstv_page_accent = 'coral';
        $mstv_page_class = 'mstv-governance-header';
        $mstv_page_title_class = 'mstv-governance-title';
        $mstv_page_desc_class = 'mstv-governance-subtitle';
        include __DIR__ . '/partials/page-header.php';
        ?>

        <label class="pdm-checkbox-label mstv-quotas-enable">
            <input type="checkbox" id="mstv-quotas-enabled">
            <span class="pdm-checkbox-text"><?php esc_html_e('Enable storage quotas', 'mikesoft-teamvault'); ?></span>
        </label>

        <div class="mstv-quotas-body">
            <div class="pdm-loading">
                <div class="pdm-spinner"></div>
                <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
            </div>
        </div>
    </div>
</div>
