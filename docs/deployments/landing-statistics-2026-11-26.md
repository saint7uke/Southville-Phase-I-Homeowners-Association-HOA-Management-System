# Landing page contact and community statistics

Deployed by SSH on 26 November 2026. The landing page displays `hoasouthville@gmail.com`, exact database-backed Residents and Households totals, and plain Community Support and Resident Focused statements instead of the former numeric claims. SEC-01 and other readiness findings remain unresolved; this rollout is not security clearance.

## Count definitions

Residents counts unique active, non-archived accounts with the resident role and a non-archived homeowner record. Owners, Co-owners and Tenants qualify; Admin/Staff roles, pending/rejected/inactive accounts and missing/archived profiles do not. Delinquency does not independently exclude an active account. Households counts non-archived Household records, not resident accounts, members or families.

Counts are calculated on each landing-page request and passed to React as two aggregate integers. They refresh on the next page load. No new endpoint, migration, notification, or private resident payload was added. The public contact email override does not change stored System Settings or SMTP configuration.

## Verification

- Focused landing, public UI, project-publication, resident household and household-head regressions: **79 tests, 605 assertions, zero errors, failures or skips**. Evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-landing-statistics-final.xml`.
- Chromium: **two workflows passed**, English desktop with animations and Filipino mobile with reduced motion. Verified four cards, exactly two animated counts, localized service statements, email link and no horizontal overflow. Evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-xhnOuc`.
- Targeted PHP formatting, JavaScript syntax and whitespace checks passed. Production build passed with two existing hero-image resolution warnings; both image URLs returned 200 after deployment.
- Production: **34 content-free HTTP checks passed**, including public health/assets, authentication redirects, and 403 responses for both temporary-upload URL variants. A read-only Chromium check confirmed rendered counts and the email link; screenshots of About and Contact were inspected. The map's external requests were blocked during this check, so the screenshot does not establish map-provider availability.
- Read-only database totals and the public rendered page matched: **5 eligible registered residents and 6 non-archived households** at verification time. These are separate populations, not an occupancy ratio or total RBI population.

An initial test fixture incorrectly mass-assigned the protected account-status field. The fixture was corrected without changing application guards; the complete focused suite then passed. These workstation results are local diagnostics, not recovered-infrastructure SEC-01 acceptance. Firefox/WebKit and a full-system suite were not run for this scoped change.

## Deployment and backups

Nine application source/view/style/translation files and matching compiled assets were reviewed against production predecessors. Production-specific translations were preserved. Unrelated complaint, billing, recovery and test-tool changes were excluded. Assets were installed before the manifest; compiled views were refreshed. Final manifest SHA-256: `6b2ec2adddae98871ab583f01aec9d9a57dd79840cfa3bc4c91bcdfc03323578`.

The initial activation attempt failed its combined integrity comparison and restored source and the manifest. A subsequent private SQL-data comparison found no changed table INSERT data relative to its backup. The initial mismatch was not reproduced or conclusively attributed. A fresh guarded retry passed all record, queue, configuration and installed-file comparisons; the initial attempt and its evidence remain preserved.

Owner-private backup directories:

- `/home/u130796816/.hoa-private/backups/landing-statistics-20261126`: original source/asset predecessors, configuration, database backup, initial attempt and diagnostic evidence.
- `/home/u130796816/.hoa-private/backups/landing-statistics-20261126-retry1`: fresh successful-retry backups and deployment result. Database archive SHA-256: `0a4289634928756b09b2d19187f6384dd228b4b9c58723e215ae3ada90380031`.

Source and assets are under `before/`, configuration under `before-config/`, and the transaction-consistent database dump is `before-database.sql.gz`. Archive integrity was checked; a full database restore rehearsal was not performed. Local sanitized deployment/health evidence and production screenshots are under `C:\Users\bargo\AppData\Local\Temp\hoa-landing-statistics-20261126-retry1`.

Final checks found no installed checksum mismatches, no changed baseline default jobs, and unchanged protected configuration. All 127 default jobs were preserved. The successful activation's business-table comparisons passed. No production resident/financial records were edited, queues consumed, SMS/email sent, or security closure flags changed.

## Rollback

Use `/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/landing-statistics-20261126-retry1/deploy.php rollback` only after comparing current production files. The helper refuses unexpected source/configuration differences, acquires notification-worker locks, restores the preceding source and manifest, refreshes views and restores site access. Retain the new hashed assets for existing clients. Rollback must not restore an older database, change configuration, replay queues or remove upload containment.
