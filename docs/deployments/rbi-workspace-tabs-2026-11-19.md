# RBI Workspace Tabs Deployment — 2026-11-19

## Result

Deployed the reviewed Form A/B/C workspace refresh to `southvillehoams.com` over SSH. Form A remains the default household roster; Form B has a searchable/sortable/paginated cross-household roster linking to the existing individual review workflow; Form C is organized around its reporting period, preview, summary, age/sex table, and collapsible detail sections.

The deploy preserved production-only translation keys by merging the new English/Filipino entries into the live JSON dictionaries. The local build manifest differed from production in unrelated entries, so only the existing `resources/css/filament.css` manifest mapping was changed. The new stylesheet was uploaded before the manifest was atomically updated.

No database migration, resident data change, snapshot generation, notification, queue action, or configuration change was performed.

## Verification

- Local focused tests: `RbiPopulationReportTest`, `HouseholdHeadAssignmentTest`, and `MyHouseholdPageTest` passed (70 tests, 517 assertions).
- Local Pint check and Blade view cache/clear passed.
- Local production asset build passed; Vite emitted the existing unresolved `/images/southville-community-hero.webp` and `/images/hoa-hero.webp` build-time reference warnings (runtime-resolved paths).
- Production PHP lint passed for both deployed page classes; production Blade views compiled successfully.
- English and Filipino JSON parsed successfully and the new reporting-period translations were present.
- Production SHA-256 checks:
  - `Households.php`: `5d17bd52b14265a5d6c02a5ebbaadff073724a556104aa1a135d981a7cdef615`
  - `HouseholdMembers.php`: `978867e651fd9cd107f93064c6fe13214a783cc905d1b376d41d6a201f98e36c`
  - `households.blade.php`: `c47cbc48a9bc07cb9837b156dcc23628c09813e9be166e180afd5d96853171ac`
  - `household-members.blade.php`: `1ddd972029027efb2df9d2f02caabeef64023726d408b4709b002c18af5472f2`
  - `rbi-workspace.css`: `a65ba96dc43bc17ff96b6ccd3d854b2cbf9c8d5a4ef9b42557d7f652cf913d63`
  - `filament-m22CBS8B.css`: `2012452f248eee5715789cb964295e40cc2602f7cf585cd51bc6259c1380a711`
  - `manifest.json`: `71bd4504375adbfda64a40762c6f71d552e4c0d5f5ccc920182f6d8113c6a074`
- Read-only HTTP checks: homepage `200`, unauthenticated `/admin/households` redirected to `/admin/login` (`302`), and the new CSS asset returned `200` with `Content-Type: text/css`.
- No authenticated production browser walkthrough was performed.

## Private backup and rollback

Backup and private staging directory: `/home/u130796816/.hoa-private/backups/rbi-workspace-20261119` (directory mode `700`; staged files remain outside the web root).

Pre-deploy source/assets archive: `predeploy-source-assets.tar.gz` (mode `600`), SHA-256 `899f8a2d89f5c9850ee93a0018f24501cd41e91b5709ed30d9c0085980686c39`.

To roll back, extract that archive into `/home/u130796816/domains/southvillehoams.com/public_html`, then run `php artisan view:clear` and `php artisan view:cache`. The new hashed CSS file may remain in `public/build/assets`; it is harmless and will be unused after the prior manifest is restored. No database rollback is required.
