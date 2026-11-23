# UI action updates — SSH deployment

Deployed on **18 November 2026 (Manila time)** after local regression checks and a production source comparison.

## Release

- Production root: `/home/u130796816/domains/southvillehoams.com/public_html`.
- Release archive SHA-256: `10723cb3ac1ceadedad7fd9fb70758dbe330f44ec8b13302fcaf79d46a9ac8ae`.
- Private release/backup directory: `/home/u130796816/.hoa-deploy/ui-actions-20261118-v1` (mode 0700).
- Pre-deployment archive: `before-targets.tar.gz` (mode 0600; SHA-256 `ff4067cd0d5ac7e2ad4fab2a4941287188743d06c6e90615d45b669fd9ebd7c4`). It contains the 90 existing target files/assets. `new-targets.txt` lists 12 newly added files for rollback.
- The release contained no migration, `.env`, `.htaccess`, database, or queue changes. `.env` and `.htaccess` checksums were unchanged. The Vite manifest was installed after the matching built assets.

## Changes and verification

- Deployed live 255-character counters, icon-only record actions with accessible labels/tooltips, removed record View and Restore controls, homeowner Activate action, create-page-only Back link, and Admin-only Payment method/Reference column hiding.
- Refreshed compiled Blade views. Full release-file checksum verification passed; all 25 manifest-referenced build assets exist.
- Read-only HTTP checks: `/up` 200, `/` 200, `/homeowner/register` 200, `/admin/homeowners` 302 to authentication, Admin Payments asset bundle 200. No production records or notification workflows were exercised.
- Local checks passed: RecordActionIcons (8 tests), HomeownerAddressForms (20), SharedPaymentReceipts (17), ContactMessageInbox (12), ActionFeedback (11), browser character-counter check (1), Pint, `git diff --check`, and `npm.cmd run build`.

## Rollback

Restore the pre-deployment target files from `before-targets.tar.gz` from the application root. Remove only the paths listed in `new-targets.txt`, then refresh compiled views with `php artisan view:clear` and `php artisan view:cache`. Restore `public/build/manifest.json` from the backup after restoring its referenced assets. No database rollback is required.
