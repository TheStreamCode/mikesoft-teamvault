<?php

defined('ABSPATH') || exit;
?>
<div class="wrap pdm-governance-wrap">
    <div class="mstv-groups-app" id="mstv-groups-app">
        <?php
        $mstv_page_title = __('TeamVault Groups', 'mikesoft-teamvault');
        $mstv_page_description = __('Organize users into departments or teams, then grant folder access to a whole group at once.', 'mikesoft-teamvault');
        $mstv_page_accent = 'marigold';
        $mstv_page_class = 'mstv-governance-header';
        $mstv_page_title_class = 'mstv-governance-title';
        $mstv_page_desc_class = 'mstv-governance-subtitle';
        $mstv_page_action = [
            'id' => 'mstv-groups-new',
            'label' => __('New group', 'mikesoft-teamvault'),
            'icon' => 'plus',
        ];
        include __DIR__ . '/partials/page-header.php';
        ?>

        <div class="mstv-groups-list">
            <div class="pdm-loading">
                <div class="pdm-spinner"></div>
                <span><?php esc_html_e('Loading...', 'mikesoft-teamvault'); ?></span>
            </div>
        </div>
    </div>
</div>
