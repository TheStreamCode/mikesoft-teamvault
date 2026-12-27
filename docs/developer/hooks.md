# Developer Hooks

## Overview

Mikesoft TeamVault exposes WordPress actions and filters for integrations, policy customization, and operational observability.

Hook names are defined in `includes/class-mstv-hooks.php`.

## Actions

### `mstv_file_uploaded`

Runs after a file record is created.

Parameters:

- `int $fileId`
- `array $fileData`

Payload keys currently include:

- `display_name`
- `folder_id`
- `extension`
- `mime_type`
- `file_size`

```php
add_action('mstv_file_uploaded', function (int $fileId, array $fileData): void {
    error_log('Uploaded file ID: ' . $fileId);
}, 10, 2);
```

### `mstv_file_deleted`

Runs after a file record and its stored file are deleted.

Parameters:

- `int $fileId`
- `array $fileData`

Payload keys currently include:

- `display_name`
- `folder_id`
- `relative_path`

### `mstv_file_renamed`

Runs after a file display name is updated.

Parameters:

- `int $fileId`
- `string $oldName`
- `string $newName`

### `mstv_file_moved`

Runs after a file is moved to another folder.

Parameters:

- `int $fileId`
- `?int $oldFolderId`
- `?int $newFolderId`

### `mstv_file_downloaded`

Runs before the binary download stream is sent.

Parameters:

- `int $fileId`
- `array $fileData`

Payload keys currently include:

- `display_name`
- `folder_id`
- `extension`
- `mime_type`

### `mstv_file_previewed`

Runs before the preview stream is sent.

Parameters:

- `int $fileId`
- `array $fileData`

Payload keys currently include:

- `display_name`
- `extension`
- `mime_type`

### `mstv_folder_created`

Runs after a folder record is created.

Parameters:

- `int $folderId`
- `array $folderData`

Payload keys currently include:

- `name`
- `parent_id`
- `relative_path`

### `mstv_folder_deleted`

Runs after a folder is deleted.

Parameters:

- `int $folderId`
- `string $folderName`

### `mstv_folder_renamed`

Runs after a folder rename completes.

Parameters:

- `int $folderId`
- `string $oldName`
- `string $newName`

### `mstv_folder_moved`

Runs after a folder is moved under a different parent folder.

Parameters:

- `int $folderId`
- `?int $oldParentId`
- `?int $newParentId`

`$oldParentId` and `$newParentId` are `null` for folders at the storage root.

### `mstv_export_started`

Runs when a ZIP export starts.

Parameters:

- `?int $folderId`
- `string $zipPath`

`$folderId` is `null` for selected-folder exports that are built as a combined archive.

### `mstv_export_completed`

Runs after a ZIP export archive is created and before it is streamed.

Parameters:

- `?int $folderId`
- `string $zipPath`
- `int $filesCount`

### `mstv_access_denied`

Runs when a request is rejected by the per-folder permission engine (since 2.6).

Parameters:

- `int $userId`
- `?int $folderId` (`null` for the storage root)
- `string $action` (one of `view`, `upload`, `download`, `delete`, `manage`)

```php
add_action('mstv_access_denied', function (int $userId, ?int $folderId, string $action): void {
    error_log(sprintf('TeamVault denied %s on folder %s for user %d', $action, $folderId ?? 'root', $userId));
}, 10, 3);
```

### `mstv_maintenance_started`

Runs before a shared maintenance operation starts.

Parameters:

- `string $operation` (currently `cleanup_orphans` or `reindex_storage`)

```php
add_action('mstv_maintenance_started', function (string $operation): void {
    error_log('TeamVault maintenance started: ' . $operation);
});
```

### `mstv_maintenance_completed`

Runs after a shared maintenance operation finishes.

Parameters:

- `string $operation`
- `array $result` (operation-specific counts; includes `success` and `error` for `reindex_storage`)

```php
add_action('mstv_maintenance_completed', function (string $operation, array $result): void {
    error_log('TeamVault maintenance finished: ' . $operation . ' ' . wp_json_encode($result));
}, 10, 2);
```

### `mstv_file_updated`

Runs after a file binary is replaced by a new version or an older version is restored.

Parameters:

- `int $fileId`
- `array $fileData` with at least `display_name` and either `version_id` (new version saved) or `restored_version_id`.

### `mstv_file_trashed`

Runs after a file is moved to the trash.

Parameters:

- `int $fileId`
- `array $fileData` with `display_name`, `folder_id`, and `trash_id`.

### `mstv_file_restored`

Runs after a trashed file is restored into the vault.

Parameters:

- `int $fileId`
- `array $fileData` with `display_name` and `folder_id`.

### `mstv_trash_purged`

Runs after a trashed file is permanently deleted.

Parameters:

- `int $trashId`
- `array $trashData` with `original_file_id` and `display_name`.

### `mstv_share_accessed`

Runs when a public share link is redeemed and the download starts.

Parameters:

- `int $shareId`
- `int $fileId`

## Filters

### `mstv_allowed_extensions`

Filters the resolved allowed upload extensions.

Parameters:

- `array $extensions`

```php
add_filter('mstv_allowed_extensions', function (array $extensions): array {
    $extensions[] = 'md';
    return array_values(array_unique($extensions));
});
```

Custom extensions must also declare their accepted detected MIME signatures through
`mstv_extension_mime_map`; adding an extension alone does not bypass file-type validation.

### `mstv_extension_mime_map`

Filters the extension-to-MIME map used to verify uploaded and reindexed files.

Parameters:

- `array<string, string[]> $mimeMap`

```php
add_filter('mstv_extension_mime_map', function (array $mimeMap): array {
    $mimeMap['md'] = ['text/plain', 'text/markdown'];
    return $mimeMap;
});
```

Keep each entry limited to MIME signatures that are valid for that extension. MIME types that
TeamVault rejects globally cannot be re-enabled through this filter.

### `mstv_max_file_size`

Filters the maximum file size in bytes.

Parameters:

- `int $bytes`

The effective upload limit is this filtered value bounded by the PHP server limit reported by
`wp_max_upload_size()`. Values saved through the settings form or the REST API are clamped to that
server limit, and the settings page displays the effective value, so the form always remains
saveable.

### `mstv_storage_path`

Filters the resolved storage path after plugin settings are applied.

Parameters:

- `string $path`

```php
add_filter('mstv_storage_path', function (string $path): string {
    return WP_CONTENT_DIR . '/teamvault-private';
});
```

### `mstv_hosting_quota`

Filters or disables automatic hosting account quota detection. Detection order: the filter override, the cPanel/CloudLinux UAPI CLI (`Quota::get_quota_info`), then the standard `quota` command used by other Linux panels (Plesk, DirectAdmin, CWP, ISPConfig). On Windows/IIS, or when PHP cannot run the commands, the plugin uses the filesystem volume values instead.

Parameters:

- `mixed $quota` (`null` by default)

Return an array with `total_bytes` and `used_bytes` (and optionally `source`) to override detection:

```php
add_filter('mstv_hosting_quota', function ($quota) {
    return [
        'total_bytes' => 20 * GB_IN_BYTES,
        'used_bytes' => 5 * GB_IN_BYTES,
        'source' => 'account',
    ];
});
```

### `mstv_file_name`

Filters the display name used during upload before final normalization.

Parameters:

- `string $name`
- `string $originalName`

### `mstv_upload_validation`

Filters the final upload validation result.

Parameters:

- `array $result`
- `array $files`

The `$result` array currently contains:

- `valid` (`bool`)
- `errors` (`array`)
- `extension` (`string`, when available)
- `mime_type` (`string`, when available)
- `size` (`int`, when available)

```php
add_filter('mstv_upload_validation', function (array $result, array $files): array {
    if (($result['valid'] ?? false) && str_ends_with(strtolower((string) ($files['name'] ?? '')), '.csv')) {
        $result['errors'][] = 'CSV uploads are disabled by site policy.';
        $result['valid'] = false;
    }

    return $result;
}, 10, 2);
```

### `mstv_notification_recipients`

Filters the email addresses that will receive a notification event after the
configured administrators, users, and groups have been resolved and, when
folder-aware delivery is enabled, filtered by folder access.

Parameters:

- `string[] $emails`
- `string $event` (`upload`, `download`, `delete`, or `access_denied`)
- `?int $folderId`

```php
add_filter('mstv_notification_recipients', function (array $emails, string $event, ?int $folderId): array {
    if ($event === 'access_denied') {
        return array_values(array_intersect($emails, ['security@example.test']));
    }

    return $emails;
}, 10, 3);
```

## Notes

- These hooks are intended for WordPress customizations and must be used from site code, custom plugins, or mu-plugins.
- Hook payloads reflect the current implementation and may expand in future releases.
- Email notifications are folder-aware by default: selected users and groups receive an event only when they can view the folder that produced it, while administrators remain included if the administrator recipient option is enabled. Site owners can disable this behavior in TeamVault → Notifications, and `mstv_notification_recipients` can refine the final list.
- Since 3.3.0, folder permission rules can only be read or changed through the
  governance REST endpoints by administrators or users whose `manage` grant
  comes from an explicit folder rule (`MSTV_Permissions::has_rule_based_manage()`).
  The browser payload exposes this as a `can_manage_rules` flag alongside the
  per-folder action map, plus a `can_manage_root_rules` flag for the Home
  (virtual root, folder id 0) permissions dialog and a `has_root_rules` flag
  for the Home restricted badge. The `mstv/v1/search` response includes
  matching folders (filtered by the view scope) in addition to files.
