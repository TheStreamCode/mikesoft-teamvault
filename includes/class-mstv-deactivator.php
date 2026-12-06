<?php

defined('ABSPATH') || exit;

class MSTV_Deactivator
{
    public static function deactivate(): void
    {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('mstv_trash_purge');
        }

        flush_rewrite_rules();
    }
}
