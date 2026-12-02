# Dues settings deletion fix and deployment

Deployed on 26 November 2026, Asia/Manila. Dues Settings now explains protected records, reports per-record deletion outcomes, and displays readable notification text instead of HTML tags. This was a narrow owner-authorized rollout; SEC-01 remains unresolved and no security-clearance or readiness flags were changed.

## Behavior and safeguards

Single-row, edit-page, and bulk deletion use the same transaction-backed operation. It acquires the schedule-name lock before the setting-row lock, checks the current record, rechecks authorization, and deletes through Eloquent so the existing audit observer runs inside the transaction. A renamed stale record fails without deletion; a missing record is reported as unavailable.

Settings referenced by obligations or payments cannot be deleted. Archived payments also count as financial history: previously, the policy excluded soft-deleted payments even though the foreign key still prevented deletion. The policy and operation now recognize that history and show guidance to use Close schedule. Closing remains a separate confirmed action, not an automatic response to failed deletion.

Bulk feedback distinguishes deleted, protected, unavailable, unauthorized, and failed outcomes. Partial completion produces a warning; zero deletions produce danger feedback; only complete deletion produces success. Technical exceptions are reported privately rather than inserted into the user-facing message.

The shared notification bridge strips formatted markup, preserves paragraph and list separation, and decodes entities for the existing plain-text alert renderer. It does not enable HTML rendering. English and Filipino messages were added. No schema, financial calculation, payment workflow, frontend source, or built asset changed.

## Verification

- Isolated SQLite regression run: **67 tests, 683 assertions, zero failures, errors, or skips**, exit 0. Coverage includes actual single/bulk table actions, mixed protected/eligible selections, archived payment protection, unauthorized Staff access, stale records, failed deletion rollback, audit preservation, dues/payment workflows, Annual Dues, interface behavior, and shared feedback.
- Chromium integration: **2 passed**, exit 0. Actual eligible and protected row actions were exercised in English dark mode at 390 px and Filipino light mode at 1280 px. Synthetic database checks verified deletion, protected rows remained visible, notification content had no literal paragraph tags, and there was no page-wide horizontal overflow. Both screenshots were visually inspected.
- Targeted Pint: **8 PHP files passed**. Node syntax, four runner-guard tests, source-pattern scan, and whitespace checks passed. Production PHP 8.3.37 lint passed for all six deployed PHP files.
- These are scoped diagnostics, not a full-system acceptance rerun or independent incident clearance. Native MySQL concurrency was not rerun for this change. No authenticated production deletion was performed.

Private successful PHP evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-unTIzU`. The before/after candidate fingerprint matched: `06bd0b724484939d460fe995a765820db9383f942fcfd1d524dbb35c3d3e03bf`.

Private browser evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-iOcsps`.

The original failed run remains preserved at `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-q52S4J`: a new test initially referenced a nonexistent Homeowner factory. It was corrected to create a synthetic homeowner explicitly before the final successful run.

## SSH rollout evidence

Production source was compared against local HEAD `073635838556475de811aa38cb1fb9dffc8d18a2` before deployment; new files were required to be absent. Existing translation entries matched the expected baseline, and production-only entries were preserved. Eight reviewed files were installed: six PHP files and two translation files. Tests, tooling, and pending recovery-preparation changes were not deployed.

Private deployment and backup directory: `/home/u130796816/.hoa-private/backups/dues-delete-20261126-a6409e`, verified mode 700. It contains source/configuration backups, a transaction-consistent SQL backup and tested gzip copy, reviewed payload/manifest, baseline hashes, and private command logs. This database backup was integrity-checked, not restored as an acceptance exercise.

- Payload SHA-256: `3bf4e2685cde7db9060bd6479ef31b3312b1bad9fe2e578ec0cbec7570f696fe`.
- Deployment helper SHA-256: `9853c360e548123657e91caf17fe23500f3d5730b13aa2b95b1af60f069575af`.
- Database gzip SHA-256: `6ea34cf6e3b86e86aeade41a4473d3a312be09fd7252c6825579e0b795443c13`.

The guarded helper held the existing pickup-email and SMS process locks, briefly enabled maintenance mode, installed files, refreshed compiled views, verified all eight installed checksums, and returned the site online. No migration, build, configuration-cache rebuild, scheduler invocation, queue replay, or notification delivery was performed.

Hashes of dues settings, obligations, payments, homeowners, and audit records were identical before/after installation during maintenance. All **127 baseline default-queue jobs** were unchanged. Configuration, both upload-containment rules, and the asset manifest retained their exact hashes.

Read-only HTTP checks passed **7/7 before and 7/7 after**: landing page and health endpoint returned 200; guest Admin/Staff dues-settings and Admin Annual Dues routes redirected to authentication; both protected temporary-upload URL prefixes returned 403. Authenticated production workflows were deliberately not mutated or presented as functionally verified.

## Rollback

Use the verified production PHP binary:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/dues-delete-20261126-a6409e/deploy.php rollback
```

The helper refuses unexplained later file/configuration changes. It restores the affected existing source/translation files, removes only the two newly added PHP files, refreshes compiled views, and verifies business records and queues remain unchanged. It does not restore the live database or alter financial history. There is no schema or asset rollback for this release.
