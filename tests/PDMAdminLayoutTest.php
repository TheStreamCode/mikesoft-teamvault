<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMAdminLayoutTest extends TestCase
{
    public function test_new_pages_use_the_shared_layout_partials(): void
    {
        foreach (['trash-page.php', 'shares-page.php', 'import-page.php'] as $file) {
            $source = $this->view($file);

            self::assertStringContainsString(
                "admin/views/partials/page-header.php",
                $source,
                $file . ' must render the shared page header.'
            );
            self::assertStringContainsString(
                "admin/views/partials/page-notice.php",
                $source,
                $file . ' must render the shared notice partial.'
            );
            self::assertStringContainsString(
                'pdm-governance-wrap',
                $source,
                $file . ' must use the governance page canvas.'
            );
            self::assertStringNotContainsString(
                'class="notice notice-',
                $source,
                $file . ' must not fall back to the default WordPress notice markup.'
            );
            self::assertStringNotContainsString(
                'mstv-governance-header',
                $source,
                $file . ' must not hand-roll a second header next to the shared partial.'
            );
        }
    }

    public function test_new_pages_render_actions_through_the_header_api(): void
    {
        $trash = $this->view('trash-page.php');
        $shares = $this->view('shares-page.php');

        self::assertStringContainsString('$mstv_page_actions[] = [', $trash);
        self::assertStringContainsString("'style' => 'danger'", $trash);
        self::assertStringContainsString('form="mstv-trash-empty-form"', $trash);

        self::assertStringContainsString('$mstv_page_actions = [', $shares);
        self::assertStringContainsString("'style' => 'secondary'", $shares);
        self::assertStringContainsString("'href' =>", $shares);
    }

    public function test_trash_page_uses_the_design_system_table_and_empty_state(): void
    {
        $source = $this->view('trash-page.php');

        self::assertStringContainsString('pdm-table-responsive', $source);
        self::assertStringContainsString('class="pdm-table"', $source);
        self::assertStringContainsString('pdm-table-actions', $source);
        self::assertStringContainsString('pdm-btn-sm', $source);
        self::assertStringContainsString('pdm-empty-state', $source);
        self::assertStringContainsString("esc_html_e('Folder'", $source);
    }

    public function test_shares_page_uses_status_badges_and_the_design_system_table(): void
    {
        $source = $this->view('shares-page.php');

        self::assertStringContainsString('pdm-table-responsive', $source);
        self::assertStringContainsString('class="pdm-table"', $source);
        self::assertStringContainsString('pdm-status pdm-status--', $source);
        self::assertStringContainsString('pdm-empty-state', $source);
        self::assertStringContainsString('pdm-btn-sm', $source);
    }

    public function test_import_page_uses_styled_controls_and_search_row(): void
    {
        $source = $this->view('import-page.php');

        self::assertStringContainsString('pdm-file-field', $source);
        self::assertStringContainsString('pdm-search-row', $source);
        self::assertStringContainsString('pdm-table-responsive', $source);
        self::assertStringContainsString('class="pdm-table"', $source);
        self::assertStringContainsString('mstv-folder-select', $source);
        self::assertStringContainsString('pdm-table-pagination', $source);
    }

    public function test_file_manager_bulk_bar_is_announced_and_selection_is_visible(): void
    {
        $view = $this->view('file-manager-page.php');
        $core = (string) file_get_contents(dirname(__DIR__) . '/assets/js/admin-app-core.js');

        self::assertStringContainsString('id="pdm-bulk-bar"', $view);
        self::assertStringContainsString('aria-live="polite"', $view);
        self::assertStringContainsString('pdm-item--selected', $core);
        self::assertStringContainsString('shareCopyLink', $core);
        self::assertStringContainsString('versionRestoreConfirm', $core);
    }

    public function test_menu_orders_content_pages_before_settings(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/includes/class-mstv-admin.php');
        $start = strpos($source, 'public function add_menu');
        $end = strpos($source, 'private function menu_icon_svg');

        self::assertIsInt($start);
        self::assertIsInt($end);

        $menu = substr($source, (int) $start, (int) $end - (int) $start);

        $shares = strpos($menu, "'mikesoft-teamvault-shares'");
        $trash = strpos($menu, "'mikesoft-teamvault-trash'");
        $import = strpos($menu, "'mikesoft-teamvault-import'");
        $settings = strpos($menu, "'mikesoft-teamvault-settings'");

        self::assertIsInt($shares);
        self::assertIsInt($trash);
        self::assertIsInt($import);
        self::assertIsInt($settings);

        self::assertLessThan($settings, $shares, 'Shared links must appear before Settings.');
        self::assertLessThan($settings, $trash, 'Trash must appear before Settings.');
        self::assertLessThan($settings, $import, 'Import must appear before Settings.');
        self::assertLessThan($trash, $shares, 'Shared links must appear before Trash.');
        self::assertLessThan($import, $trash, 'Trash must appear before Import.');
    }

    public function test_settings_nav_and_section_accents_stay_in_sync(): void
    {
        $source = $this->view('settings-page.php');

        preg_match_all(
            "/'id' => '(mstv-settings-[a-z]+)',\\s*'label' => __\\([^)]*\\),\\s*'accent' => '([a-z]+)'/",
            $source,
            $navMatches,
            PREG_SET_ORDER
        );
        preg_match_all(
            '/id="(mstv-settings-[a-z]+)" data-accent="([a-z]+)"/',
            $source,
            $sectionMatches,
            PREG_SET_ORDER
        );

        $nav = [];
        foreach ($navMatches as $match) {
            $nav[$match[1]] = $match[2];
        }

        $sections = [];
        foreach ($sectionMatches as $match) {
            $sections[$match[1]] = $match[2];
        }

        self::assertNotEmpty($nav, 'Every settings nav entry must declare an accent.');
        self::assertSame(
            $nav,
            $sections,
            'Settings nav dots and section title dots must share the same accent.'
        );
    }

    public function test_menu_offers_the_support_link_after_the_activity_log(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/includes/class-mstv-admin.php');

        self::assertStringContainsString(
            "private const SUPPORT_URL = 'https://buymeacoffee.com/mikesoft';",
            $source,
            'The support URL must be an HTTPS constant.'
        );

        $start = strpos($source, 'public function add_menu');
        $end = strpos($source, 'private function menu_icon_svg');

        self::assertIsInt($start);
        self::assertIsInt($end);

        $menu = substr($source, (int) $start, (int) $end - (int) $start);
        $logs = strpos($menu, "'mikesoft-teamvault-logs'");
        $support = strpos($menu, 'self::SUPPORT_URL');

        self::assertIsInt($logs);
        self::assertIsInt($support);
        self::assertLessThan($support, $logs, 'The support link must come after the Activity Log.');
    }

    private function view(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/admin/views/' . $file);
    }
}
