# Storage readiness deployment

22 November 2026, Asia/Manila. At the owner's explicit direction to proceed despite release gates, deployed only the reviewed storage-readiness repair. This is a recorded owner-directed exception, not independent SEC-01 closure or evidence that release requirements passed. The readiness command remains fail-closed and operational/security attestations were not changed.

## Deployed scope

- Added `app/Support/PrivateStorageReadiness.php`.
- Updated `app/Console/Commands/CheckProductionReadiness.php` to inspect default, document and temporary-upload storage separately and expose boolean diagnostics.
- Added explicit private file/directory visibility to the existing local disk in `config/filesystems.php`.

Production comparison found only the reviewed differences in the two existing files; the helper was absent. Installed the helper before its caller, then the configuration source. Rebuilt compiled configuration and verified that its normalized contents were identical apart from the two approved local visibility fields.

No migration, asset build, dependency upgrade, worker/scheduler invocation, notification test, upload move/deletion or business-record edit was performed. `.env`, `config/hoa.php`, the checked certificate configuration, existing worker wrappers, the build manifest, root `.htaccess` and `public/.htaccess` checksums remained unchanged. The temporary-upload containment remains installed. Other dirty-worktree changes were excluded.

## Backups and verification

Private production stage and backup directory, mode 0700:

`/home/u130796816/.hoa-private/backups/storage-readiness-20261122-75d544240c0ded68`

The directory contains the standalone deployment/rollback helper, reviewed payloads, `before-command.php`, `before-filesystems.php`, `before-config-cache.php`, a private baseline, activation metadata and cache-refresh logs. Files were staged with mode 0600; production source modes were preserved and the new helper uses 0644. The cached-configuration backup is credential-bearing and must remain private. No new database dump was made for this source/configuration-only repair; no database restore is part of rollback.

Local staging is retained at `C:\Users\bargo\AppData\Local\Temp\hoa-storage-rollout-75d544240c0ded68`. The existing `.hoa-sec01-owner-evidence` directory failed the helper's restricted-access check with `Broad evidence access`; it was not repaired, uploaded or reused. A fresh staging directory passed the private-ACL check. The evidence-directory warning needs separate privacy review and does not establish who accessed it or how its access changed.

Installed SHA-256 values:

| File | SHA-256 |
| --- | --- |
| `app/Support/PrivateStorageReadiness.php` | `0f967e6edb8934e854df1cf3010d24576cf7ac4f0b906367b7cd6974c6ebcafb` |
| `app/Console/Commands/CheckProductionReadiness.php` | `619f1bcae745cd33e6f8f7dfb618ddb001a41836e8a81f59c1b42960d3cf2a6f` |
| `config/filesystems.php` | `6b822ed3b8731eb887c82222242c5fe815642b7480e6191ae3840bbc2d2d7925` |

The SSH host key matched the previously supplied ED25519 fingerprint. All staged PHP files passed production PHP 8.3 lint; the standalone verifier confirmed installed checksums and protected configuration. Local source screening found no known-loader rule findings among 1,095 inventoried files, and targeted Pint passed. The repair's previously recorded local regressions passed 106 PHP tests / 635 assertions and 43 tooling tests; those are not production acceptance or independent host clearance.

Read-only HTTP HEAD checks after activation:

| Route | Result |
| --- | --- |
| `/` | 200 |
| `/up` | 200 |
| `/homeowner/register` | 200 |
| `/admin/households` as guest | 302 |
| `/admin/annual-dues` as guest | 302 |

These are availability/authentication smoke checks, not authenticated end-to-end acceptance.

## Remaining readiness failures

The deployed `hoa:release-check --json` returned exit 1 and `ready=false`, as expected for unresolved requirements. Document and temporary-upload storage configuration passed. The effective default disk is public: `not_public_disk`, `private_visibility` and `root_not_publicly_mapped` were false. This narrows the prior storage failure; changing the default still requires compatibility review, not an automatic environment edit.

Queue-worker, scheduler, backup-restoration, mail-delivery, private-storage and security-closure attestations remain false. The unchanged blank closure record was not signed. This deployment does not resolve host trust, credential exposure, historical storage disclosure or the outstanding operational checks.

## Rollback

From an authorized administrative environment, use the private standalone helper only after comparing the current installed hashes and configuration with its baseline:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/storage-readiness-20261122-75d544240c0ded68/deploy-storage.php rollback
```

The helper refuses unexpected source or later configuration changes. It restores the two prior source files and compiled configuration atomically, retaining the newly added helper unreferenced rather than deleting it. It does not restore a database, alter `.env`, remove upload containment or replay notifications. Stop for manual reconciliation if subsequent releases changed these files; never blindly restore an old cached configuration over newer settings. Recheck site health after rollback.
