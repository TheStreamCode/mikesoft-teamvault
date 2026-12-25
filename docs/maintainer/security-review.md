# Security Review — 2026-12-06

## Scope

This review covers the 3.6.0 working tree: trash with retention, bulk file actions, ZIP export and restore with an embedded manifest, Media Library import, public share links, optional local file versioning, WP-CLI commands, hosting quota detection, and the Paper admin UI, together with the previously reviewed permission, notification, export, storage, and settings surfaces.

The assessment combined manual source review, the PHPUnit suite, Composer validation and audit, PHP lint, JavaScript syntax checks, behavioral Node tests, WordPress Plugin Check on a clean runtime payload, WP-CLI smoke tests, and scripted browser QA on the Studio staging site. No critical issue remains open. Findings were addressed before the 3.6.1 release, and detailed finding records and QA matrices are kept in private maintainer notes. This document is a point-in-time engineering summary, not a guarantee against every vulnerability or a substitute for production configuration testing.

## Security posture

Public vulnerability reporting and supported versions are described in [SECURITY.md](../../SECURITY.md). Controls introduced in 3.6.0 include hashed share-link tokens with rate limiting and private cache headers, validated ZIP restore inputs, quota accounting for trashed bytes, versioning counted against quotas, and option-guarded schema migrations. User-facing details are in [changelog.txt](../../changelog.txt).

## Residual risks

- Storage protection depends on server configuration: the generated `.htaccess` and `web.config` cover Apache and IIS, while Nginx requires an equivalent deny rule. Storage outside the webroot is the documented recommendation.
- Real mail transport, Nginx-specific storage configuration, multisite, a real cPanel account, and end-to-end uninstall data removal are not exercised by the automated suite.
- Very large libraries and recipient sets were not benchmarked at extreme scale for the uniqueness migration and notification fan-out.
