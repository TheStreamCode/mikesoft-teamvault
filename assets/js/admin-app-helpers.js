/**
 * Pure admin-app helpers for Mikesoft TeamVault.
 *
 * This file must stay dependency-free (no PDM object, no fetch, no DOM) so the
 * functions are unit-testable with `node --test tests/pdm-helpers.test.mjs`.
 * Impure values (REST base URL, current location) are passed in by callers;
 * when omitted they fall back to the localized runtime configuration.
 */
(function (window) {
    'use strict';

    const PDMHelpers = {
        escapeHtml(text) {
            const characters = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };

            return String(text ?? '').replace(/[&<>"']/g, character => characters[character]);
        },

        buildApiUrl(endpoint, restUrl) {
            const configuredBase = restUrl === undefined && typeof window.mstvConfig === 'object'
                ? window.mstvConfig.restUrl
                : restUrl;

            const base = String(configuredBase || '').replace(/\/+$/, '');
            const path = String(endpoint || '').replace(/^\/+/, '');

            if (base.includes('?')) {
                const queryIndex = path.indexOf('?');

                if (queryIndex === -1) {
                    return `${base}/${path}`;
                }

                return `${base}/${path.substring(0, queryIndex)}&${path.substring(queryIndex + 1)}`;
            }

            return `${base}/${path}`;
        },

        computeStorageBreakdown(stats) {
            const source = stats && typeof stats === 'object' ? stats : {};
            const disk = source.disk && typeof source.disk === 'object' ? source.disk : {};
            const teamVaultBytes = Math.max(0, Number(source.plugin_used_bytes) || 0);
            const totalBytes = Math.max(0, Number(disk.total_bytes) || 0);
            const available = Boolean(disk.available) && totalBytes > 0;

            if (!available) {
                return {
                    available: false,
                    totalBytes: 0,
                    freeBytes: 0,
                    usedBytes: 0,
                    teamVaultBytes,
                    otherBytes: 0,
                    teamVaultPercentage: 0,
                    otherPercentage: 0,
                    freePercentage: 0
                };
            }

            const freeBytes = Math.min(totalBytes, Math.max(0, Number(disk.free_bytes) || 0));
            const usedBytes = Math.max(0, totalBytes - freeBytes);
            const teamVaultBarBytes = Math.min(teamVaultBytes, usedBytes);
            const otherBytes = Math.max(0, usedBytes - teamVaultBarBytes);
            const percentage = bytes => Math.max(0, Math.min(100, (bytes / totalBytes) * 100));

            return {
                available: true,
                totalBytes,
                freeBytes,
                usedBytes,
                teamVaultBytes,
                otherBytes,
                teamVaultPercentage: percentage(teamVaultBarBytes),
                otherPercentage: percentage(otherBytes),
                freePercentage: percentage(freeBytes)
            };
        },

        normalizeSameOriginUrl(value, href) {
            const baseHref = href === undefined && typeof window.location === 'object'
                ? window.location.href
                : href;

            try {
                const url = new URL(String(value || ''), baseHref);
                const baseOrigin = new URL(baseHref).origin;

                if (!['http:', 'https:'].includes(url.protocol) || url.origin !== baseOrigin) {
                    return '';
                }

                return url.toString();
            } catch (error) {
                return '';
            }
        }
    };

    window.PDMHelpers = PDMHelpers;
})(typeof window !== 'undefined' ? window : globalThis);
