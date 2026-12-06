<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMIconsTest extends TestCase
{
    public function testKnownIconRendersDecorativeSvgWithRequestedSize(): void
    {
        $svg = MSTV_Icons::svg('upload', ['size' => 18]);

        self::assertStringContainsString('tv-icon--upload', $svg);
        self::assertStringContainsString('width="18"', $svg);
        self::assertStringContainsString('height="18"', $svg);
        self::assertStringContainsString('aria-hidden="true"', $svg);
        self::assertStringContainsString('<path', $svg);
    }

    public function testUnknownIconFallsBackToTheFileGlyph(): void
    {
        $svg = MSTV_Icons::svg('does-not-exist', ['size' => 16]);

        self::assertStringContainsString('tv-icon--file', $svg);
        self::assertStringContainsString('width="16"', $svg);
    }

    public function testMeaningfulIconEscapesItsTitleAndAriaLabel(): void
    {
        $svg = MSTV_Icons::svg('info', [
            'title' => '<script>alert(1)</script>',
            'aria-label' => '"><script>alert(2)</script>',
        ]);

        self::assertStringNotContainsString('<script>', $svg);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $svg);
        self::assertStringContainsString('&quot;&gt;&lt;script&gt;alert(2)&lt;/script&gt;', $svg);
        self::assertStringContainsString('role="img"', $svg);
    }
}
