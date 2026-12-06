<?php

defined('ABSPATH') || exit;

/** @var array{type:string,message:string}|null $mstv_page_notice */

if (!is_array($mstv_page_notice)) {
    return;
}

$mstv_page_notice_class = $mstv_page_notice['type'] === 'success'
    ? 'pdm-notice-success'
    : 'pdm-notice-error';
?>
<div class="pdm-notice <?php echo esc_attr($mstv_page_notice_class); ?>">
    <?php echo esc_html((string) $mstv_page_notice['message']); ?>
</div>
