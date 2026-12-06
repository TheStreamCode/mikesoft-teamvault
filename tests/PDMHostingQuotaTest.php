<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMHostingQuotaTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['pdm_test_transients'] = [];
        $GLOBALS['pdm_test_actions'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['pdm_test_transients'] = [];
        $GLOBALS['pdm_test_actions'] = [];
    }

    public function test_cpanel_output_normalizes_account_quota(): void
    {
        $json = json_encode([
            'apiversion' => 3,
            'func' => 'get_quota_info',
            'module' => 'Quota',
            'result' => [
                'data' => [
                    'megabyte_limit' => 20480,
                    'megabytes_used' => 1024,
                    'megabytes_remain' => 19456,
                ],
                'status' => 1,
            ],
        ]);

        self::assertIsString($json);

        $quota = (new MSTV_Hosting_Quota())->parse_cpanel_output($json);

        self::assertIsArray($quota);
        self::assertTrue($quota['available']);
        self::assertSame('cpanel', $quota['source']);
        self::assertSame(21474836480, $quota['total_bytes']);
        self::assertSame(1073741824, $quota['used_bytes']);
        self::assertSame(20401094656, $quota['free_bytes']);
    }

    public function test_cpanel_unlimited_quota_is_unavailable(): void
    {
        $json = json_encode([
            'result' => [
                'data' => [
                    'megabyte_limit' => 0,
                    'megabytes_used' => 1024,
                ],
                'status' => 1,
            ],
        ]);

        self::assertIsString($json);

        self::assertNull((new MSTV_Hosting_Quota())->parse_cpanel_output($json));
    }

    public function test_quota_output_parses_human_readable_units(): void
    {
        $output = "Disk quotas for user example (uid 1000):\n"
            . "     Filesystem  space   quota   limit   grace   files   quota   limit   grace\n"
            . "      /dev/sda1   5G      20G     20G             1234    0       0\n";

        $quota = (new MSTV_Hosting_Quota())->parse_quota_output($output);

        self::assertIsArray($quota);
        self::assertTrue($quota['available']);
        self::assertSame('quota', $quota['source']);
        self::assertSame(21474836480, $quota['total_bytes']);
        self::assertSame(5368709120, $quota['used_bytes']);
        self::assertSame(16106127360, $quota['free_bytes']);
    }

    public function test_quota_output_without_limit_is_unavailable(): void
    {
        $output = "     Filesystem  space   quota   limit   grace   files   quota   limit   grace\n"
            . "      /dev/sda1   5G      0       0             1234    0       0\n";

        self::assertNull((new MSTV_Hosting_Quota())->parse_quota_output($output));
    }

    public function test_quota_output_defaults_to_kilobytes_when_units_are_missing(): void
    {
        $output = "     Filesystem  blocks   quota   limit   grace   files   quota   limit   grace\n"
            . "      /dev/sda1   1048576  20971520 20971520          1234    0       0\n";

        $quota = (new MSTV_Hosting_Quota())->parse_quota_output($output);

        self::assertIsArray($quota);
        self::assertSame(21474836480, $quota['total_bytes']);
        self::assertSame(1073741824, $quota['used_bytes']);
        self::assertSame(20401094656, $quota['free_bytes']);
    }

    public function test_quota_output_accepts_over_quota_markers(): void
    {
        $output = "     Filesystem   space   quota   limit   grace   files   quota   limit   grace\n"
            . "      /dev/sda1   21G*     20G     20G             1234    0       0\n";

        $quota = (new MSTV_Hosting_Quota())->parse_quota_output($output);

        self::assertIsArray($quota);
        self::assertSame(21474836480, $quota['total_bytes']);
        self::assertSame(21474836480, $quota['used_bytes']);
        self::assertSame(0, $quota['free_bytes']);
    }

    public function test_filter_override_short_circuits_detection_and_is_cached(): void
    {
        $calls = 0;

        add_filter(MSTV_Hooks::FILTER_HOST_QUOTA, static function () use (&$calls) {
            ++$calls;

            return [
                'total_bytes' => 1000,
                'used_bytes' => 250,
                'source' => 'override',
            ];
        });

        $detector = new MSTV_Hosting_Quota();
        $first = $detector->detect();
        $second = $detector->detect();

        self::assertSame(1, $calls);
        self::assertTrue($first['available']);
        self::assertSame('override', $first['source']);
        self::assertSame(1000, $first['total_bytes']);
        self::assertSame(750, $first['free_bytes']);
        self::assertSame($first, $second);
    }

    public function test_filter_can_disable_detection(): void
    {
        add_filter(MSTV_Hooks::FILTER_HOST_QUOTA, static fn(): bool => false);

        $quota = (new MSTV_Hosting_Quota())->detect();

        self::assertFalse($quota['available']);
    }
}
