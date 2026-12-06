# WP-CLI

TeamVault registers its commands only when WP-CLI is running. The plugin does not load CLI code on web requests beyond defining the class.

Run `wp help mstv` to list the available commands.

## Commands

### `wp mstv reindex`

Rebuilds folder and file records from the private storage directory. Equivalent to **TeamVault → Settings → Reindex storage**.

```bash
wp mstv reindex
```

### `wp mstv cleanup`

Deletes file records whose binary is missing from private storage. Equivalent to **TeamVault → Settings → Clean orphaned records**.

```bash
wp mstv cleanup
```

### `wp mstv trash list`

Lists trashed files with size and expiry.

```bash
wp mstv trash list --limit=100
```

### `wp mstv trash purge`

Permanently deletes expired trash entries, or the whole trash with `--all`.

```bash
wp mstv trash purge
wp mstv trash purge --all
```

### `wp mstv trash restore <id>`

Restores one trashed file. Without `--folder` it returns to the original folder when that folder still exists, otherwise to the storage root.

```bash
wp mstv trash restore 42
wp mstv trash restore 42 --folder=7
```

### `wp mstv export --output=<path>`

Builds a ZIP export with the same structure and `teamvault-export.json` manifest as the admin export.

```bash
wp mstv export --output=/backups/teamvault.zip
wp mstv export --folder=7 --output=/backups/folder-7.zip
```

The destination directory must exist and be writable by the CLI user.

### `wp mstv import <file>`

Imports a TeamVault ZIP export. The archive passes the same validation as the admin import. Without `--folder` files are restored to the storage root.

```bash
wp mstv import /backups/teamvault.zip
wp mstv import /backups/teamvault.zip --folder=7
```

### `wp mstv quota report`

Prints usage against every configured user and group quota.

```bash
wp mstv quota report
```

## Operational notes

- CLI commands run without a WordPress user. File ownership for restored records is stored as `0` unless the import path assigns it.
- Commands print data only and never expose absolute private storage paths beyond the paths the operator passed on the command line.
- Run `wp mstv cleanup --dry-run` is not implemented: cleanup deletes records immediately. Back up the database first on production sites.
