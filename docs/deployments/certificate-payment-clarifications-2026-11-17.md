# Certificate and payment screen clarifications — 2026-11-17

## Release

Deployed over SSH to Hostinger on 2026-11-17 after reviewing the local change against the production source. The release updates resident certificate purpose/date labels and the 255-character limit with the existing renderer fit check; staff certificate labels and Residency-purpose validation; and resident payment columns/actions. Existing office pickup tracking, attachment limits, and Admin/Staff receipt actions are unchanged.

- Production root: `/home/u130796816/domains/southvillehoams.com/public_html`
- Private release directory (mode 0700): `/home/u130796816/.hoa-deploy/certificate-payment-clarifications-20261117`
- Pre-deployment source and complete `public/build` backup: `before.tar.gz` (mode 0600; SHA-256 `dcce44c52a16afeded576e65a118a7c3338f959a67ee3e186c3b84b7021e436d`)
- Additional pre-deployment resident request-detail view backup: `before-extra.tar.gz` (mode 0600; SHA-256 `d3b780b9cb745db18fc3fdc1400ee8810c2e9c8ef191564b4703ff5a5a1875e9`)
- Reviewed release archive: `release.tar.gz` (mode 0600; SHA-256 `be4ea500d9bb424994459ecde249d635fe2324945733e54a034cfc997e69c0bb`)
- Four new hashed JavaScript assets were installed before the manifest. Existing production manifest entries were retained; only the app entry and its three imported chunks were updated. Existing CSS dependencies matched their deployed checksums.
- English and Filipino JSON were merged with the pre-deployment production files so existing production-only translation entries were retained.
- Deployed PHP passed `php -l`. Deployed source and asset comparisons matched the reviewed release. Manifest dependencies resolved, and Blade views were cleared and rebuilt.
- Read-only HTTP checks returned 200 for `/`, `/login`, `/homeowner/register`, `/up`, and the new app/translation bundles. The registration page references the new app bundle. `/homeowner/login` returned 302 to its expected redirect.
- Production `.env` SHA-256 remained `821906184cb8b3d89c67044629f1617360534547950e2bf5bcda19e011d0c71a`.
- No migration, production record/payment/certificate change, notification send, queue processing, cron/configuration change, or database backup was required.

## Local verification

- Focused service-request and payment regressions: **62 passed, 1 skipped, 670 assertions**. The skip is the existing Cohabitation rendering prerequisite case.
- Certificate list interface: **5 passed, 3 skipped, 56 assertions**. The skips are existing Cohabitation rendering prerequisite cases.
- Production Vite build completed successfully. Vite retained the existing runtime image URL warnings for `/images/southville-community-hero.webp` and `/images/hoa-hero.webp`.
- PHP syntax checks and `git diff --check` passed. Translation JSON parsed successfully with PHP.
- Scoped Pint `--test` flagged import ordering/FQCN/spacing in three changed Filament files. No automatic rewrite was applied, to avoid expanding the deployed source changes; this formatting-only cleanup remains.

## Rollback

First compare current files with this release so later changes are not overwritten. Restore the affected sources and complete previous `public/build` directory from `before.tar.gz`, then restore `resources/views/portal/requests/show.blade.php` from `before-extra.tar.gz`. Run `php artisan view:clear` and `php artisan view:cache`. No database rollback is required.
