<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/admin/views/logs-page.php';

final class PDMLogsLabelsTest extends TestCase
{
    public function test_recovery_and_sharing_actions_have_readable_labels(): void
    {
        $expected = [
            'trash' => 'Trash',
            'restore' => 'Restore',
            'purge' => 'Delete permanently',
            'import' => 'Import',
            'share_created' => 'Share link created',
            'share_revoked' => 'Share link revoked',
            'share_access' => 'Share link used',
            'version_created' => 'Version created',
            'version_restored' => 'Version restored',
            'preview' => 'Preview',
            'export' => 'Export',
        ];

        foreach ($expected as $action => $label) {
            self::assertSame($label, mstv_get_action_label($action), 'Unexpected label for ' . $action);
        }
    }

    public function test_unknown_action_is_humanized_instead_of_hidden(): void
    {
        self::assertSame('future action', mstv_get_action_label('future_action'));
    }

    public function test_context_renders_as_readable_pairs(): void
    {
        $rendered = mstv_format_log_context([
            'display_name' => 'Contract 2026',
            'to_folder' => 4,
        ]);

        self::assertSame('File: Contract 2026 · To folder: 4', $rendered);
        self::assertStringNotContainsString('{', $rendered);
        self::assertStringNotContainsString('"', $rendered);
    }

    public function test_context_handles_unknown_keys_and_arrays(): void
    {
        $rendered = mstv_format_log_context([
            'mystery_key' => 'value',
            'files' => [1, 2, 3],
        ]);

        self::assertSame('Mystery key: value · Files: 1, 2, 3', $rendered);
    }

    public function test_empty_context_renders_a_dash(): void
    {
        self::assertSame('-', mstv_format_log_context([]));
    }
}
