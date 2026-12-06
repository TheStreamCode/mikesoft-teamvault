<?php

defined('ABSPATH') || exit;

/**
 * Best-effort detection of the hosting account disk quota.
 *
 * Shared hosting panels keep the account quota outside the filesystem, so
 * disk_free_space() reports the whole server volume. This class reads the
 * quota from the cPanel UAPI (CLI) or the standard quota command when the
 * host exposes it, and reports "unavailable" otherwise. The result is cached
 * to avoid running a process on every File Manager request.
 *
 * Detection chain:
 * 1. The mstv_hosting_quota filter (override or disable).
 * 2. cPanel/CloudLinux: the uapi binary, full path first as CloudLinux requires.
 * 3. Other Linux panels (Plesk, DirectAdmin, CWP, ISPConfig, ...): quota(1).
 * 4. Windows/IIS or a host without exec(): unavailable, the caller falls back
 *    to the filesystem volume values.
 */
class MSTV_Hosting_Quota
{
    private const CACHE_TTL = 300;
    private const FAILURE_CACHE_TTL = 900;
    private const BYTES_PER_MB = 1048576;

    public function detect(): array
    {
        $cached = get_transient($this->get_cache_key());

        if (is_array($cached) && isset($cached['available'])) {
            return $cached;
        }

        $quota = $this->detect_uncached();

        set_transient(
            $this->get_cache_key(),
            $quota,
            !empty($quota['available']) ? self::CACHE_TTL : self::FAILURE_CACHE_TTL
        );

        return $quota;
    }

    public function clear_cache(): void
    {
        delete_transient($this->get_cache_key());
    }

    /**
     * Parse a cPanel UAPI Quota::get_quota_info JSON response.
     */
    public function parse_cpanel_output(string $output): ?array
    {
        $start = strpos($output, '{');
        $end = strrpos($output, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $decoded = json_decode(substr($output, $start, $end - $start + 1), true);

        if (!is_array($decoded) || (int) ($decoded['result']['status'] ?? 0) !== 1) {
            return null;
        }

        $data = $decoded['result']['data'] ?? null;

        if (!is_array($data)) {
            return null;
        }

        $limitMb = $data['megabyte_limit'] ?? 0;
        $usedMb = $data['megabytes_used'] ?? 0;

        if (!is_numeric($limitMb) || (float) $limitMb <= 0 || !is_numeric($usedMb)) {
            return null;
        }

        $totalBytes = (float) $limitMb * self::BYTES_PER_MB;
        $usedBytes = (float) $usedMb * self::BYTES_PER_MB;

        if ($totalBytes > PHP_INT_MAX || $usedBytes > PHP_INT_MAX) {
            return null;
        }

        return $this->normalize([
            'source' => 'cpanel',
            'total_bytes' => $totalBytes,
            'used_bytes' => $usedBytes,
        ]);
    }

    /**
     * Parse the output of quota(1) and use the first filesystem with a limit.
     *
     * Handles both `quota -s` (human-readable suffixes) and plain `quota`
     * (1K blocks). A `*` marker after a value means "over quota" and is ignored.
     */
    public function parse_quota_output(string $output): ?array
    {
        $pattern = '/^\s*\S+\s+([\d.]+)\s*([KMGTP]?)\*?\s+([\d.]+)\s*([KMGTP]?)\*?\s+([\d.]+)\s*([KMGTP]?)\*?/i';

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (!preg_match($pattern, $line, $matches)) {
                continue;
            }

            $used = $this->to_bytes($matches[1], $matches[2]);
            $softLimit = $this->to_bytes($matches[3], $matches[4]);
            $hardLimit = $this->to_bytes($matches[5], $matches[6]);
            $limit = $hardLimit > 0 ? $hardLimit : $softLimit;

            if ($limit <= 0 || $used < 0) {
                continue;
            }

            return $this->normalize([
                'source' => 'quota',
                'total_bytes' => $limit,
                'used_bytes' => $used,
            ]);
        }

        return null;
    }

    private function detect_uncached(): array
    {
        $override = class_exists('MSTV_Hooks')
            ? MSTV_Hooks::filter_host_quota(null)
            : apply_filters('mstv_hosting_quota', null);

        if (is_array($override)) {
            return $this->normalize($override);
        }

        if ($override === false) {
            return $this->unavailable();
        }

        if (
            DIRECTORY_SEPARATOR === '\\'
            || (!function_exists('exec') && !function_exists('shell_exec'))
        ) {
            return $this->unavailable();
        }

        // Do not query the quota of a root-owned PHP process.
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            return $this->unavailable();
        }

        $cpanel = $this->detect_cpanel();

        if ($cpanel !== null) {
            return $cpanel;
        }

        return $this->detect_quota_command() ?? $this->unavailable();
    }

    private function detect_cpanel(): ?array
    {
        // CloudLinux requires the full uapi path; the bare name is a last resort
        // for non-CloudLinux cPanel servers that expose it in PATH.
        $binaries = ['/usr/local/cpanel/bin/uapi', '/usr/bin/uapi', 'uapi'];

        foreach ($binaries as $binary) {
            $output = $this->run_command($binary . ' --output=json Quota get_quota_info');

            if ($output === '') {
                continue;
            }

            $quota = $this->parse_cpanel_output($output);

            if ($quota !== null) {
                return $quota;
            }
        }

        return null;
    }

    private function detect_quota_command(): ?array
    {
        $binaries = ['/usr/bin/quota', '/usr/local/bin/quota', '/bin/quota', 'quota'];

        foreach ($binaries as $binary) {
            foreach ([' -s', ''] as $flags) {
                $output = $this->run_command($binary . $flags);

                if ($output === '') {
                    continue;
                }

                $quota = $this->parse_quota_output($output);

                if ($quota !== null) {
                    return $quota;
                }
            }
        }

        return null;
    }

    /**
     * Run a fixed command. No user input reaches the command line.
     *
     * Paths are not pre-checked with is_executable(): open_basedir can make it
     * return false even when exec() of the binary still works.
     */
    private function run_command(string $command): string
    {
        if (function_exists('exec')) {
            $output = [];
            $exitCode = 0;

            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Fixed cPanel/CloudLinux quota command, no user input, cached result.
            @exec($command . ' 2>/dev/null', $output, $exitCode);

            if ($exitCode === 0 && $output !== []) {
                return implode("\n", $output);
            }

            return '';
        }

        if (function_exists('shell_exec')) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- Fallback for hosts that disable exec but keep shell_exec; fixed command, no user input, cached result.
            $output = @shell_exec($command . ' 2>/dev/null');

            return is_string($output) ? trim($output) : '';
        }

        return '';
    }

    private function normalize(array $quota): array
    {
        $totalValue = $quota['total_bytes'] ?? 0;
        $usedValue = $quota['used_bytes'] ?? 0;

        if (
            !is_numeric($totalValue)
            || !is_numeric($usedValue)
            || (float) $totalValue > PHP_INT_MAX
            || (float) $usedValue > PHP_INT_MAX
        ) {
            return $this->unavailable();
        }

        $total = max(0, (int) $totalValue);

        if ($total <= 0) {
            return $this->unavailable();
        }

        $used = max(0, (int) $usedValue);
        $used = min($used, $total);
        $free = max(0, $total - $used);

        return [
            'available' => true,
            'source' => (string) ($quota['source'] ?? 'account'),
            'total_bytes' => $total,
            'free_bytes' => $free,
            'used_bytes' => $used,
            'free_percentage' => round(($free / $total) * 100, 2),
        ];
    }

    private function unavailable(): array
    {
        return [
            'available' => false,
            'source' => 'host',
            'total_bytes' => 0,
            'free_bytes' => 0,
            'used_bytes' => 0,
            'free_percentage' => 0,
        ];
    }

    private function to_bytes(string $value, string $unit): float
    {
        $multipliers = [
            '' => 1024,
            'K' => 1024,
            'M' => 1048576,
            'G' => 1073741824,
            'T' => 1099511627776,
            'P' => 1125899906842624,
        ];

        $multiplier = $multipliers[strtoupper($unit)] ?? 1024;

        return (float) $value * $multiplier;
    }

    private function get_cache_key(): string
    {
        return 'mstv_host_quota_' . md5(ABSPATH);
    }
}
