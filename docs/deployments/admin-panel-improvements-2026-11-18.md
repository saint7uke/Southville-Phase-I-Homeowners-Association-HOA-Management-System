# Admin panel improvements — SSH deployment

Deployed on **18 November 2026 (Manila time)** after local implementation and focused regression checks.

## Release and backups

- Production site: `southvillehoams.com`, application root `/home/u130796816/domains/southvillehoams.com/public_html`.
- Private release directory: `/home/u130796816/.hoa-deploy/admin-panel-20261118-v1` (outside the web root; directory mode 0700).
- Release archive: `incoming/hoa-admin-panel-20261118.tar.gz`, SHA-256 `7da4ab31df79d023abacb46e7ceea8050731bc4b40c6c764c3044faf8c53d9b4`.
- Release manifest: `incoming/hoa-admin-panel-20261118-manifest.json`, SHA-256 `c82eb8616da628f5cf88efcd9615b49c5e3445bcaa88fde2a6c3a795d52394da`.
- Database backup: `database-before.sql.gz`, SHA-256 `ffbc98910dc64d86ef793ea7dfa6c85f1d4a585f058dd219c95a5427475cbe3f` (mode 0600).
- Existing production source/assets backup: `before-source.tar.gz`, SHA-256 `289cabd57d243aebcd93786c0849fde2222d50ffd0793c178fbd5e2a5554e6a4` (mode 0600; 52 existing target files).
- `protected-before.sha256` records the pre-release `.env`, `.htaccess`, and manifest hashes. `.env` and `.htaccess` hashes remained unchanged.

The candidate contained 115 manifest-listed files. Comparison deployed 68 differing files (52 replacements and 16 new files); all 115 deployed/candidate checksums matched after installation. The asset manifest was installed last. Production PHP syntax checks reported zero errors across changed PHP files.

## Database, caches, and verification

- Applied only `2026_11_18_000001_standardize_content_text_limits` (migration batch 16). It widens applicable string columns to 255 characters and does not rewrite or truncate row values.
- Cleared and rebuilt route and compiled-view caches. The queued-report download route is no longer registered. No queue workers or schedulers were started, and cron was not changed.
- The site returned to live mode. Read-only HTTP checks: `/up` 200, `/` 200, `/homeowner/register` 200, `/admin/reports` 302 to authentication. All 25 referenced built assets returned 200.
- Baseline/final row counts matched for users (12), homeowners (7), projects (7), project images (7), households (6), household members (9), service requests (9), complaints (7), certificates (11), payments (9), dues obligations (11), payment documents (3), contact messages (3), contact-message activities (6), audit logs (1,719), report exports (6), queued jobs (108), failed jobs (6), SMS deliveries (23), and email deliveries (40).
- No production payment, certificate, complaint, account, or notification workflow was submitted. No queue was replayed and no production business record was intentionally modified. The verification GET requests were unauthenticated/read-only application checks.

Local verification before deployment: focused feature groups passed (120 tests/960 assertions, 26/220, and 16/121; four environment-dependent skips in the first group), targeted Pint checks passed, `git diff --check` was clean, and `npm.cmd run build` succeeded. The build retained two existing runtime hero-image URL warnings.

## Rollback

Keep production live unless a release defect is confirmed. To roll back, restore the 52 pre-existing source/assets from `before-source.tar.gz`, restore the previous `public/build/manifest.json` from that archive last, and remove only the 16 newly added files listed in `source-differences.txt` that did not previously exist. Refresh route and compiled-view caches, then confirm `/up` and normal routes.

Do not roll back the database migration automatically. Its widening is additive; the migration's `down()` refuses to narrow columns if values would be lost. Retain the private SQL backup for recovery review, and do not restore it over live data without a separate recovery decision.
