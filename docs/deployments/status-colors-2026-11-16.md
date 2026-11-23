# Consistent status colors — 2026-11-16

## Change

- Added a shared status-to-color map for Filament badges and custom status pills, including Filipino labels and a neutral fallback.
- Applied semantic colors to project completion/publication, homeowner/account, dues/payment, complaint, service request, certificate, inquiry/contact-message, announcement, SMS, household, dashboard, and resident/legacy status indicators.
- Added app-owned status-chip styles with light/dark theme support. Categories, priorities, editable status controls, wording, permissions, workflows, and business data were not changed.
- Projects use Planned = amber, In Progress = blue, Completed = green; Published = green and Unpublished = gray.

## Local verification

- `php vendor/bin/phpunit tests/Unit/StatusColorTest.php`: passed (16 tests, 18 assertions).
- Focused workflows: project, dues, and complaint tests passed. `CertificateWorkflowTest` had two resident PDF-download assertions return 403 where the test expected 200/404; resident certificate PDF access is intentionally denied by the existing policy and this is unrelated to status styling. Remaining focused tests passed.
- `npm.cmd run build`: passed. Vite reported the existing unresolved runtime image references `/images/southville-community-hero.webp` and `/images/hoa-hero.webp`.
- `npm.cmd run test:tooling`: passed (21 tests).
- `npm.cmd run test:browser:static`: failed on existing Admin/Staff sidebar count expectations (expected 16/11, observed 17/12); no navigation changes were made for this release.
- Pint checks for the new helper and unit test passed. `git diff --check` passed. Broader Pint check reports pre-existing formatting differences in older files.

## SSH rollout

- Deployed reviewed status-color source and matching CSS bundles to `/home/u130796816/domains/southvillehoams.com/public_html` on 2026-11-16. Production-specific action-button styling was preserved by narrowly patching status fields rather than replacing whole table files.
- Private pre-deployment backup: `/home/u130796816/.hoa-deploy/status-colors-20261116/before.tar.gz` (mode 0600), SHA-256 `8f9d30d8c5c4f7bb75f3fc0f7541e81edd1dcff4d127400db51bf58764e5c2ba`. Parent release directory is mode 0700.
- Reviewed staging archive: `/home/u130796816/.hoa-deploy/status-colors-20261116/release.tar.gz`, SHA-256 `e4929cb023b77c93df2a8b55b32db1a951f7d06f5c18e821b5918bbead996730`.
- The production manifest was merged atomically for only `resources/css/app.css`, `resources/css/filament.css`, and `resources/css/landing.css`, retaining unrelated production manifest entries.
- Deployed helper, CSS source, and compiled asset SHA-256 values:
  - `app/Support/StatusColor.php`: `f1f3f6b9ea6dc81a9c9f20a29af0cb783d636a6e5da54a62b0bc6574920bbc25`
  - `resources/css/status-colors.css`: `3578c54c0dc775f0afd09329400dff6c40b8f3e188668c38e8ff6319ea871d49`
  - `public/build/assets/app-Bj270Zq1.css`: `5883c979948619ca2f6f4277ecaea923ccb10bf67b11ad988970951d5c2d34c4`
  - `public/build/assets/filament-CtutY7EU.css`: `0cadeab6fe4221b04f7646a6e2b90d2d93b586795795b0d35ac41ebce5c3ca31`
  - `public/build/assets/landing-BkvhF-06.css`: `125a801a74e7319e81a4dcf26fd868d8e4f283531d6b1ba716406f0943f0e8e8`
- PHP syntax checks across `app/Filament` and `app/Support` passed. Production Blade views were cleared and re-cached successfully.
- Read-only HTTP checks returned 200 for `/up`, `/`, `/login`, `/homeowner/login`, and all three deployed CSS assets.
- No database, production records, settings, queues, cron jobs, or notifications were modified. No database backup was needed because this release has no migration or data operation.

## Rollback

Compare current files against the release before restoring, to avoid overwriting later changes. Restore the application files, CSS sources, and complete `public/build` directory from the private `before.tar.gz`; then run `php artisan view:clear` and `php artisan view:cache`. No database rollback is required.
