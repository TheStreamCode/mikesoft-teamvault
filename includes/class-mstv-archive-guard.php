<?php

defined('ABSPATH') || exit;

/**
 * Validation gate for imported ZIP archives.
 *
 * Rejects unsafe entry names, oversized payloads and suspicious compression
 * ratios before any file is extracted.
 */
final class MSTV_Archive_Guard
{
    public const MAX_ENTRIES = 10000;
    public const MAX_UNCOMPRESSED_BYTES = 2147483648;
    public const MAX_COMPRESSION_RATIO = 100;

    /**
     * @return array{entries:int,uncompressed_bytes:int}|\WP_Error
     */
    public static function inspect(string $zipPath, int $maxUncompressedBytes = self::MAX_UNCOMPRESSED_BYTES)
    {
        if (!class_exists('ZipArchive')) {
            return new \WP_Error(
                'mstv_zip_unavailable',
                __('ZipArchive is not available on this server. Contact the server administrator.', 'mikesoft-teamvault')
            );
        }

        if (!is_file($zipPath) || !is_readable($zipPath)) {
            return new \WP_Error(
                'mstv_zip_unreadable',
                __('Unable to read the ZIP file.', 'mikesoft-teamvault')
            );
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return new \WP_Error(
                'mstv_zip_open',
                __('Unable to read the ZIP file.', 'mikesoft-teamvault')
            );
        }

        $entries = 0;
        $totalBytes = 0;

        try {
            $numFiles = $zip->numFiles;

            for ($index = 0; $index < $numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if (!is_array($stat)) {
                    continue;
                }

                $name = (string) ($stat['name'] ?? '');

                if (!self::is_safe_entry_name($name)) {
                    return new \WP_Error(
                        'mstv_zip_entry',
                        __('The ZIP archive contains an unsafe path.', 'mikesoft-teamvault')
                    );
                }

                $entries++;

                if ($entries > self::MAX_ENTRIES) {
                    return new \WP_Error(
                        'mstv_zip_entries',
                        __('The ZIP archive contains too many entries.', 'mikesoft-teamvault')
                    );
                }

                if (substr(str_replace('\\', '/', $name), -1) === '/') {
                    continue;
                }

                $size = (int) ($stat['size'] ?? 0);
                $compressed = (int) ($stat['comp_size'] ?? 0);
                $totalBytes += max(0, $size);

                if ($maxUncompressedBytes > 0 && $totalBytes > $maxUncompressedBytes) {
                    return new \WP_Error(
                        'mstv_zip_size',
                        __('The ZIP archive is too large to import.', 'mikesoft-teamvault')
                    );
                }

                if ($compressed > 0 && $size > 0 && ($size / $compressed) > self::MAX_COMPRESSION_RATIO) {
                    return new \WP_Error(
                        'mstv_zip_ratio',
                        __('The ZIP archive has an invalid compression ratio.', 'mikesoft-teamvault')
                    );
                }
            }
        } finally {
            $zip->close();
        }

        return [
            'entries' => $entries,
            'uncompressed_bytes' => $totalBytes,
        ];
    }

    public static function is_safe_entry_name(string $name): bool
    {
        if ($name === '' || strpos($name, "\0") !== false) {
            return false;
        }

        $normalized = str_replace('\\', '/', $name);

        if (str_starts_with($normalized, '/') || preg_match('#^[A-Za-z]:#', $normalized) === 1) {
            return false;
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }
}
