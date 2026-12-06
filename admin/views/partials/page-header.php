<?php

defined('ABSPATH') || exit;

/** @var string $mstv_page_title */
/** @var string $mstv_page_description */
/** @var string $mstv_page_actions */
?>
<div class="mstv-governance-header">
    <div>
        <h1 class="mstv-governance-title"><?php echo esc_html($mstv_page_title); ?></h1>
        <?php if ($mstv_page_description !== '') : ?>
            <p class="mstv-governance-subtitle"><?php echo esc_html($mstv_page_description); ?></p>
        <?php endif; ?>
    </div>
    <?php if (!empty($mstv_page_actions)) : ?>
        <div class="mstv-governance-actions">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The caller builds this markup from escaped values.
            echo $mstv_page_actions;
            ?>
        </div>
    <?php endif; ?>
</div>
