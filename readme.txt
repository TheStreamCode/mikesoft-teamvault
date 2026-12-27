=== Mikesoft TeamVault ===
Contributors: thestreamcode
Donate link: https://github.com/sponsors/TheStreamCode
Tags: documents, secure, collaboration, privacy, file-manager
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.7.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private document workspace for WordPress: protected storage, groups, per-folder permissions, previews, ZIP export, quotas, reports, and notifications.

== Description ==

Mikesoft TeamVault adds a private document workspace inside the WordPress admin for teams, agencies, partners, and back-office operations that need controlled access to shared files.

Product page: https://mikesoft.it/teamvault

Instead of exposing documents through normal Media Library URLs, TeamVault keeps files in protected storage and delivers access through authenticated WordPress workflows.

TeamVault is a strong fit for:

* internal company document areas
* agency-to-client document sharing managed from WordPress admin
* partner or vendor file exchanges that should stay private
* operational archives that must stay separate from the public Media Library

What you can do with TeamVault:

* Upload files with drag and drop
* Organize documents in folders
* Rename, move, preview, download, and delete files from one interface
* Export a folder or the full library as ZIP
* Track uploads, downloads, moves, and deletions in the activity log
* Organize users into groups and grant per-folder permissions (view, upload, download, delete, manage), including Home (root) folder permissions
* Allow preview-only access without download for sensitive documents
* Set per-user or per-group storage quotas
* Review access reports and export the activity log to CSV
* Send email notifications on key document events, with folder-aware recipients
* Restore deleted files from a trash with configurable retention
* Move, delete, or download several files at once
* Restore a TeamVault ZIP export, including folder names and checksums
* Share a single file through an expiring, revocable link with an optional password
* Copy attachments from the Media Library into the vault
* Keep optional local versions when a file is replaced
* Automate maintenance with WP-CLI commands

Why use TeamVault instead of the Media Library?

* It creates a dedicated private workspace for documents that should not mix with public website assets.
* It adds capability-based access control with an optional per-user whitelist.
* It keeps storage, maintenance, and export workflows focused on private documents instead of general media management.

Privacy and access control:

* Files are stored outside the normal Media Library workflow
* Access is controlled by the `manage_private_documents` capability, which allows full workspace actions including upload, download, export, rename, move, and delete
* Optional per-folder permissions limit access to specific users or groups with granular actions and inheritance; Home (root) rules restrict root-level items and folders without their own rules, folders with no rules keep the capability-based behavior, and administrators always retain full access
* Settings, groups, quotas, notifications, reports, activity logs, whitelist management, and maintenance tools require administrator-level `manage_options` access
* Optional whitelist mode adds a second authorization layer for selected users
* Cleanup and reindex tools help recover from migrations with missing binaries

Key features:

* Private document storage separated from the Media Library workflow
* Capability-based access control with optional per-user whitelist mode
* TeamVault groups independent from WordPress roles
* Per-folder permissions with granular actions (view, upload, download, delete, manage) and inheritance
* Home (root) permissions managed from the File Manager, inherited by folders without their own rules
* Preview-only access that blocks download and ZIP export
* Per-user and per-group storage quotas enforced before upload
* Access reports by user, file, or folder, with CSV export of the activity log
* Email notifications for upload, download, delete, and access-denied events, restricted to recipients who can view the folder unless the site owner opts out
* Folder create, rename, move, and delete operations
* Drag-and-drop uploads with upload validation and clear error messages
* Inline preview for supported files, including PDFs
* ZIP export for folders or the full library
* Activity logging for uploads, downloads, previews, moves, and deletions
* Maintenance tools for orphan cleanup and storage reindex
* Storage widget with TeamVault usage and automatic hosting account quota detection (cPanel/CloudLinux), with volume fallback
* Interface available in English, Italian, French, Spanish, and German, automatically matched to the WordPress language

== Installation ==

1. Upload the `mikesoft-teamvault` folder to `/wp-content/plugins/`, or install it from the WordPress plugin screen.
2. Activate the plugin.
3. Open `TeamVault > Settings`.
4. Review the allowed file types and access settings.
5. Create folders and start uploading private documents.

== Frequently Asked Questions ==

= Are the files really private? =

TeamVault is designed to keep files private by storing them outside the normal Media Library workflow and restricting access through authenticated WordPress workflows. Protection still depends on the server environment and the storage rules generated by the plugin.

= Is TeamVault a replacement for the Media Library? =

No. TeamVault is designed for private operational documents that should stay separate from the public Media Library and normal website assets.

= Who can access TeamVault by default? =

New activations grant the `manage_private_documents` capability to Administrators only. You can enable whitelist mode to limit workspace access to selected users.

Sites upgraded from older releases should review existing role capabilities and whitelist settings if Editors previously had TeamVault access.

= Are file URLs public? =

TeamVault is designed to avoid normal public Media Library URLs by routing access through authenticated WordPress workflows. The exact storage protection still depends on the server environment and the generated storage rules.

Share links are the only public entry point, and they are always opt-in: an authorized user creates a link for one file with an optional expiry date, download limit, and password, and can revoke it at any time. Share links are never generated automatically.

Apache/LiteSpeed can enforce the generated `.htaccess`, IIS can enforce `web.config`, and Nginx requires an equivalent deny rule for `/wp-content/uploads/private-documents/`. For high-sensitivity deployments, use a custom storage path outside the public webroot.

= Can non-admin users access TeamVault? =

Yes, if they have the required capability and, when whitelist mode is enabled, they are explicitly allowed in the plugin settings. You can grant the `manage_private_documents` capability to another role with a role-management plugin, add individual users through whitelist mode, or use the public `MSTV_Capabilities::add_capability_to_role()` API. Only administrators can manage groups, quotas, notifications, reports, and permission rules unless a folder rule explicitly grants a user the manage action.

= Why was my upload rejected even though the extension is allowed? =

TeamVault verifies the actual file content, not just the extension: the detected content signature must match the declared extension, and files with dangerous content (such as scripts or active markup) are rejected. A ".doc" file circulated via email is often not a real Word document internally (it may be HTML, RTF, or a renamed .docx); in that case the upload is refused and the message explains the mismatch.

= Why can I not delete a folder? =

Folders must be empty before they can be deleted: remove the files and subfolders inside first. The interface shows the specific server message when a deletion is refused.

= How do groups and per-folder permissions work? =

You can create TeamVault groups (independent from WordPress roles) and grant per-folder permissions to users or groups with granular actions: view, upload, download, delete, and manage. Child folders inherit the nearest parent's rules unless they define their own. A folder with no explicit rules keeps the default capability-based behavior, and administrators always retain full access. Granting view without download gives preview-only access, and ZIP export honors the same rule.

To restrict the Home (root) folder, open its permissions from the Permissions button on Home or the Home folder context menu. Rules on Home apply to root-level items and to folders without their own rules. Rules are grant-only: add view and download grants for every user or group that should keep read access, and do not grant upload, delete, or manage to restrict those actions to administrators. Users and groups not listed lose access to Home and unruled folders, while administrators always keep full access.

= Will my existing folders change after upgrading to 2.6? =

No. The governance features are opt-in. Folders without explicit permission rules behave exactly as before, and quotas and notifications start disabled.

= Can I limit how much each user or group uploads? =

Yes. You can set per-user or per-group storage quotas. When an upload would exceed a limit it is blocked before anything is written, while existing files stay accessible. Administrators are never limited.

= Are the governance features free? =

Yes. Groups, per-folder permissions, preview-only access, quotas, access reports with CSV export, and email notifications are all included for free in the core plugin.

= Can I change the storage directory? =

The plugin supports a custom writable storage path at code/configuration level, but the standard admin workflow is built around the default private storage location.

= What happens if I migrate the database but not the private files? =

The database records can remain visible even if the original binaries are missing. TeamVault includes cleanup and reindex maintenance tools for these recovery scenarios.

= Does the plugin support PDF preview? =

Yes. Inline PDF preview can be enabled or disabled in the settings.

= What does the storage widget show? =

The sidebar widget shows the space used by TeamVault files, calculated from the files registered in the database (missing files are skipped and duplicate paths counted once). It also shows capacity and available space. On cPanel and CloudLinux the plugin reads the account quota through the UAPI `Quota::get_quota_info` call (using the full `/usr/local/cpanel/bin/uapi` path that CloudLinux requires); on other Linux panels that enforce operating-system quotas, such as Plesk, DirectAdmin, CWP, or ISPConfig, it reads the standard `quota` command. When the account quota is available, those values are labelled as account values. Otherwise, including on Windows/IIS and on hosts where PHP cannot run shell commands, the plugin falls back to the server volume values, labelled as volume-level. On a Windows server with a single data volume, the volume value is normally the real available space. Automatic detection requires PHP `exec()` or `shell_exec()` and the host quota tools.

= What happens on uninstall? =

By default, TeamVault keeps its data for safety. You can enable full data removal before uninstall if you want the plugin to delete its files, folders, logs, and settings.

== Support ==

For end-user support, use the WordPress.org support forum for Mikesoft TeamVault.

For direct contact, email teamvault@mikesoft.it.

If TeamVault saves you time, you can [buy me a coffee](https://buymeacoffee.com/mikesoft) or [sponsor its maintenance on GitHub](https://github.com/sponsors/TheStreamCode). Both are optional: the plugin stays free and every governance feature is included.

== Screenshots ==

1. File manager: folder tree, private file cards with type-aware icons and image thumbnails, and the details panel with inline preview.
2. Per-folder access control: grant view, upload, download, delete, or manage rights to specific users or groups.
3. Shared links: per-file links with an expiry date, optional password, download limit, and one-click revocation.
4. Storage quotas: set per-user or per-group upload limits; existing files stay accessible and administrators are never limited.
5. Groups: organize users into departments or teams, then grant folder access to a whole group at once.
6. Activity log: a full audit trail of uploads, downloads, previews, moves, and deletions, with user, time, and IP address.
7. Settings: interface language, allowed file types, maximum upload size, and preview options.

== Changelog ==

= 3.7.0 =
* Feature: Home (root) folder permissions can now be managed from the File Manager toolbar, Home context menu, and folder permission dialogs. Rules apply to root-level items and folders without their own rules, with grant-only access and administrator bypass.
* Improved: File Manager navigation, keyboard access, modal focus handling, upload constraints, preview context, bulk selection, folder opening, and mobile layouts across File Manager, Reports, Quotas, Trash, Import, Settings, and governance screens.
* Fixed: permission-denied responses for single-file delete and move now return HTTP 403, REST settings updates accept allowed extensions as an array or string, and non-administrators no longer see server-volume storage figures.
* Translations: added the new interface strings in Italian, French, Spanish, and German.

= 3.6.1 =
* Feature: a Buy Me a Coffee link in the TeamVault admin menu, after the Activity Log, and next to GitHub Sponsors in the Settings information panel.
* Documentation: the readme and the five READMEs list both optional support channels; the GitHub sponsor button now shows both as well.
* Translations: the new support label in Italian, French, Spanish, and German.

= 3.6.0 =
* Feature: trash with configurable retention, restore, and permanent deletion. Trashed files still count against quotas.
* Feature: bulk move, delete, and ZIP download for selected files, with per-file results.
* Feature: ZIP export restore. Exports now include a teamvault-export.json manifest, and imports validate paths, size, and compression ratio before extracting.
* Feature: Media Library import. Attachments are copied and validated; originals stay in the Media Library.
* Feature: share links for single files with expiry, optional password, download limit, rate limiting, and immediate revocation. Tokens are stored only as SHA-256 hashes.
* Feature: optional local file versioning. Previous versions are kept when a replacement is uploaded, with configurable retention and quota accounting.
* Feature: WP-CLI commands for reindex, cleanup, trash, export, import, and quota reporting.
* Feature: the storage panel reports the hosting account quota when the server exposes it and breaks usage down into vault, other usage, and free space.
* Admin UI: a refreshed interface across every screen, with one left-aligned content canvas, responsive tables, double-click preview in the File Manager, and readable Activity Log details.
* Security: shared maintenance service, versioned schema migrations for the new tables, and regression tests for the new permission, path, and output surfaces.
* Security: uninstalling with data removal now drops every plugin table and option, and trash restore, purge, and retention events appear in the activity log.
* Translations: added the new interface strings in Italian, French, Spanish, and German.

= 3.5.1 =
* Compatibility: tested with WordPress 7.2 RC1 and updated the "Tested up to" value to 7.2. No runtime changes were required for WordPress 7.2.
* Fixed: a maximum file size above the server upload limit could make the browser reject the whole Settings form, so no option was saved, including "Delete all data on uninstall". The value is now limited to the server maximum and the success notice explains the adjustment.
* Translations: added the settings adjustment notice in Italian, French, Spanish, and German.

= 3.5.0 =
* Security: duplicate folder and file records are merged safely in a one-time upgrade migration, and new duplicates are rejected.
* Security: uploads fail closed when the private storage directory cannot be made writable or its protection files cannot be created, and the storage warning is persistent for blocking states and Nginx.
* New: every plugin admin screen now shares one design system, with a full-screen File Manager and consistent settings, groups, quotas, notifications, reports, and activity log layouts.
* Improved: mobile layouts, keyboard focus, touch targets, readable status badges, labeled filter popovers, accessible icon-only actions, and empty states.
* Fixed: mobile file details keep Rename and Move available, the empty quota table no longer clips, the empty folder state fits small screens, and the File Manager toolbar no longer clips controls on common desktop widths.
* Translations: refined labels in Italian, French, Spanish, and German.

= 3.4.0 =
* Added: folder-aware email notifications. Selected users and groups receive an upload, download, delete, or access-denied event only when they can view the folder that produced it; administrators remain included when the administrator recipient option is enabled.
* Added: a Notifications setting to restore the previous global recipient behavior, and the `mstv_notification_recipients` filter for site-specific routing.
* Improved: download notifications now carry folder context, and events are grouped by recipient set so files from folders with different access rules are never combined in one email.
* Tests: added regression coverage for folder filtering, administrator bypass, direct recipients, downloads, opt-out, and cross-folder batching.

= 3.3.0 =
* Security: permission-rule management is restricted to administrators or users with an explicit manage rule on the folder; the capability-based free fallback no longer delegates it and the interface hides the rule editor accordingly.
* Fixed: ZIP exports work again on servers where the temporary archive path could not be created.
* Fixed: the audit CSV export honors the report action filter again, and failed delete/rename/move actions show the specific server message instead of a generic error.
* Added: search returns matching folders alongside files.
* Improved: content/extension upload rejections explain the mismatch; bundled translations defer to GlotPress language packs; the logs pagination is fully translatable.
* Improved: double-submit guards, stale-response guards for user searches, serialized upload batches, Escape closing context menus, and honest export feedback.

= 3.2.6 =
* Security: upload destinations now use the complete symlink-aware storage verifier before any file is written.
* Reliability: ZIP exports fail closed when an archive entry or finalization fails and stop safely when corrupt folder metadata contains a cycle.
* Fixed: REST boolean strings are normalized correctly, sanitized-empty group names are rejected, and new multisite sites are initialized only for network-wide activation.
* Fixed: the details panel switches to a drawer before the WordPress admin menu can make it cover toolbar actions on common desktop viewports.
* Improved: repository presentation, release metadata, dependency automation, and security-reporting guidance were refreshed.

= 3.2.5 =
* Security: the file details panel now escapes the stored file extension before rendering it, completing the output-encoding pass started in 3.2.4.

= 3.2.4 =
* Security: private downloads, previews, and ZIP exports now retain no-cache headers, and diagnostics no longer disclose absolute storage paths.
* Security: browser file destinations are restricted to same-origin HTTP(S), user-derived avatar text is escaped, and the interface-language setting uses an explicit allowlist.
* Performance: repeated permission checks now reuse request-scoped folder, rule, and group lookups.
* Improved: CI, packaging filters, tests, security guidance, and development/release documentation have been strengthened.

= 3.2.3 =
* Improved: upload and inline-preview validation now require the detected file type to match the extension and reject active markup formats.
* Improved: permission, group membership, file, folder, and quota updates now fail consistently when database or storage writes cannot be completed.
* Fixed: explicitly shared child folders remain visible when their parent is hidden, audit CSV exports neutralize spreadsheet formulas, and restricted folder names stay out of exports and breadcrumbs.
* Fixed: new installations again default the interface language to Automatic, and the Plugins screen now identifies the author simply as Mikesoft.

= 3.2.2 =
* Improved: file-type icons across the file manager. PDF, Word, Excel, PowerPoint, CSV, text, archive, audio, video, and image files now show clear, recognizable colored badges with the format label — in the file grid, the list view, and the details preview — replacing the previous monochrome glyphs.

= 3.2.1 =
* Fixed: the icons in the empty-folder "Browse files" and "New folder" buttons were pushed out of alignment and dimmed; they are now correctly centered with the button label at full opacity.

= 3.2.0 =
* New: folders that have their own permission rules now show a small lock badge in the folder tree and the file grid, so restricted folders are recognizable at a glance.
* Improved: the empty-folder view now shows a clear drop zone with "Browse files" and "New folder" actions to make getting started obvious.
* Improved: accessibility — higher-contrast secondary text (WCAG AA), labels on icon-only buttons, and screen-reader announcements for success and error messages.
* Removed: the white-label branding option (custom name, logo, accent color). TeamVault now always uses its standard identity; any previously saved brand settings are cleaned up automatically on update. This keeps the plugin focused and the settings simpler.

= 3.1.1 =
* New: the interface language now defaults to "Automatic", matching the WordPress site/admin language. If WordPress runs in Italian, French, Spanish, or German, TeamVault follows automatically; any other language falls back to English. You can still force a specific language under TeamVault > Settings.

= 3.1.0 =
* New: the plugin admin interface is now fully translated into Italian, French, Spanish, and German, in addition to English. Choose the interface language under TeamVault > Settings; every screen, label, warning, and error message is localized.
* Improved: reviewed and corrected the Italian translation (terminology and wording fixes) and made all warnings and notices read naturally in every language.

= 3.0.0 =
* Security: search results are now filtered by per-folder permissions, so a restricted user can no longer discover file names or metadata from folders they cannot view.
* Security: the generated storage `.htaccess` now denies direct access on Apache 2.4 (`Require all denied`) in addition to the existing Apache 2.2 and IIS rules.
* Reliability: storage quotas are enforced with a short database lock so two simultaneous uploads can no longer both pass the check and jointly exceed a limit.
* New: downloads and inline previews support HTTP Range requests (`Accept-Ranges`, `206 Partial Content`), enabling resumable downloads and faster seeking within large PDFs.
* Governance: the folder permissions dialog now warns when rules exist but the Home (root) folder has none, since unruled folders otherwise stay open to every vault user.
* Interface: the admin sidebar icon now matches native WordPress menu icons and recolors on hover and when active, across all admin color schemes.
* Fixed: the security-notice dismissal now fails silently instead of surfacing an unhandled error, and the reports view handles error responses gracefully.
* Code quality: the admin JavaScript was split into focused modules (core, governance, settings) for maintainability, with no change to behavior; white-label options are now registered through the Settings API.

= 2.6.3 =
* Fixed the file/folder details panel close (X) button on desktop: it was visible but inactive. It now clears the panel and deselects the item; in drawer mode it continues to slide the panel away as before.

= 2.6.2 =
* Code quality: extracted shared binary streaming into a reusable trait, eliminating duplicate code between download and preview handlers.
* Code quality: moved the storage notice dismiss script from inline HTML to a proper enqueued asset, improving compatibility with strict Content Security Policy headers.
* Performance: cached the orphaned-file count on the settings page so the filesystem is not stat-checked for every database record on every page load.
* Code quality: applied PHP 8.0 type hints to `MSTV_Settings` and replaced the last `stripslashes()` call with `wp_unslash()`.
* Code quality: added PHPDoc to security-critical filesystem methods and bootstrap entry points.

= 2.6.1 =
* Added a discreet Sponsor link on the Plugins screen row and a "Support the project" line in the TeamVault settings Information box. TeamVault remains free with all governance features included; sponsorships support development.
* Code quality: annotated the new governance database queries for the WordPress Plugin Check static analysis (no behavior changes).

= 2.6 =
* New: TeamVault Groups — organize users into departments or teams from a dedicated admin screen, independent from WordPress roles.
* New: per-folder permissions with granular actions (view, upload, download, delete, manage) for users and groups, with inheritance from parent folders and explicit child overrides. Folders with no rules keep the previous behavior, so existing installs are unaffected.
* New: preview-only access — grant view without download to selected users or groups; ZIP export honors the same rule so restricted files are never bundled.
* New: storage quotas — set per-user or per-group upload limits; uploads that would exceed a limit are blocked before any file is written, while existing files stay accessible.
* New: access reports — see who viewed or downloaded what, grouped by user, file, or folder, with date and action filters, plus a one-click CSV export of the full activity log for compliance.
* New: email notifications — get notified on upload, download, delete, and access-denied events; recipients can be administrators, selected users, or groups.
* New: white-label branding — replace the TeamVault name, logo, and accent color inside the plugin screens.
* Improved: clearer upload errors that state exactly what is wrong (disallowed extension with the list of allowed types, or the actual size versus the maximum).
* Improved: refreshed, fully responsive admin UI that follows the plugin design system and the WordPress dashboard, with better keyboard accessibility and contrast.
* Security: downloads, previews, and exports are now authorized per folder; administrators always retain full access.
* All of the above is free: the previously planned paid governance features are now included in the core plugin.

= 2.5 =
* Added folder move from the context menu and details panel, with protection against moving a folder into its own subtree and cascading path updates for nested folders and files.
* Improved file browser performance on large folders by rendering stored metadata and checking each file's presence on disk only once.
* Replaced native browser delete confirmations with an in-app confirmation modal.
* Added a cancellable upload progress indicator.
* Uninstall data removal now also clears plugin transients (storage-usage cache and auto-reindex markers).
* The storage self-heal scan now runs only when the index is empty (for example after a database reset), not on a timer during normal browsing.

= 2.4 =
* General quality-of-life maintenance release for public support and contact metadata.
* Added the dedicated TeamVault contact mailbox across repository and WordPress.org-facing documentation.

= 2.3 =
* Improved the TeamVault file manager responsive layout on narrow desktop and tablet screens.
* Moved the details panel into drawer mode earlier so toolbar actions remain reachable.
* Kept the folder drawer logo visible below the WordPress admin bar on mobile.

= 2.2 =
* Improved the private storage security notice so it appears only on the TeamVault settings screen.
* Kept WordPress 7.0 compatibility metadata current.

= 2.1 =
* Compatibility update for WordPress 7.0.
* Verified the TeamVault admin interface and release metadata for the WordPress 7.0 release cycle.

= 2.0.9 =
* Fixed file moves so local private-storage files remain available on disk after being moved between TeamVault folders.
* Added regression coverage for filesystem adapters that report a move without leaving the file in the destination.

= 2.0.8 =
* Security hardening for uninstall data removal so storage cleanup stays inside the TeamVault storage root and does not follow symlinks.
* Security hardening for upload validation so SVG remains blocked even if custom extension filters try to re-enable it.
* Documentation update confirming that WordPress.org listing translations are handled through translate.wordpress.org.

= 2.0.7 =
* Improved file browser refresh reliability in local and proxy-backed environments.
* Improved oversized upload feedback before the browser sends files that exceed effective PHP limits.
* Split REST permission callbacks into clearer read, write, and delete guards.
* Hardened ZIP export temporary file handling.
* Updated the in-plugin admin logo color to TeamVault blue.

= 2.0.5 =
* Fixed immediate visibility for newly uploaded files and newly created folders.
* Fixed persistent storage notice dismissal and JavaScript listener accumulation.
* Hardened download and preview streams before response headers are sent.
* Fixed user search autocomplete escaping and REST parameter sanitization.

= 2.0.3 =
* Hardened private storage boundary checks and symlink traversal protection.
* Added safer storage reindex validation and clearer administrator storage notices.
* Changed new activations so only Administrators receive TeamVault document access by default.
* Improved activity log IP handling by relying on the direct server address.

= 2.0.0 =
* Major security and reliability release with stricter administrator-only controls for settings, logs, maintenance, whitelist management, and uninstall data controls.
* Reduced user data exposure in user search responses.
* Improved large-file handling for uploads, downloads, previews, and ZIP exports.
* Added regression coverage for administrator-only controls and user search privacy.

For the full release history, see `changelog.txt` in the plugin package.

== Upgrade Notice ==

= 3.7.0 =

Adds Home (root) folder permissions in the File Manager, improves keyboard and mobile navigation across the admin screens, and fixes permission error responses and settings updates. Existing rules and data are preserved; no configuration changes are required.

= 3.6.1 =

Adds an optional Buy Me a Coffee link to the TeamVault menu and the Settings panel, next to GitHub Sponsors. No functional or configuration changes.

= 3.6.0 =

Adds a trash with retention, bulk actions, ZIP export restore, Media Library import, per-file share links, file versioning, WP-CLI commands and a refreshed admin interface. Existing files stay in place; new tables are created on update. No configuration changes are required.

= 3.5.1 =

WordPress 7.2 compatibility plus a settings fix: the maximum file size is now limited to the server maximum instead of silently blocking the Settings form, so options such as deleting data on uninstall save correctly. No configuration changes are required.

= 3.5.0 =

Refreshes the admin UI for consistency, mobile use, and accessibility. The first update merges duplicate folder/file records and rejects new ones; uploads fail closed when storage protection cannot be enforced. Nginx sites must confirm a deny rule or use an out-of-webroot storage path.

= 3.4.0 =

Email notifications now default to folder-aware delivery: selected users and groups receive an event only if they can view the folder, while administrators remain included when enabled. A Notifications setting restores the previous global behavior. No other configuration changes are required.

= 3.3.0 =

Folder permission rules can now be managed only by administrators or users with an explicit manage rule on the folder. ZIP exports work again on servers where the temporary archive path could not be created. No configuration changes are required.

= 3.2.6 =

Hardens upload containment and ZIP reliability, corrects governance and multisite edge cases, and keeps toolbar actions accessible on common desktop viewports. No configuration changes are required.

= 3.2.5 =

Defense-in-depth output encoding for the file details panel. No configuration changes are required.

= 3.2.4 =

Hardens private file delivery, browser URL handling, settings validation, and permission-query performance. No configuration changes are required.

= 3.2.3 =

Strengthens file validation and makes permissions, quotas, storage operations, exports, and shared-folder discovery more reliable. No configuration changes are required.

= 3.2.2 =

Refreshed file-type icons: PDF, Office, archive, media, and other files now show clear, recognizable colored badges with the format label. No configuration changes.

= 3.2.0 =

Adds folder permission badges, a friendlier empty-folder view, and accessibility improvements. The white-label branding option was removed — the plugin now uses its default TeamVault branding, and any saved brand settings are cleaned up on update.

= 3.1.1 =

The interface language now defaults to Automatic and follows the WordPress language (Italian, French, Spanish, German, or English). Set a fixed language under TeamVault > Settings if you prefer. No functional changes to storage or access control.

= 3.1.0 =

Adds a fully translated admin interface in Italian, French, Spanish, and German, selectable under TeamVault > Settings. No functional changes to storage or access control.

= 3.0.0 =

Recommended security and reliability update. Search now respects per-folder permissions, storage protection covers Apache 2.4, quota enforcement is race-safe, and downloads/previews gain HTTP Range support. Includes a native-style menu icon and internal JavaScript refactor with no behavior change.

= 2.6.3 =

Bug fix release. Repairs the details panel close button on desktop. Recommended for all installations.

= 2.6.2 =

Code quality maintenance release. No behavior changes; recommended for all installations.

= 2.5 =

Recommended feature update. Adds folder move, faster large-folder browsing, an in-app delete confirmation, and cancellable uploads.

= 2.4 =

Quality-of-life documentation update. Refreshes the public TeamVault support and contact path.

= 2.3 =

Recommended admin UI update. Improves responsive drawer behavior so the details panel and folder sidebar remain usable across desktop, tablet, and mobile widths.

= 2.2 =

Recommended admin experience update. Limits the private storage security notice to the TeamVault settings screen while keeping WordPress 7.0 compatibility metadata current.

= 2.1 =

Compatibility update for WordPress 7.0. Recommended for sites upgrading to the latest WordPress release.

= 2.0.9 =

Recommended reliability update. Fixes moved files becoming unavailable on some local and filesystem-adapter-backed environments.

= 2.0.8 =

Recommended security hardening update. Strengthens uninstall cleanup boundaries and keeps SVG uploads blocked even when extension filters are customized.

= 2.0.7 =

Recommended maintenance update for local and proxy-backed environments. Improves immediate file list refresh after file/folder changes, oversized upload feedback, and ZIP export handling.

= 2.0.5 =

Recommended security and reliability update. Fixes UI refresh after upload/folder creation, persistent notice dismissal, JS listener leaks, and several PHP correctness issues.

= 2.0.3 =

Security hardening update. Review role capabilities and whitelist settings if Editors previously had TeamVault access.

= 2.0.0 =

Major security and reliability update. Recommended for all installations that use delegated document access or large private file transfers.
