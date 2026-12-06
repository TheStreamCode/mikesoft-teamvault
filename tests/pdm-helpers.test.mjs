/**
 * Behavioral tests for the pure admin-app helpers.
 *
 * Run with: node --test tests/pdm-helpers.test.mjs
 */

import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import vm from 'node:vm';

const helpersSource = fs.readFileSync(
    path.join(import.meta.dirname, '..', 'assets', 'js', 'admin-app-helpers.js'),
    'utf8'
);

function loadHelpers({ mstvConfig = null, href = 'http://example.test/wp-admin/admin.php' } = {}) {
    const sandboxWindow = {
        mstvConfig,
        location: new URL(href)
    };

    const sandbox = {
        window: sandboxWindow,
        URL
    };
    sandbox.globalThis = sandbox;

    vm.runInNewContext(helpersSource, sandbox, { filename: 'admin-app-helpers.js' });

    return sandboxWindow.PDMHelpers;
}

test('escapeHtml encodes all five HTML-significant characters including both quote types', () => {
    const helpers = loadHelpers();

    assert.equal(helpers.escapeHtml('<a href="x" data-y=\'z\'>A & B</a>'),
        '&lt;a href=&quot;x&quot; data-y=&#039;z&#039;&gt;A &amp; B&lt;/a&gt;');
    assert.equal(helpers.escapeHtml(null), '');
    assert.equal(helpers.escapeHtml(undefined), '');
    assert.equal(helpers.escapeHtml(42), '42');
});

test('escapeHtml leaves plain text untouched', () => {
    const helpers = loadHelpers();

    assert.equal(helpers.escapeHtml('Quarterly report (final).pdf'), 'Quarterly report (final).pdf');
});

test('buildApiUrl joins pretty-permalink REST bases', () => {
    const helpers = loadHelpers();

    assert.equal(
        helpers.buildApiUrl('files/upload', 'http://example.test/wp-json/mstv/v1/'),
        'http://example.test/wp-json/mstv/v1/files/upload'
    );
});

test('buildApiUrl appends query-style REST route arguments with &', () => {
    const helpers = loadHelpers();

    const base = 'http://example.test/?rest_route=/mstv/v1';

    assert.equal(
        helpers.buildApiUrl('folders', base),
        'http://example.test/?rest_route=/mstv/v1/folders'
    );
    assert.equal(
        helpers.buildApiUrl('browser?page=2', base),
        'http://example.test/?rest_route=/mstv/v1/browser&page=2'
    );
});

test('buildApiUrl normalizes duplicated slashes in base and endpoint', () => {
    const helpers = loadHelpers();

    assert.equal(
        helpers.buildApiUrl('/files/upload', 'http://example.test/wp-json/mstv/v1///'),
        'http://example.test/wp-json/mstv/v1/files/upload'
    );
});

test('buildApiUrl falls back to the localized runtime configuration', () => {
    const helpers = loadHelpers({ mstvConfig: { restUrl: 'http://example.test/wp-json/mstv/v1/' } });

    assert.equal(
        helpers.buildApiUrl('settings'),
        'http://example.test/wp-json/mstv/v1/settings'
    );
});

test('normalizeSameOriginUrl accepts same-origin http and https absolute URLs', () => {
    const helpers = loadHelpers({ href: 'http://example.test/wp-admin/admin.php' });

    assert.equal(
        helpers.normalizeSameOriginUrl('http://example.test/wp-admin/admin-post.php?action=x'),
        'http://example.test/wp-admin/admin-post.php?action=x'
    );
});

test('normalizeSameOriginUrl resolves relative URLs against the admin location', () => {
    const helpers = loadHelpers({ href: 'http://example.test/wp-admin/admin.php' });

    assert.equal(
        helpers.normalizeSameOriginUrl('/wp-admin/admin-post.php?action=x'),
        'http://example.test/wp-admin/admin-post.php?action=x'
    );
});

test('normalizeSameOriginUrl rejects cross-origin and dangerous schemes', () => {
    const helpers = loadHelpers({ href: 'http://example.test/wp-admin/admin.php' });

    assert.equal(helpers.normalizeSameOriginUrl('https://evil.example/steal'), '');
    assert.equal(helpers.normalizeSameOriginUrl('javascript:alert(1)'), '');
    assert.equal(helpers.normalizeSameOriginUrl('data:text/html,hi'), '');
});

test('normalizeSameOriginUrl resolves empty values to the same-origin base location (legacy behavior)', () => {
    const helpers = loadHelpers({ href: 'http://example.test/wp-admin/admin.php' });

    // new URL('', href) resolves to the base itself; same-origin, so the
    // normalizer accepts it exactly like the previous inline implementation.
    assert.equal(helpers.normalizeSameOriginUrl(''), 'http://example.test/wp-admin/admin.php');
    assert.equal(helpers.normalizeSameOriginUrl(null), 'http://example.test/wp-admin/admin.php');
});

test('normalizeSameOriginUrl falls back to the current window location', () => {
    const helpers = loadHelpers({ href: 'http://example.test/wp-admin/admin.php' });

    assert.equal(
        helpers.normalizeSameOriginUrl('http://example.test/wp-json/mstv/v1/settings'),
        'http://example.test/wp-json/mstv/v1/settings'
    );
});

test('computeStorageBreakdown separates TeamVault, other volume usage and free space', () => {
    const helpers = loadHelpers();
    const result = helpers.computeStorageBreakdown({
        plugin_used_bytes: 100,
        disk: { available: true, total_bytes: 1000, free_bytes: 400, used_bytes: 600 }
    });

    assert.equal(result.available, true);
    assert.equal(result.teamVaultBytes, 100);
    assert.equal(result.otherBytes, 500);
    assert.equal(result.freeBytes, 400);
    assert.equal(result.teamVaultPercentage, 10);
    assert.equal(result.otherPercentage, 50);
    assert.equal(result.freePercentage, 40);
});

test('computeStorageBreakdown reports unavailable disk stats without inventing capacity', () => {
    const helpers = loadHelpers();
    const result = helpers.computeStorageBreakdown({
        plugin_used_bytes: 100,
        disk: { available: false, total_bytes: 0, free_bytes: 0, used_bytes: 0 }
    });

    assert.equal(result.available, false);
    assert.equal(result.teamVaultBytes, 100);
    assert.equal(result.totalBytes, 0);
    assert.equal(result.freeBytes, 0);
    assert.equal(result.otherBytes, 0);
    assert.equal(result.teamVaultPercentage, 0);
    assert.equal(result.otherPercentage, 0);
    assert.equal(result.freePercentage, 0);
});

test('computeStorageBreakdown treats zero capacity and negative values safely', () => {
    const helpers = loadHelpers();
    const zero = helpers.computeStorageBreakdown({
        plugin_used_bytes: 0,
        disk: { available: true, total_bytes: 0, free_bytes: 0 }
    });
    const clamped = helpers.computeStorageBreakdown({
        plugin_used_bytes: 5000,
        disk: { available: true, total_bytes: 1000, free_bytes: -50 }
    });

    assert.equal(zero.available, false);

    assert.equal(clamped.available, true);
    assert.equal(clamped.freeBytes, 0);
    assert.equal(clamped.usedBytes, 1000);
    assert.equal(clamped.otherBytes, 0);
    assert.equal(clamped.teamVaultPercentage, 100);
    assert.equal(clamped.otherPercentage, 0);
    assert.equal(clamped.freePercentage, 0);
});
