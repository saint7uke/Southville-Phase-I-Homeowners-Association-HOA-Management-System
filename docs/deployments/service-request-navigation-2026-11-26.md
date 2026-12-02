# Service request save redirects

Deployed on 26 November 2026, Asia/Manila. Successful Admin service-request creation and editing now return immediately to `/admin/service-requests`, where the existing success alert appears once. Navigation does not require a timer or an OK click. SEC-01 remains unresolved; this narrow owner-authorized rollout does not establish security clearance.

## Changes and compatibility

Only the Admin branch of the create/edit pages' redirect destination changed. Staff retains its parent-page behavior; Resident pages and the shared alert implementation were not changed. The existing creation message remains **Service Request Submitted Successfully!**; edits retain **Service Request Updated Successfully!** or the existing workflow-specific message.

Redirects use Filament's successful-save lifecycle, after the transaction and notification. Validation failures and rejected transitions remain on the form with their input/errors. No workflow, authorization, schema, translation, notification-delivery, or asset changes were deployed.

## Verification

- Final isolated SQLite suite: **100 tests, 1,014 assertions, zero failures, errors, or skips**, exit 0. Coverage includes actual create/edit saves, redirect assertions, required-field failures, rejected/stale transitions, Staff navigation, service-request permissions, certificate eligibility, email eligibility, and shared feedback.
- Chromium: **2 passed**, exit 0. Actual create and edit flows were exercised in English at 390 px and Filipino at 1280 px. Each reached the list before success acknowledgement, displayed one appropriate alert, kept it dismissed after refresh, and persisted the expected synthetic details. Mobile and Filipino desktop update screenshots were visually inspected.
- Targeted Pint passed for four PHP source/test files. Node syntax, four acceptance-runner guard tests, source-pattern checks, and whitespace checks passed. Both deployed files passed production PHP 8.3.37 lint.
- This was scoped verification, not a full-system or native-MySQL acceptance rerun. Authenticated production saves were deliberately not performed; all functional mutations used disposable local data with external delivery disabled.

Final PHP evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-mpvyEQ`. Before/after candidate fingerprints matched: `dc253ce6c83bb20b9a6c7175d6b92265a97b6ecb74f23a2290999411ce0e9b58`. Baseline Git HEAD was `073635838556475de811aa38cb1fb9dffc8d18a2`, with this change and pre-existing worktree changes kept separate in the deployment manifest.

Final browser evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-NG8kv6`. Earlier attempts remain preserved: `vpAsIX` used incorrect fixture-name/field selectors; `rZvAPq` raced edit-page initialization; `r3keOM` used an unsuitable internal-component readiness check. The final test waits for page load and the public Livewire readiness condition without weakening its save, redirect, notification, refresh, or database assertions. Earlier successful PHP suites whose overall candidate changed during browser-test editing remain diagnostic-only; the final run above had an unchanged candidate.

## Production rollout and rollback

Private staging/source/configuration/database backups are at `/home/u130796816/.hoa-private/backups/request-nav-20261126-b715e8`, verified mode 700. Local deployment evidence is at `C:\Users\bargo\AppData\Local\Temp\hoa-request-nav-20261126`.

Production files matched their expected Git baseline before deployment. The guarded helper held the existing email/SMS worker locks, made private source/configuration and transaction-consistent SQL backups, tested the compressed database archive, briefly enabled maintenance mode, installed the two PHP files, refreshed compiled views, verified installed checksums, and returned the site online. The database backup was integrity-checked, not restored as an acceptance exercise.

- Payload SHA-256: `cce51e16cb15623ec37224000b5888fb14702448ddc25d6f15058783a1168f25`.
- Helper SHA-256: `392f289ce807f87c1f4cd67d030fd5410e6c1044be31388fc58a8482b7a2ef01`.
- Database gzip SHA-256: `01a8ec42b78c99b7f89ab1e26444c14d3a0e28f854a00d8124b4e269dad1eb54`.
- Installed create-page SHA-256: `c2110c1765172455439786d89a5214ea0f40ae2cdd9b220cd21978d255b6555b`.
- Installed edit-page SHA-256: `dd420386f01586ec931ace8f19aee4bcd0c1bd9f43a7cca6548aeaf8e9c0544b`.

Request, certificate, email/SMS-delivery, and audit-row hashes were unchanged during installation. All **127 baseline default-queue jobs**, configuration, shared feedback code, asset manifest, and both temporary-upload containment rules were unchanged. No migration, build, scheduler invocation, queue replay, real notification, or production request edit/create was performed. Unrelated local changes were not deployed.

Read-only HTTP checks passed **7/7 before and 7/7 after**: landing/health returned 200, guest Admin list/create and Staff list routes redirected to authentication, and both temporary-upload URL prefixes returned 403.

Rollback only the two affected source files and refresh views using:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/request-nav-20261126-b715e8/deploy.php rollback
```

The helper refuses later source/configuration changes and verifies business records and queues remain unchanged. Do not restore the backup database over live records. There is no schema or asset rollback.
