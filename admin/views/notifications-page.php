<?php

defined('ABSPATH') || exit;
?>
<div class="wrap pdm-governance-wrap">
    <div class="mstv-notifications-app" id="mstv-notifications-app">
        <?php
        $mstv_page_title = __('Email notifications', 'mikesoft-teamvault');
        $mstv_page_description = __('Get an email when documents are uploaded, downloaded, or deleted, or when access is denied. Emails are sent to the recipients you choose.', 'mikesoft-teamvault');
        $mstv_page_accent = 'peach';
        $mstv_page_class = 'mstv-governance-header';
        $mstv_page_title_class = 'mstv-governance-title';
        $mstv_page_desc_class = 'mstv-governance-subtitle';
        include __DIR__ . '/partials/page-header.php';
        ?>

        <div class="mstv-notifications-body">
            <div class="pdm-loading">
                <div class="pdm-spinner"></div>
                <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
            </div>
        </div>
    </div>
</div>
