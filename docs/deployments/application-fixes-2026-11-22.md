# Application fixes deployed over SSH — 22 November 2026

Deployed at the owner's explicit direction to proceed despite the outstanding release requirements. This deployment does not establish security recovery or independent clearance. No release attestation flags or closure signatures were changed.

## Scope

24 changed files: RBI future-birth-date handling, shared occupation/review labels, household relationship search, certificate issuance current reads, homeowner service-request eager loading, private Livewire temporary uploads, reliable success alerts, merged translations and corresponding compiled assets. Applied only `2026_11_20_000001_preserve_legacy_international_contact_numbers`, widening the users contact field to 20 characters.

Production-only landing sections, welcome widget, action styling, and translation-only keys were retained. Existing Composer dependencies and lockfile were not upgraded; the local dependency upgrades remain outside this release. Diagnostic bootstrap changes were not deployed. Existing uploaded files, environment settings, rewrite protections and cron definitions were not replaced. No queue worker or scheduler was manually run and no test message was sent.

## Release and backups

- Production root: `/home/u130796816/domains/southvillehoams.com/public_html`.
- Private release directory: `/home/u130796816/.hoa-deploy/update-20261122-bwhspbkq-v2`.
- Release SHA-256: `04d1fb06230a91f6cbb99ce98f53b48c06f2243184abc23a5d1e57e93e3221d5`.
- `before-targets.tar.gz` SHA-256: `4d930aa334ca713e35bd2a8cdf159e764edf71a5b18beba11957e3df0d74cb9b`.
- `before-database.sql.gz`: 195,664 bytes, gzip integrity passed; SHA-256 `f156549454c5d31aa972fd18138a77c7cbe51f78596b6a2c8c795f4f216c87d4`.
- Private manifest records each deployed file and before/after hashes. Source backup includes affected prior files, environment and prior cached configuration; keep it private.

The first attempt in the directory without `-v2` stopped before copying application files because the target list had Windows line endings. Its recovery routine restored the source archive, refreshed caches and returned the site online. The target list was corrected to LF and the second attempt took fresh backups and completed. Both attempts' logs are retained.

## Verification

- Focused PHP: 46 tests / 298 assertions passed.
- Additional private-upload and request-approval PHP: 24 tests / 177 assertions passed.
- Native MySQL 8.4 regressions: 214 tests / 1,700 assertions passed, no skips; disposable instance shut down successfully.
- Alert JavaScript: 7 tests passed.
- Fresh staged frontend install used `npm ci --ignore-scripts`; Vite build passed. Its missing-at-build-time hero image warnings were checked against existing production files.
- Production staged PHP lint passed as part of the backup preflight; archive and all 24 deployed file hashes matched.
- Targeted migration completed; configuration and compiled Blade caches rebuilt.
- `.env`, root `.htaccess` and `public/.htaccess` hashes unchanged. Livewire temporary-upload disk reads `local`.
- Homepage, `/up`, and `/homeowner/register`: HTTP 200.
- Guest `/admin/households` and `/admin/annual-dues`: HTTP 302.
- All nine manifest entry assets: HTTP 200; all manifest file references exist.
- Certificate pickup read-only check: activation boundary above ID 46 retained, zero eligible queued intents.

Test runs used local installed PHP dependencies, which differ from production for several packages. HTTP checks are smoke checks, not authenticated browser acceptance or security clearance. Evidence directories: `hoa-native-audit-o2oc5G`, `hoa-native-audit-bUSOVv`, and `hoa-native-audit-OykDkK` under the local temporary directory. Prepared package and comparison archive remain in `hoa-update-20261122-bwhspbkq` there.

## Rollback

Compare current hashes with the private manifest before restoring affected source/assets from `before-targets.tar.gz`; preserve any subsequent edits. Restore the old manifest with its referenced assets, refresh configuration and views, and verify availability. Leave the additive contact-number widening in place: narrowing may truncate valid values and the migration explicitly rejects unsafe narrowing. Do not restore the database over live records. Newly added unreferenced hashed assets can remain. The new shared RBI support class can remain if callers are reverted.

Security incident closure, backup restoration, operational delivery attestations and general private-default-storage verification remain unresolved. The owner's direction authorized this application update; it is not evidence that those requirements passed.
