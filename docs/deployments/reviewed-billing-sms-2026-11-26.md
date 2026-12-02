# Annual Dues and reviewed billing SMS

Implemented, diagnostically verified and deployed by SSH on 26 November 2026. Billing notice SMS remains **off**. SEC-01 and the other readiness findings remain unresolved; this scoped rollout does not provide security clearance.

## Workflow and scope

Annual Dues has Residents & Balances and Billing Runs tabs. The resident table, year filter, View dues modal, property billing rules, and separate billing confirmation remain. Admin reviews billing SMS separately after a run is Completed or Paused. Staff can continue billing but cannot review recipients or confirm SMS.

SMS Notifications has Delivery History and Device & Limits tabs, configuration/device/usage/queue/attention cards, readable device labels, Philippine timestamps and heartbeat age. Enabled is not an online or delivery claim. Settings, the independently confirmed test-message action, and read-only device checks remain separate.

The new Billing notice SMS setting defaults to off. Admin must also have active-account, dues, payment and settings permissions. Only successful Created items with eligible current liable accounts and unpaid, non-cancelled, resolved obligations qualify. Current-number verification, transactional consent and suppression checks remain mandatory; another owner or tenant is not substituted.

Recipient review initially selects nobody. Select all eligible includes every page. The review shows exclusions, masked numbers, exact localized messages, selected-recipient totals and estimated segments. A separate confirmation freezes the selected scope. The fixed message states original new charges and billing periods, not an overdue claim or current balance; residents use the portal for updated balances and due dates.

## Tracking and delivery controls

The additive migration creates dispatch, encrypted recipient-snapshot and obligation-coverage tables, with unique coverage per obligation. Existing bills and payments are never changed by SMS transactions. When a paused billing run later creates more monthly bills, only uncovered new bills qualify for another initial notice. A queued notice keeps its own original covered-bill scope.

Confirmation rechecks scope and current eligibility under transaction locks. Later changes cause skipping rather than recipient/message substitution. A device check must be at most sixty seconds old, enabled, and have a valid non-future heartbeat within twice its interval. The review can refresh that read-only check without discarding selection. The delivery handler rechecks readiness and recipient/event eligibility.

Confirmed notices enter the existing encrypted SMS ledger in chunks of at most twenty properties. Continuation uses the SMS-only maintenance path and existing SMS queue. Default/email queues and the certificate-mail activation boundary are unchanged. Existing sending hours, daily segments, per-phone limits, opt-out synchronization and provider-failure handling apply. Unsent notices cannot be submitted after their twenty-four-hour expiry. Failed or Uncertain results have no new resend control.

Content retention removes sensitive recipient snapshots while preserving obligation coverage. Audit entries contain actor/scope identifiers and counts, not raw phone numbers or message bodies.

## Verification evidence

All automated recipients, accounts, properties and bills are disposable. HTTP and notification fakes prevent real delivery. Native tests use a fresh loopback-only MySQL 8.4.9 instance, not MariaDB or production. These are diagnostics from the unrecovered workstation, not trusted SEC-01 release acceptance.

Final results, tied to HEAD `073635838556475de811aa38cb1fb9dffc8d18a2` plus the reviewed worktree:

| Check | Actual result | Private evidence directory |
| --- | --- | --- |
| Focused SQLite regressions, `node scripts/run-native-audit.mjs --billing-sms` | 142 tests, 657 assertions; zero failures, errors or skips; exit 0 | `hoa-native-audit-ko9a2J` |
| Native MySQL 8.4.9, `node scripts/run-native-audit.mjs --billing-sms-native` | 39 tests, 150 assertions; zero failures, errors or skips; exit 0; private instance shut down | `hoa-native-audit-F4P1KY` |
| Chromium, `node scripts/run-interface-browser-checks.mjs --billing-sms` | Three workflows passed: Admin EN/light desktop, Admin FIL/dark mobile, Staff mobile; exit 0 | `hoa-alert-browser-interface-73c5gp` |
| Targeted Pint, runner guards, JS syntax and whitespace | Passed; four runner-guard tests passed | Local verification logs |
| Production build | Passed; two existing hero-image resolution warnings; both deployed image URLs returned 200 | Local build output and HTTP evidence |

Evidence directories are below `C:\Users\bargo\AppData\Local\Temp`. Both final PHP runs recorded identical before/after candidate SHA-256 `97afc33044e976e16dcc1693ab538990bbb965d3a92b2cf29c0b38be65944ab0`. Earlier failed and source-changed runs remain preserved and do not substitute for these final runs. These include the failed shared-number consent fixture and native settings fixture. Phone changes correctly invalidate both verification and consent; synthetic shared-number tests explicitly restore both.

Browser checks identified and corrected two implementation issues: intrinsic table width stretched the mobile workspace, and table-free tabs lacked Filament action-dialog hosts. The latter affected SMS confirmation and settings/test forms on the Device tab; each table-free tab now renders its own dialog host. Final browser reruns passed after these fixes. Earlier browser failures and timing failures are retained. Final desktop/mobile screenshots were reviewed; the Filipino device page has readable contrast and no page-wide overflow.

Limitations: Firefox and WebKit were not run. Keyboard checkbox focus/Space was exercised, not an exhaustive keyboard journey. The entire system suite, production authenticated workflows, inbox/SMS delivery, full backup-restoration rehearsal and production load acceptance were not tested by this rollout. Browser-local response delays are not production performance evidence. Backup checksum/gzip integrity is not a restoration rehearsal.

## Production rollout

Reviewed scope was nineteen source, view, stylesheet, translation and migration files plus matching build artifacts: thirty installed files total. Unrelated recovery work and prior application changes were excluded. Production predecessors were compared, production-specific translations preserved, and staged production PHP syntax checked. Migration `2026_11_26_000002_create_billing_sms_dispatches` is recorded in batch 23.

Completed private backups and activation record: `/home/u130796816/.hoa-private/backups/billing-sms-20261126-f59d2a-retry1` (owner-private parent). Source/assets are under `before/`, necessary configuration under `before-config/`, and database under `before-database.sql.gz`. Database backup SHA-256: `fe7e981daafe9241d329607381080235ae6f0f1633de52053aa8eda698c3a644`. The original attempt directory `billing-sms-20261126-f59d2a` is retained as evidence. Local deployment evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-billing-sms-20261126`. No credentials or resident documents belong in this repository.

The first deployment attempt stopped before application changes because its table-hash helper assumed every table had an `id` column. It restored site access. A read-only diagnosis identified the primary-key mismatch; the helper now uses each table's actual primary key. A retry also refused an incorrectly staged payload before writes; the archive was extracted into the required private `payload/` directory. These deployment-only fixes did not alter the verified application candidate.

The successful retry took fresh private source/assets/configuration and transaction-consistent database backups, held the existing notification-worker locks, used maintenance mode, applied the additive migration, installed assets before the manifest, refreshed compiled views and restored site access. Final evidence:

- All thirty installed checksums matched; manifest SHA-256 `91e5f662d78bd9186824497e5bbd0d26df671dd874088ce840bff40ae0758433`.
- Fourteen business-table inventories were unchanged during activation; existing settings, protected configuration and all 127 default jobs were unchanged. A subsequent read-only check found zero changed baseline jobs.
- All three new tracking tables contain zero rows; `sms_billing_enabled` is 0.
- All 35 read-only HTTP checks passed: public page/health/assets returned 200, guest portal requests redirected to authentication, and both temporary-upload URL variants returned 403. These redirects do not establish authenticated functional acceptance.
- No production bills or snapshots were created, no SMS dispatch was confirmed, no queues were replayed or consumed, and no test notifications were sent.

Local `activated.json` and `after-health-curl.json` retain the sanitized deployment and HTTP results. Existing certificate-mail configuration and upload containment were preserved.

## Rollback

Disable Billing notice SMS before rollback and allow active sends to finish. If any dispatch or queued billing notice exists, retain compatible producer/delivery code and tracking and use a reviewed fix-forward or staged compatibility rollback. Never discard obligation coverage or populate a fresh queue to simulate recovery.

If tracking is unused, the private helper can restore the affected source/assets and compiled views after checking that no later source changes would be overwritten. Retain the additive schema and new hashed assets. Preserve the current database, obligations, receipts, notification queues, configuration and upload containment; never restore an older database over live records.

After disabling the feature and verifying unused tracking, the reviewed rollback entry point is `/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/billing-sms-20261126-f59d2a-retry1/deploy.php rollback`. The helper refuses populated dispatch tracking or later source differences. This is an operator procedure, not an automatic recovery action.
