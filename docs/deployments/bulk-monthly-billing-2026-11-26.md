# Bulk monthly billing and Annual Dues

Deployed on 26 November 2026, Asia/Manila. SEC-01 remains unresolved; this owner-authorized feature rollout does not establish host trust or security clearance.

## Billing behavior

Annual Dues summarizes monthly dues by year. There is no additional annual fee. Admin and authorized Staff can preview one active Monthly schedule for a month or range within the current year, then explicitly confirm issuance. January through December means twelve monthly obligations per eligible property.

The existing resident table, search, sorting, pagination, View dues modal and historical year filter remain. The individual action is labeled Prepare one property. Residents receive no bulk-billing controls.

Each preview freezes the schedule rate and property scope. The details show due dates, amounts, existing bills and review reasons. Confirmation records a run; processing uses at most twenty item transactions per request and resumes from remaining Ready items. The page polls only a Running run; refreshing preserves its identifier. Staff can access their own runs, while Admin can review all runs.

Schedule locks precede property and liable-account locks across bulk, manual and scheduled generators. The existing property identity and liable-account rules determine eligibility. Co-owners and linked tenants do not multiply property charges. Immutable property snapshots identify existing assessments after account moves; cancelled obligations remain existing bills rather than being reactivated. Changed property records are skipped; a changed schedule pauses remaining issuance and requires a new preview. Failed items are disclosed, not silently retried.

New run/item tracking tables are additive and retain audit history. Settings referenced by a saved preview or run cannot be deleted. Initiation, completion and schedule-change pauses are audited. No notification queue, scheduler or email/SMS delivery is used by bulk issuance.

## Verification record

Functional tests used disposable data, isolated storage/configuration and disabled delivery. Final results:

| Check | Actual result | Private evidence directory under the local temporary folder |
| --- | --- | --- |
| Focused SQLite financial, payment, tenant, receipt, certificate, report and authorization regressions | 160 tests, 1,073 assertions; zero failures, errors or skips; exit 0 | `hoa-native-audit-ZcmD71` |
| Dues deletion, feedback and billing regressions | 67 tests, 683 assertions; zero failures, errors or skips; exit 0 | `hoa-native-audit-4eUCW5` |
| Native MySQL 8.4.9 feature and concurrency tests | 17 tests, 81 assertions; zero failures, errors or skips; exit 0 | `hoa-native-audit-ayZLsZ` |
| Final SQLite feature-only reproducer | 14 tests, 69 assertions; exit 0 | `hoa-native-audit-IYuj2F` |
| Chromium Admin English/light desktop and Staff Filipino/dark mobile | Both passed, exit 0; actual preview, confirmation, database effects, duplicate prevention, search, refresh and overflow assertions | `hoa-alert-browser-interface-yl16cL` |

All four final PHP runs retained the unchanged candidate fingerprint `769d3cb4527ed171610394155f203719257eb565387889f28efd9a39245ba61e`. Baseline Git HEAD was `073635838556475de811aa38cb1fb9dffc8d18a2`, with pre-existing dirty work preserved. The native instance was verified as loopback-only MySQL 8.4.9 and shut down afterward. Three real two-process races exercised bulk versus bulk, manual preparation and scheduled generation.

The final permission regression deactivates the synthetic actor while liability is being loaded. Authorization is rechecked after lock waits and before creating the charge; failure rolls back the item and leaves it Ready rather than billing once before the next batch check. Confirmation also rechecks authorization inside its transaction.

Both completed browser screenshots were visually inspected. Authentication used the real CSRF-protected login endpoint with shared browser cookies, without following its unrelated dashboard redirect; billing actions were exercised through the actual page. This avoids single-threaded test-server dashboard interference without faking authentication. Firefox/WebKit, an exhaustive keyboard journey and production load testing were not performed. Production authenticated billing was deliberately not exercised.

Targeted Pint passed for thirteen PHP files. Four runner-guard tests, Node syntax and whitespace checks passed. The production build passed using `npm.cmd`; PowerShell initially blocked `npm.ps1`. Two existing hero-image resolution warnings remained; both deployed image URLs returned 200 in preflight. No CSS/JavaScript source was changed; matching assets include the updated bilingual dictionary.

Earlier results are retained separately, not substituted for the final runs: the initial fixture error is in `hoa-native-audit-ypMRY3`; the broader native diagnostic passed 28 tests before final refinements in `hoa-native-audit-EapBMX`; candidate-changing/aborted attempts remain in the other private native-audit directories. Earlier browser failures and superseded runs remain in `hoa-alert-browser-interface-mJpUR8`, `bIW0A6`, `x4MMgA`, `uwWSqK`, `f6XWou`, `odJUsT` and `7pCFVy` with that same prefix. They exposed cold-navigation/locale timeouts, a dependent fixture-count expectation and unsuitable dashboard-redirection expectations. Only owned superseded test processes were stopped. No failed-run evidence was deleted.

## Rollout and rollback

Reviewed scope is fifteen source/template/translation/migration files plus matching built assets and the manifest. Pending SEC-01 preparation and unrelated application changes are excluded. Production translation entries unrelated to this feature are preserved.

Private staging and backups: `/home/u130796816/.hoa-private/backups/bulk-billing-20261126-d498fa`, verified mode 700. Local deployment evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-bulk-billing-20261126`.

The guarded helper compared production files against reviewed predecessors, preserved unrelated production translations/styling, and created private source/asset/configuration and transaction-consistent SQL backups. The compressed database archive passed its integrity test; a full production restore rehearsal was not performed. The helper held existing notification-worker locks, used maintenance mode, applied only the additive tracking migration, installed matching assets before the manifest, refreshed views, verified all twenty-five installed checksums and returned the site online.

Migration `2026_11_26_000001_create_bulk_billing_runs` is recorded as Ran in batch 22. Both tracking tables remained empty. Installation preserved dues-setting, obligation, payment, homeowner, audit, request, certificate and delivery-row hashes, all 127 baseline default jobs, protected configuration and both temporary-upload blocks. No production billing, payment edit, queue consumption, scheduler execution or test notification occurred. Unrelated recovery/application files were excluded; no closure flags changed.

- Payload SHA-256: `c80dd3eda164ff9d74c0d129f37c9ca227b7d404c8f2c3424f53726dbd3c82c5`.
- Helper SHA-256: `cd0bbdb4fc421df1effa507256f51046586dbc990887bf9d07573533849ac6e2`.
- Database gzip SHA-256: `9891d524d93a1e731beb5ee134c86c43a00a73e76fb72970d29cffc0d811c33e`.
- Installed billing service SHA-256: `2b53695825b06834248dadd16fb4ebfbdc9365ed2051aa7393c29a5b08a41a11`.
- Installed asset manifest SHA-256: `3efe324de0e138805f227e001b3c8e2001c92cf7186ce088b33871bb03bcbe6c`.

Read-only HTTP checks passed 9/9 before deployment and 34/34 afterward: landing and health returned 200, guest Admin/Staff/Resident Annual Dues routes redirected to authentication, both temporary-upload prefixes returned 403, both existing hero images returned 200, and all twenty-five assets/fonts referenced by the new manifest returned 200. Two initial Node HTTP probes timed out connecting to CDN addresses; the system HTTP client returned 200 and the complete bounded curl-based probe passed. Evidence is in `before-health.json` and `after-health-curl.json`. These checks do not establish authenticated production workflow acceptance or independent incident closure.

Before any bulk run exists, code/assets can be restored with:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/bulk-billing-20261126-d498fa/deploy.php rollback
```

The helper refuses later source/configuration changes or populated run tracking. If runs exist, retain processing compatibility and use a reviewed fix-forward procedure. Retain the additive migration/tables and all obligations. Never restore an older database over live financial records, delete tracking to force rollback, purge queues or remove upload containment.
