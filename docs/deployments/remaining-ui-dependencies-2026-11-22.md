# Application and dependency deployment

22 November 2026, Asia/Manila. At the owner's explicit instruction to proceed despite release gates, deployed the remaining reviewed application changes and approved dependency upgrades after additional testing. Activation and post-deployment verification succeeded. This is an owner-directed exception for this candidate, not SEC-01 closure or a declaration of production readiness.

## Deployed scope

- Removed the landing page's How it works and closing callout sections and the Registration steps navigation entry. Kept Contact and office, its map/directions link and Resident login.
- Removed the explicit Admin dashboard PortalWelcome registration and unused import.
- Updated the Annual Dues navigation icon to a calendar.
- Installed matching PHP dependencies and lockfile, updated the npm lockfile, and deployed the freshly built assets. Payment record actions remain icon-only.

| Package | Previous lockfile version | Updated lockfile version |
| --- | --- | --- |
| Laravel framework | 12.69.2 | 12.73.0 |
| PhpSpreadsheet | 1.30.6 | 1.30.8 |
| Symfony HTML Sanitizer | 7.4.18 | 7.4.23 |
| Symfony HTTP Foundation | 7.4.21 | 7.4.23 |
| Symfony HTTP Kernel | 7.4.18 | 7.4.23 |
| Symfony MIME | 7.4.18 | 7.4.22 |
| Symfony Routing | 7.4.18 | 7.4.23 |
| Symfony YAML, development only | 7.4.21 | 7.4.23 |
| npm follow-redirects | 1.16.1 | 1.16.3 |

The new production vendor directory contains 140 runtime packages installed with `--no-dev --no-scripts --no-plugins`. The previous 175-package directory, including development tools, is retained privately for rollback. Package discovery was refreshed before booting the runtime-only bundle so cached development providers could not reference removed classes. Composer installation scripts, migrations, seeds, queue workers and the scheduler were not invoked.

Compared 648 application/configuration/resource/route/translation/migration and dependency files. Post-deployment, 642 match the local candidate. The six deliberate exclusions are the diagnostic-only bootstrap change and `IsolatedAuditEnvironment` helper, two whitespace-only mail-view differences, and production-only obsolete translation entries retained in both language files. No other differing application source remains in that inventory. Production-specific access rules and unrelated worktree changes were preserved.

## Verification

Base revision: `3965cdcdce686e1e5fef2fdb7e88c47fbe1e7ccd`, with existing dirty-worktree changes preserved. Both complete suites used the same before/after candidate SHA-256:

`8f9dd24e308308f3a200338b0ef95c5b0b9a86f4a276ca3e2250868abf3a3b7d`

| Check | Result |
| --- | --- |
| Native MySQL 8.4.9, fresh loopback-only instance | 1,064 cases: 1,063 passed, one Windows-inapplicable POSIX permission skip; 11,643 assertions; zero failures/errors/risky cases; exit 0; 44m37.894s |
| SQLite, separately isolated environment | 1,064 cases: 1,045 passed, 19 skips; 11,534 assertions; zero failures/errors/risky cases; exit 0 |
| Skip reconciliation | All 18 MySQL-only cases skipped on SQLite actually executed successfully on native MySQL; the remaining POSIX permission case still needs a non-root Linux runner |
| Tooling | 43 passed, zero failures/skips |
| Production asset build | Passed; 23 manifest entries and nine configured entrypoints; npm audit reported zero vulnerabilities |
| Synthetic landing-page browser checks | 24 passed across Chromium, Firefox and WebKit; 390/1440 widths, English/Filipino, light/dark preferences; no horizontal overflow, missing navigation targets or premature sections |
| PHP formatting | Targeted files passed; full-project Pint exited 1 for 11 existing files outside the deployed payload, listed below |
| Production PHP 8.3.37 staging | Platform requirements and Composer security audit passed; no advisories or abandoned packages reported |
| Synthetic PHP 8.3 dependency checks | Validation including Unicode boundaries, HTTP routing/kernel, sanitizer, MIME without transport, runtime-only package exclusion, and XLSX write/read/calculation passed; development YAML parsing passed locally |
| Clean-cache comparison | All 16,410 staged vendor files matched a second installation using a new private Composer home/cache, without scripts/plugins or inherited Composer authentication |
| Production verification | All 32 installed payload hashes, all 140 runtime package versions and the complete installed vendor fingerprint matched; effective compiled configuration and protected files remained unchanged |
| Read-only HTTP health | 33 checks passed: public pages/health, all 25 referenced built assets, guest-protected Admin/PDF routes, and both temporary-upload URL prefixes; public HTML references the new landing bundle |

The existing Composer 2.10.3 executable matched its official published SHA-256: `7a2d379d5b8ffdaa028580ef26494c36d2feef4b178d3dd1473a4dbc5e17c8d6`. This and clean-cache equality are dependency-integrity checks, not independent host clearance.

The browser checks used synthetic empty public datasets and image placeholders, with external requests blocked. Both production hero-image URLs separately returned 200. The Google map's actual remote rendering and authenticated production CRUD were not exercised. Production guest redirects establish authentication-front-door availability, not complete role-based functional acceptance. The PHP suites used disposable data and notification fakes, never production recipients or records.

Preparation failures were corrected before activation: the initial isolated asset copy lacked the language directory, and a synthetic dependency fixture initially attempted to load development-only YAML in the runtime-only bundle. Neither was an application failure or production activation attempt. Final reruns passed. Earlier evidence remains separate from these results.

### Outstanding formatting

Full-project Pint reported existing style violations in these unchanged production-matching files:

- `app/Filament/Homeowner/Pages/MyHousehold.php`
- `app/Filament/Homeowner/Resources/Complaints/ComplaintResource.php`
- `app/Filament/Homeowner/Resources/Dues/DuesObligationResource.php`
- `app/Filament/Homeowner/Resources/Payments/PaymentResource.php`
- `app/Filament/Homeowner/Widgets/RecentPayments.php`
- `app/Filament/Resources/Certificates/Tables/CertificatesTable.php`
- `app/Filament/Resources/Homeowners/RelationManagers/TenantsRelationManager.php`
- `app/Filament/Resources/Users/Tables/UsersTable.php`
- `app/Filament/Staff/Widgets/StaffRecentPayments.php`
- `app/Filament/Widgets/RecentPayments.php`
- `routes/web.php`

They were not silently reformatted during a fingerprinted test run or included in this payload. Full-project formatting is not recorded as passed.

## Backups and activation

Private production directory, mode 0700:

`/home/u130796816/.hoa-private/backups/all-review-20261122-72ff25093c0b36c2`

It contains original affected files under `before/`, compiled configuration/provider-cache backups, `previous-vendor`, a compressed vendor backup, a transaction-consistent database dump, baseline/activation metadata, deployment helpers and restricted logs. Credential-bearing configuration and database files must remain private. Gzip integrity checks passed; this was not a disposable restore rehearsal.

| Artifact | SHA-256 |
| --- | --- |
| `before-vendor.tar.gz` | `ba5bc30d1a70dcb7dab8f73e7d4cd01bb782fc74d5656a8e75e8b3ae2a59db53` |
| `before-database.sql.gz` | `8f83ffda4ae207b3e96a0796c9e2ccb7ebe45abd0109744136ac4d49b4ef074e` |
| `payload.tar.gz` | `50757aa33f90f225770521873ccbf095fa28e6fedcab6db821d97d36b96eb2a3` |
| `deployment-manifest.json` | `1b781693a7887b323c551e425b082097cd91bcbef7cc879b3a5f0d0d12c5d76f` |
| Final `deploy-all.php` | `4c95721be4fd978c2179682fe537fa6aa78485cb0d9afdc7f09ce7b013079895` |
| `refresh-package-manifest.php` | `24d689eee7de601cb87b3904a71e4b6754d50d001b281af1d10ffbb319cf1527` |

The original payload archive retains the initial deployment helper; the final helper adds worker-lock coordination and pre-boot package-cache refresh. Final helper checksums were verified separately before activation. Source/assets payload checksums did not change.

SSH host-key validation stayed enabled. Activation held the same process locks used by the unchanged pickup-email and SMS cron wrappers, entered maintenance, switched the complete vendor directory, installed reviewed source/assets, refreshed package/configuration/view caches, and updated the build manifest last. The site then left maintenance. No cron schedule or worker wrapper was edited or invoked. All 115 baseline default-job IDs and row hashes remained unchanged; newly arriving legitimate jobs do not have to keep the global count fixed.

`.env`, both `.htaccess` files, the production bootstrap, checked HOA/pickup configuration, retained translations and both worker wrappers passed before/after checksum checks. The upload containment remains effective. No migration, production business-record edit, snapshot, issuance, queue replay or test notification occurred.

Local private rollout artifacts: `C:\Users\bargo\AppData\Local\Temp\hoa-all-rollout-72ff25093c0b36c2`. Complete test evidence: `hoa-native-audit-DuogWH` and `hoa-native-audit-LjcQUe` beneath the same local temporary parent. The acceptance preparation verified 571 staged frontend source inputs and every non-asset payload file against the tested candidate.

## Remaining readiness issues

The deployed `hoa:release-check --json` still returns exit 1 and `ready=false`. The default disk remains public; document and temporary-upload disk configuration passes. Worker, scheduler, restore, mail-delivery, private-storage and security-closure attestations remain false. No flag or closure signature was changed to make the check pass.

SEC-01 recovery, host trust, credential disposition, historical storage exposure, trusted-environment acceptance and actual operational verification remain unresolved. Local tests and hosting diagnostics are not independent recovery evidence. This owner-directed deployment does not waive those requirements for future releases.

## Rollback

From an authorized administrative environment, after checking for subsequent source/configuration changes:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/all-review-20261122-72ff25093c0b36c2/deploy-all.php rollback
```

The helper acquires the existing notification-worker locks and refuses unexpected later source, dependency or configuration changes. It restores the prior source, manifest, vendor directory and compiled configuration/provider caches, clears views and returns the site from maintenance. Newly hashed assets remain inert for reference safety. Never restore the database over live records for a code rollback. If later releases overlap these files, reconcile manually instead of forcing an old restore. Recheck public health, protected routes, asset references and queue isolation afterward.
