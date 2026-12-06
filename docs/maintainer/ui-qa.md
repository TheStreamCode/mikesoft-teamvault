# Admin UI QA matrix

Manual checks for the TeamVault admin screens after a design or markup change. Run them on a
clean WordPress install with the plugin activated as an administrator, then repeat as an editor
without the TeamVault capability to confirm the screens stay hidden.

## Viewports

| Name | Width | What it exercises |
| --- | --- | --- |
| Desktop | 1280px | Full File Manager with the folder sidebar and details panel |
| Tablet | 768px | Off-canvas sidebar, stacked toolbars, table scroll containers |
| Phone | 390px | Single-column cards, horizontal section nav, stacked log table |

## Page coverage

| Page | States to check | Notes |
| --- | --- | --- |
| File Manager | Empty folder, populated folder, grid and list view, bulk selection, details drawer, share modal, version history modal | Details open as a drawer at 1360px and below, with a scrim that closes on click. Double-click opens a folder, or the preview for a file; a file without a preview shows a warning toast |
| Shared links | Empty state, active link, expired link, exhausted downloads, revoke | Uses `.pdm-status` pills and the shared page header |
| Trash | Empty state, single file, empty-trash action | Empty-trash is a `danger` header action wired to a hidden form |
| Import | No attachments, attachments present, upload error | File field and folder select are styled controls |
| Settings | Every section, save bar, notices | Side nav and section titles share one `data-accent` per section |
| Groups, Quotas, Notifications, Reports | Empty and populated | Governance canvas |
| Activity Log | Empty, populated, pagination | Context renders as `Key: value · Key: value`, never raw JSON |

## Responsive rules

- Every non File Manager screen shares one canvas: `--pdm-page-max` (1200px), left aligned
  with `--pdm-page-pad-x` padding. Do not center a page block or add a per-screen max width.
- Settings controls cap at 720px so a wide canvas does not stretch single-line inputs.
- Below 782px the Activity Log hides the `Tipo` and `IP` columns so the table fits without a
  sideways scroll whose scrollbar would sit below the fold; below 600px it also hides `Dettagli`.
  Keep those column positions stable or update the `nth-child` rules in `assets/css/admin.css`.
- Tables that stay wide scroll inside `.pdm-table-responsive`; they must never widen the page.
- The settings side nav becomes a horizontally scrollable row with a fade mask.
- The sticky save bar must not cover the last field of the final section.

## Functional checks behind the screens

- A generated share link returns the file over HTTP without a WordPress login, with
  `Cache-Control: no-store, max-age=0, private` and an attachment disposition.
- Restoring a version reloads the details panel and logs `version_restored`.
- Emptying the trash updates the storage card and the quota figures.
- Every mutating action logs an entry that the Activity Log renders with a readable label.

## Not covered by this matrix

- RTL locales, high-contrast operating system themes, and browsers other than current Chrome,
  Edge and Firefox.
- Screen reader output beyond the landmark and label checks already encoded in the views.
