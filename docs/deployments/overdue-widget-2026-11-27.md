# Admin dashboard overdue widget fix

Deployed by SSH on 27 November 2026, Asia/Manila. The Most overdue accounts widget now renders whole, non-negative overdue days without the integer-return exception. This is a one-file display fix; SEC-01 and other readiness findings remain unresolved.

## Cause and change

Production logs identified `Return value must be of type int, float returned` in the widget's overdue-days callback. The installed date library returns a floating-point difference, while the callback declares an integer result. Rendering an overdue row therefore failed during dashboard or lazy widget loading.

The callback now explicitly casts the signed calendar-day difference to an integer and clamps negative values to zero. It retains the application timezone, Overdue filter, oldest-first ordering, ten-record limit and existing layout. It does not recalculate penalties, alter obligation status, change balances, or suppress the shared error alert.

## Verification

- The actual Livewire widget reproduced the original exception before the fix. Expected failing evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-overdue-before.xml`.
- Focused widget, dashboard layout/navigation, dues workflow and payment-management regressions passed: **38 tests, 530 assertions, zero errors, failures or skips**. Evidence: `C:\Users\bargo\AppData\Local\Temp\hoa-overdue-after.xml`.
- Coverage includes one/multiple days, month/year boundaries, leap day, today/future dates, integer type, empty data, filtering/order/limit, refresh and unchanged synthetic obligation/payment/audit data.
- Final Chromium desktop and mobile workflows both passed, exercising authenticated dashboard lazy loading, three synthetic overdue rows and page refresh without server-error alerts. Evidence and screenshots: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-Dsj1lT`.
- The first browser run is retained under `hoa-alert-browser-interface-2wuEMY`. Desktop passed; mobile encountered `net::ERR_NETWORK_CHANGED` on a localhost Livewire request and displayed connection-interruption feedback. The unchanged test and application then passed both cases in the final run; the failed run is not passing evidence.
- Targeted Pint, JavaScript syntax and whitespace checks passed. The staged file also passed production PHP syntax checking. No migration or asset build was required.

These are focused diagnostics, not a full-system or independently recovered-infrastructure acceptance run. Firefox/WebKit were not exercised. Production authenticated dashboard rendering remains unverified because no existing authorized session was supplied; guest redirects are not functional acceptance of a signed-in dashboard.

## SSH rollout and evidence

Production matched the reviewed predecessor SHA-256 `4f5fdb4a2dfe368a94c6da1c64cc03a2fe09f45c54383b7029a86a6bcfc3c94f`. Only `app/Filament/Widgets/OverdueAccounts.php` was installed. Final installed SHA-256: `f5849e4511e3bbc19f019f8ce91f4e4bcf3e75d241a945f885c2828651f8f4bb`.

Private backups are at `/home/u130796816/.hoa-private/backups/overdue-widget-20261127`:

- `before.php`: original widget source.
- `before.env` and `before-config.php`: necessary configuration backups.
- `before-database.sql.gz`: transaction-consistent database backup, SHA-256 `47922568554af9663ad452e025bc0ac99f43fa47abc8a88c2b0d94b4ae6d1173`.
- `deploy-result.json`: sanitized activation result.

The deployment held notification-worker locks, used brief maintenance mode, atomically installed the file, refreshed compiled views and restored site access. Source checksum verification passed. Protected configuration, asset manifest and checked complaint/payment/obligation/request/certificate/audit records were unchanged; all **128 queued jobs** were preserved. No production test records, financial edits, queue processing or real notifications were initiated.

All **10 read-only HTTP checks** passed: public home/health/login, expected guest portal redirects and both temporary-upload URL variants returning 403. The initial health script expected 200 for `/admin/login`; source inspection and a bounded response check confirmed its existing 302 redirect to `/login`. Only that health expectation was corrected. Local deployment and health evidence is under `C:\Users\bargo\AppData\Local\Temp\hoa-overdue-widget-20261127`.

Backup archive integrity was checked; a full database restoration rehearsal was not performed. Existing upload containment and security closure flags were preserved. This scoped deployment does not establish host trust or security clearance.

## Rollback

If a regression requires rollback, run `/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/overdue-widget-20261127/deploy.php rollback`. The helper refuses unexpected widget checksums, checks the private source backup, acquires notification-worker locks, restores only the widget and refreshes views. It retains configuration and the current database. Do not restore the database backup over live records, purge queues, or remove upload containment. Restoring the predecessor also restores its known overdue-widget exception.
