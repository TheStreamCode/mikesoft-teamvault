<?php

defined('ABSPATH') || exit;

class MSTV_Hooks
{
    public const FILE_UPLOADED = 'mstv_file_uploaded';
    public const FILE_DELETED = 'mstv_file_deleted';
    public const FILE_RENAMED = 'mstv_file_renamed';
    public const FILE_MOVED = 'mstv_file_moved';
    public const FILE_DOWNLOADED = 'mstv_file_downloaded';
    public const FILE_PREVIEWED = 'mstv_file_previewed';
    public const FILE_UPDATED = 'mstv_file_updated';

    public const FOLDER_CREATED = 'mstv_folder_created';
    public const FOLDER_DELETED = 'mstv_folder_deleted';
    public const FOLDER_RENAMED = 'mstv_folder_renamed';
    public const FOLDER_MOVED = 'mstv_folder_moved';

    public const EXPORT_STARTED = 'mstv_export_started';
    public const EXPORT_COMPLETED = 'mstv_export_completed';

    public const ACCESS_DENIED = 'mstv_access_denied';

    public const MAINTENANCE_STARTED = 'mstv_maintenance_started';
    public const MAINTENANCE_COMPLETED = 'mstv_maintenance_completed';

    public const FILE_TRASHED = 'mstv_file_trashed';
    public const FILE_RESTORED = 'mstv_file_restored';
    public const TRASH_PURGED = 'mstv_trash_purged';
    public const SHARE_ACCESSED = 'mstv_share_accessed';

    public const FILTER_ALLOWED_EXTENSIONS = 'mstv_allowed_extensions';
    public const FILTER_MAX_FILE_SIZE = 'mstv_max_file_size';
    public const FILTER_STORAGE_PATH = 'mstv_storage_path';
    public const FILTER_FILE_NAME = 'mstv_file_name';
    public const FILTER_UPLOAD_VALIDATION = 'mstv_upload_validation';
    public const FILTER_NOTIFICATION_RECIPIENTS = 'mstv_notification_recipients';
    public const FILTER_HOST_QUOTA = 'mstv_hosting_quota';

    public static function do_file_uploaded(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_UPLOADED, $fileId, $fileData);
    }

    public static function do_file_deleted(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_DELETED, $fileId, $fileData);
    }

    public static function do_file_renamed(int $fileId, string $oldName, string $newName): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_RENAMED, $fileId, $oldName, $newName);
    }

    public static function do_file_moved(int $fileId, ?int $oldFolderId, ?int $newFolderId): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_MOVED, $fileId, $oldFolderId, $newFolderId);
    }

    public static function do_file_downloaded(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_DOWNLOADED, $fileId, $fileData);
    }

    public static function do_file_previewed(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_PREVIEWED, $fileId, $fileData);
    }

    /**
     * @param array<string,mixed> $fileData
     */
    public static function do_file_updated(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_UPDATED, $fileId, $fileData);
    }

    public static function do_folder_created(int $folderId, array $folderDate): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FOLDER_CREATED, $folderId, $folderDate);
    }

    public static function do_folder_deleted(int $folderId, string $folderName): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FOLDER_DELETED, $folderId, $folderName);
    }

    public static function do_folder_renamed(int $folderId, string $oldName, string $newName): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FOLDER_RENAMED, $folderId, $oldName, $newName);
    }

    public static function do_folder_moved(int $folderId, ?int $oldParentId, ?int $newParentId): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FOLDER_MOVED, $folderId, $oldParentId, $newParentId);
    }

    public static function do_export_started(?int $folderId, string $zipPath): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::EXPORT_STARTED, $folderId, $zipPath);
    }

    public static function do_export_completed(?int $folderId, string $zipPath, int $filesCount): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::EXPORT_COMPLETED, $folderId, $zipPath, $filesCount);
    }

    public static function do_access_denied(int $userId, ?int $folderId, string $action): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::ACCESS_DENIED, $userId, $folderId, $action);
    }

    public static function do_maintenance_started(string $operation): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::MAINTENANCE_STARTED, $operation);
    }

    /**
     * @param array<string,mixed> $result
     */
    public static function do_maintenance_completed(string $operation, array $result): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::MAINTENANCE_COMPLETED, $operation, $result);
    }

    /**
     * @param array<string,mixed> $fileData
     */
    public static function do_file_trashed(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_TRASHED, $fileId, $fileData);
    }

    /**
     * @param array<string,mixed> $fileData
     */
    public static function do_file_restored(int $fileId, array $fileData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::FILE_RESTORED, $fileId, $fileData);
    }

    /**
     * @param array<string,mixed> $trashData
     */
    public static function do_trash_purged(int $trashId, array $trashData): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::TRASH_PURGED, $trashId, $trashData);
    }

    public static function do_share_accessed(int $shareId, int $fileId): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        do_action(self::SHARE_ACCESSED, $shareId, $fileId);
    }

    public static function filter_allowed_extensions(array $extensions): array
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_ALLOWED_EXTENSIONS, $extensions);
    }

    public static function filter_max_file_size(int $bytes): int
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_MAX_FILE_SIZE, $bytes);
    }

    public static function filter_storage_path(string $path): string
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_STORAGE_PATH, $path);
    }

    public static function filter_file_name(string $name, string $originalName): string
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_FILE_NAME, $name, $originalName);
    }

    public static function filter_upload_validation(array $result, array $files): array
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_UPLOAD_VALIDATION, $result, $files);
    }

    /**
     * @param string[] $emails
     * @return string[]
     */
    public static function filter_notification_recipients(array $emails, string $event, ?int $folderId): array
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_NOTIFICATION_RECIPIENTS, $emails, $event, $folderId);
    }

    /**
     * Override, or disable with false, the detected hosting account quota.
     *
     * @param mixed $quota Null to keep detection, an array to override, false to disable.
     * @return mixed
     */
    public static function filter_host_quota(mixed $quota): mixed
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name is prefixed in constant value.
        return apply_filters(self::FILTER_HOST_QUOTA, $quota);
    }
}