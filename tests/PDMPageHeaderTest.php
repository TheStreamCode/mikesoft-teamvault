<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMPageHeaderTest extends TestCase
{
    public function test_explicit_mark_wraps_the_requested_word(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'TeamVault Settings',
            'mstv_page_mark' => 'Settings',
        ]);

        self::assertStringContainsString(
            'TeamVault <span class="tv-title-mark">Settings</span>',
            $this->normalize($html)
        );
    }

    public function test_mark_ignores_the_brand_when_no_explicit_word_is_given(): void
    {
        $italian = $this->render([
            'mstv_page_title' => 'Impostazioni TeamVault',
            'mstv_page_accent' => 'peach',
        ]);

        self::assertStringContainsString(
            '<span class="tv-title-mark">Impostazioni</span>',
            $this->normalize($italian)
        );
        self::assertStringNotContainsString(
            '<span class="tv-title-mark">TeamVault</span>',
            $this->normalize($italian)
        );

        $english = $this->render([
            'mstv_page_title' => 'TeamVault Groups',
        ]);

        self::assertStringContainsString(
            '<span class="tv-title-mark">Groups</span>',
            $this->normalize($english)
        );
    }

    public function test_explicit_mark_that_is_absent_falls_back_safely(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Impostazioni TeamVault',
            'mstv_page_mark' => 'Settings',
        ]);

        self::assertStringContainsString(
            '<span class="tv-title-mark">Impostazioni</span>',
            $this->normalize($html)
        );
    }

    public function test_single_word_title_marks_the_whole_title(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Trash',
        ]);

        self::assertStringContainsString(
            '<span class="tv-title-mark">Trash</span>',
            $this->normalize($html)
        );
    }

    public function test_actions_render_with_requested_styles(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Trash',
            'mstv_page_actions' => [
                ['id' => 'tv-empty-trash', 'label' => 'Empty trash', 'style' => 'danger'],
                ['id' => 'tv-open-manager', 'label' => 'Open File Manager', 'style' => 'secondary'],
            ],
        ]);

        self::assertStringContainsString('id="tv-empty-trash"', $html);
        self::assertStringContainsString('id="tv-open-manager"', $html);
        self::assertStringContainsString('pdm-btn-danger', $html);
        self::assertStringContainsString('pdm-btn-secondary', $html);
    }

    public function test_only_one_primary_action_survives(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Groups',
            'mstv_page_actions' => [
                ['id' => 'tv-first', 'label' => 'First', 'style' => 'primary'],
                ['id' => 'tv-second', 'label' => 'Second', 'style' => 'primary'],
            ],
        ]);

        $primaryCount = substr_count($html, 'pdm-btn-primary');
        $secondaryCount = substr_count($html, 'pdm-btn-secondary');

        self::assertSame(1, $primaryCount, 'A header must expose a single filled primary action.');
        self::assertSame(1, $secondaryCount, 'A second primary action must degrade to secondary.');
    }

    public function test_legacy_single_action_still_renders(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Groups',
            'mstv_page_action' => [
                'id' => 'mstv-groups-new',
                'label' => 'New group',
                'icon' => 'plus',
            ],
        ]);

        self::assertStringContainsString('id="mstv-groups-new"', $html);
        self::assertStringContainsString('tv-icon--plus', $html);
        self::assertStringContainsString('pdm-btn-primary', $html);
    }

    public function test_title_and_description_are_escaped(): void
    {
        $html = $this->render([
            'mstv_page_title' => '<script>alert(1)</script> Report',
            'mstv_page_description' => '<img src=x onerror=alert(2)>',
        ]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_accent_class_is_allowlisted(): void
    {
        $html = $this->render([
            'mstv_page_title' => 'Reports',
            'mstv_page_accent' => 'onmouseover=alert(1)',
        ]);

        self::assertStringContainsString('tv-page-header--marigold', $html);
        self::assertStringNotContainsString('onmouseover', $html);
    }

    /**
     * @param array<string,mixed> $vars
     */
    private function render(array $vars): string
    {
        foreach ($vars as $key => $value) {
            $GLOBALS[$key] = $value;
        }

        $partial = dirname(__DIR__) . '/admin/views/partials/page-header.php';

        ob_start();
        $render = static function () use ($partial, $vars): void {
            extract($vars, EXTR_SKIP);
            include $partial;
        };
        $render();
        $html = (string) ob_get_clean();

        foreach (array_keys($vars) as $key) {
            unset($GLOBALS[$key]);
        }

        return $html;
    }

    private function normalize(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', $html);
    }
}
