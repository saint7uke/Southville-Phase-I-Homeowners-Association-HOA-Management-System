# PHP formatting cleanup on 23 November 2026

The owner authorized correction and SSH deployment of the eleven previously reported formatting failures. This cleanup changes imports and equivalent class references only. It does not close SEC-01 or change production-readiness attestations.

## Reviewed changes

Laravel Pint applied the existing Laravel preset to the eleven files listed under Outstanding formatting in [the preceding deployment record](remaining-ui-dependencies-2026-11-22.md). Review against private pre-format copies confirmed equivalent `StatusColor` imports and calls, removal of one unused import, and route import ordering. Existing unrelated working-tree changes were preserved.

No schema, configuration, dependency, asset, permission, notification or business-rule change is included. No migration, asset build, queue replay or delivery test is required for this cleanup.

## Local and staging checks

- All eleven local files passed PHP syntax checks and targeted Pint checks.
- Maintained PHP source passed `php vendor/bin/pint --test app routes config tests database bootstrap/app.php bootstrap/providers.php scripts`.
- An earlier broad check explicitly included `bootstrap/cache` and failed on generated `packages.php` and `services.php`. Those generated files were not reformatted or deployed.
- All eleven staged files passed production PHP 8.3.37 syntax checks. Production source checksums matched the private pre-format baseline.
- The initial private deployment-helper verification failed because Hostinger disables PHP `exec()`. No live file was changed. Linting was moved to the SSH shell, the helper was updated, and verification passed.

The fresh full SQLite suite passed: 1,064 tests, 1,045 passed, 19 skipped, 11,534 assertions, zero failures/errors/risky tests, exit 0. The run took 783,457 ms. Eighteen skips require native MySQL; one requires an enforcing POSIX-permission environment. Native MySQL and authenticated production workflows were not rerun for this formatting-only candidate. Earlier native results do not count as execution against this candidate.

Evidence is retained in `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-l7zmAL`, including the report, JUnit results, event log and before/after source inventories. The runner labels these as diagnostics from the unrecovered workstation, not independent recovery evidence. Source-integrity scanning found no configured-pattern matches in 1,097 files; that does not establish host trust.

## Private artifacts

Local preparation and pre-format copies: `C:\Users\bargo\AppData\Local\Temp\hoa-format-20261123`.

Private production staging and rollback directory: `/home/u130796816/.hoa-private/backups/format-20261123`, mode 0700. The manifest records before/after hashes for exactly eleven files. The helper refuses mismatched production baselines and verifies protected configuration, access rules, configuration cache and the asset manifest remain unchanged.

The uploaded archive SHA-256 is `21f264cd031573cb24ba781f02bd950e1709f0537b419c6ed7d0366719c200a4`. Its original helper is superseded by the separately uploaded helper with SHA-256 `983cb4099cd39d95b8d9b56fb07560923f8e8c7a61093a1675d1000e8295250d`; do not re-extract the archive over that helper.

## Activation and health

SSH host-key verification remained enabled. The deployment rechecked all production baseline hashes, saved and verified private source backups under `before/`, atomically replaced each file, and verified all eleven installed hashes. Protected `.env`, root/public access rules, configuration cache and asset manifest hashes remained unchanged. The helper returned exit 0 with `verified_files=11` and `protected_files_unchanged=true`.

Seven bounded HTTP HEAD checks passed before and after deployment: public home and `/up` returned 200; Admin households, annual dues and certificates redirected to authentication with 302; both temporary-upload URL prefixes returned 403. These are availability/access-front-door checks, not authenticated workflow acceptance. No production documents were downloaded.

The read-only production readiness command still returned exit 1 and `ready=false`: default storage remains public and worker, scheduler, backup restoration, mail delivery, private-storage and SEC-01 attestations remain unverified. Private document and temporary-upload configuration checks pass. No attestation was changed. No cache refresh was necessary for import-only changes; no database, queue, notification, asset or configuration mutation was performed.

## Rollback

After checking for later overlapping changes, run the guarded helper from an authorized environment:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/format-20261123/deploy.php rollback
```

It refuses unexpected current hashes and restores only the eleven saved source files. Do not restore a database or purge queues for this source-only rollback. Existing caches need no rebuild because route definitions and application behavior are unchanged.
