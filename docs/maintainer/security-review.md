# Security Review — 2026-12-27

## Scope

This review covers the 3.7.0 working tree: Home (root) folder permission editing and its REST payload flags, single-file delete and move permission-denial responses, settings update normalization for allowed extensions, the File Manager keyboard and modal accessibility changes, and the responsive admin UI refinements across File Manager, Reports, Quotas, Notifications, Trash, Import, Settings, and Activity Log, together with the previously reviewed permission, trash, bulk action, ZIP export/import, share link, versioning, quota, notification, storage, and settings surfaces.

The assessment combined manual source review, the PHPUnit suite, Composer validation and audit, PHP lint, JavaScript syntax checks, behavioral Node tests, WordPress Plugin Check on the Studio staging runtime, WP-CLI checks, and scripted browser QA on the Studio staging site with WordPress 7.2. No critical issue remains open. Findings were addressed before the 3.7.0 release, and detailed finding records and QA matrices are kept in private maintainer notes. This document is a point-in-time engineering summary, not a guarantee against every vulnerability or a substitute for production configuration testing.

## Security posture

Public vulnerability reporting and supported versions are described in [SECURITY.md](../../SECURITY.md). Controls introduced or refined in 3.7.0 include explicit administrator/rule-based authorization for Home folder rule management, REST propagation of permission-denial status codes for single-file delete and move, array-safe normalization of the allowed-extensions setting, and source/HTML escaping coverage for the new admin UI surfaces. User-facing details are in [changelog.txt](../../changelog.txt).

## Residual risks

- Storage protection depends on server configuration: the generated `.htaccess` and `web.config` cover Apache and IIS, while Nginx requires an equivalent deny rule. Storage outside the webroot is the documented recommendation.
- Real mail transport, Nginx-specific storage configuration, multisite, a real cPanel account, and end-to-end uninstall data removal are not exercised by the automated suite.
- Very large libraries and recipient sets were not benchmarked at extreme scale for the uniqueness migration and notification fan-out.
