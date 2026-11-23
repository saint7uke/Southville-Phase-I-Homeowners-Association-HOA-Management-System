# Emergency temporary-upload access containment

Applied after explicit user approval on 20 November 2026 (Asia/Manila). This is a narrow privacy containment, **not an application release or SEC-01 closure**.

## Evidence and change

A HEAD-only probe returned HTTP 200 for one existing public Livewire temporary upload. Its filename and contents were not downloaded or included in audit output. Production inherits the public default filesystem for temporary uploads.

Added a direct-path deny rewrite immediately after `RewriteEngine On` in the production root and `public/.htaccess`. The rules block only `storage/livewire-tmp` paths (including the directly accessible `/public/storage/` variant), case-insensitively. Existing rules, file permissions, temporary files, records, application source, configuration and workers were preserved. Signed application preview routes are not matched.

Private backup directory:

`/home/u130796816/.hoa-private/backups/temp-upload-containment-20261119-170334-a7601d49`

The backup contains `.htaccess`, `public__.htaccess`, and `checksums.json`. The directory and backup files are private. The server-generated directory timestamp is not asserted to be an accurate wall-clock timestamp.

| Production file | Original SHA-256 | Containment SHA-256 |
| --- | --- | --- |
| `.htaccess` | `d3d13b57426b29a57839b38225e9ef2ccd5fd7662c540a609f8d2c029aaf0d85` | `48debc7b48a1510aeda96e7479d8c1938c7a67b809bf2f6d85f7d589ff547b76` |
| `public/.htaccess` | `7b3073c7e928becb8aa16ebfaf7155d21475a5c3e50257267b7a2ff805bdf04f` | `96c19a7f2a109fdb0983dd50ec2e594a6ae863d6930426cb409dacc4ffb59605` |

## Verification

- Existing temporary file retained: count remains 1.
- HEAD on the existing file through `/storage/` and `/public/storage/`: **403** on both, previously **200** on the former.
- Homepage and `/up`: **200**.
- Guest requests to `/admin/households` and `/admin/annual-dues`: **302**, authentication preserved.
- Default queue: **115**, unchanged from audit baseline. No queue consumed and no notification sent.

## Rollback

Do not reopen temporary upload access merely to roll back an application release. Prefer retaining containment until temporary files are safely private and an independent security review approves removal.

If an authorized operator must restore these rewrite files, first compare their current hashes with the containment hashes above; stop if someone has subsequently changed either file. Stage the corresponding private backup in the target directory, preserve its current mode, and atomically replace the exact target. Restore root `.htaccess` from backup `.htaccess`, and `public/.htaccess` from `public__.htaccess`. Recheck site health and access behavior. Do not restore the database, purge queues, delete uploads, or overwrite other configuration.

## Remaining security work

SEC-01 remains open: the user reported independent recovery/credential rotation/sign-off is not completed or uncertain. Broader application deployment stays blocked. A local application fix pins new temporary uploads to the private local disk and has a regression test; that application change has **not** been deployed under this emergency authorization. Existing public temporary uploads remain on disk behind the access block.
