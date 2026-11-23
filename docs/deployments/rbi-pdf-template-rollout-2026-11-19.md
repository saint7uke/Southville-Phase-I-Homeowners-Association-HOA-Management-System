# RBI PDF template deployment — 2026-11-19

## Scope

Deployed the supplied RBI Form A, B, and C PDFs unchanged as private application resources, plus the FPDI/TCPDF overlay renderer and controller integration. The report service now stores the male/female/unknown breakdowns needed by Form C in future snapshots; existing snapshots are not recalculated or edited. Forms retain the source pages and append continuation/annex pages where needed.

No migration, asset build, production data edit, report snapshot, notification, or queue action was performed.

## Verification

- `php artisan test --filter=RbiPopulationReportTest` — passed, 13 tests / 86 assertions.
- Pint check on the affected PHP files — passed.
- Generated PDFs were parsed and visually inspected locally; source template pages and dimensions are preserved. A 13-member Form A fixture generated continuation pages.
- Production PHP syntax checks passed; compiled views cleared.
- Deployed hashes matched the staged files. Template asset SHA-256 values match the supplied originals:
  - Form A: `f7f7ceb03d67eecf6b9ca4f5fa9f396e7625a492b21d4f777d0b7539436ad717`
  - Form B: `cdaa60e0572cd3f407e485d726c06ea0add8101f90565e8112079f1b319cfc95`
  - Form C: `7fdc253f4332645f540fcdcf7a89eb8e2a04d97688da4d26db6eece027597d07`
- Read-only HTTP checks: `/admin/households` returned the expected login redirect; unauthenticated Form A/B routes also redirected to login. No authenticated production PDF was opened, to avoid accessing resident information.

## Private backup and rollback

Backup/staging directory: `/home/u130796816/backups/rbi-template-20261119` (mode `700`). The pre-deploy controller and report service are retained under `app/` in that directory with file mode `600`. The `stage/` subdirectory contains the deployed source and three template assets and is private under the parent directory.

To roll back, restore the backed-up `app/Http/Controllers/RbiPdfController.php` and `app/Services/RbiPopulationReport.php`; remove the newly added `app/Services/RbiTemplatePdfRenderer.php` and `resources/rbi-templates/` files; then run `php artisan view:clear`. No schema rollback is needed.
