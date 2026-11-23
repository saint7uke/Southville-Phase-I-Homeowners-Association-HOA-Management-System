# Isolated certificate pickup email worker

Deployed over SSH to southvillehoams.com on 20 November 2026 (Asia/Manila).

## Behavior and activation

- New pickup-email intents use the database queue `certificate-mail` and a unique job keyed by email-delivery ID (900-second lock). Existing generic workflow-email routing and the SMS worker are unchanged.
- The dedicated job reuses the existing email handler and eligibility checks, with one attempt and a 60-second timeout. It rejects other delivery types, channels, pre-activation IDs, and non-Queued ledger states.
- `CERTIFICATE_PICKUP_MAIL_AFTER_ID=46` was recorded once at 00:16:46 +08:00. Only pickup deliveries above ID 46 qualify. Missing/invalid configuration disables dispatch and the worker. Preserve this same value across later deployments; never recalculate it on a cron run.
- `hoa:work-certificate-pickup-mail` recovers at most 100 qualifying Queued intents and processes only `certificate-mail`, stopping when empty or after 100 jobs / 45 seconds between jobs. It uses a separate cache lock and requires retry_after to exceed the job timeout.
- Only qualifying Sending intents interrupted for over 15 minutes become Uncertain. Failed/Uncertain deliveries are not automatically retried. No broad recovery command, default worker, global scheduler, queue purge, or migration was run.
- A uniqueness lock acquired during a queue outage may delay redispatch by up to 15 minutes. The durable Queued intent remains recoverable. SMTP Accepted is not proof of inbox receipt.

## Hostinger cron activation - confirmed

Private wrapper, mode 0700:

`/home/u130796816/.hoa-deploy/run-certificate-mail-worker.sh`

The account owner added a separate Custom cron in hPanel with all five schedule fields set to `*` (every minute):

```sh
/bin/sh /home/u130796816/.hoa-deploy/run-certificate-mail-worker.sh
```

The wrapper uses the verified PHP 8.3 CLI and an OS process lock. It overwrites a private last-run log only after obtaining the lock:

`/home/u130796816/.hoa-deploy/certificate-mail-last-run.log`

SSH cannot manage this account's hPanel schedules. After the account owner confirmed saving the entry, read-only inspection at 00:25:18 +08:00 on 20 November 2026 observed a subsequent run from 00:25:01 to 00:25:03 +08:00 with exit code 0. This was later than the manual verification run (00:17:17 to 00:17:19 +08:00); no manual worker invocation was made during this confirmation. **Automatic scheduling is confirmed.** The queue was empty, so this verifies worker execution, not SMTP/inbox delivery.

Read-only activation check:

```sh
cd /home/u130796816/domains/southvillehoams.com/public_html
/opt/alt/php83/usr/bin/php artisan hoa:work-certificate-pickup-mail --check --no-ansi
```

## Verification

- 117 focused tests passed, 497 assertions, no failures/errors/skips. Includes real isolated database-queue consumption with fake notifications, 100-job limit, queue/time-option assertions, disabled/invalid activation, cutoff exclusion, after-commit/rollback, uniqueness, recovery, recipient/certificate eligibility, interruption, SMTP failure, and default/SMS isolation.
- PHP formatting and whitespace checks passed; production PHP lint passed for all five deployed PHP files.
- Compared WorkflowMail directly against production: only the isolated routing change was deployed, preserving earlier unrelated changes. No asset build was required; manifest SHA-256 remains `3217a8e21a830b7bfe2b7c41bf5a7c9d50041786497aa1183ee85eb3a381b06b`.
- All five deployed source hashes and the private wrapper hash matched the reviewed package. Only the approved new environment key changed; configuration cache was rebuilt.
- The original 115 default jobs matched their baseline IDs and full-row SHA-256 hashes after deployment and the empty worker run. No default jobs were consumed or requeued. The SMS wrapper checksum remained unchanged.
- Production worker completed an empty run with exit 0; eligible pickup intents and pickup queue jobs were both zero. A second invocation while its OS lock was held left the last-run log unchanged, confirming overlap prevention.
- After cron activation, the 00:25 scheduled run completed with exit 0. Source/wrapper checksums and activation configuration remained correct; all 115 baseline default jobs were unchanged, and no qualifying pickup deliveries or jobs existed.
- Homepage and /up returned HTTP 200; unauthenticated Admin Certificates returned HTTP 302 to login. Production CLI has pcntl timeout support.
- No production test message, certificate action, snapshot, or resident-record edit was performed. Actual SMTP/inbox delivery remains unverified until a legitimate future event occurs.

## Private backups

Directory, mode 0700:

`/home/u130796816/.hoa-private/backups/certificate-mail-20261120-0135f8dd`

- `predeploy-source-config.tar.gz`: original WorkflowMail, .env, and cached configuration; SHA-256 `c72ce2a34e975811a07e4e84c651fb488c6f8562d08f6977630acd4cdb716e4c`.
- `predeploy-database.sql.gz`: consistent private database dump, gzip integrity checked, 173,068 bytes; SHA-256 `5ca2f40fd350c71dbc32d53e834591c607869d3ca3c81ba383d6e2d96f1f5160`.
- `baseline-default-jobs.json`: job IDs and hashes only, no payloads; `activation.json`: immutable rollout cutoff; `metadata.json`: reviewed deployment hashes; `reviewed-release.tar.gz`: exact reviewed source/wrapper; `stage/`: deployed package.
- `deploy-pickup-mail.php verify` checks source/wrapper/configuration hashes and the unchanged baseline jobs without sending messages. Backups and configuration are private; do not copy their contents into public logs.

Local verification artifacts and JUnit results:

`C:/Users/bargo/AppData/Local/Temp/hoa-certificate-mail-0135f8ddabca40c3b69b11808d685169`

## Pause and rollback

1. Disable/remove only the new hPanel cron entry. Allow any already-running send to finish (normally under 60 seconds); do not kill an in-flight SMTP send as a routine rollback step.
2. Remove or blank only CERTIFICATE_PICKUP_MAIL_AFTER_ID, then rebuild configuration cache. Record and retain its original value 46 for a later resume. Do not reset the cutoff or start default/global workers.
3. Restore only the prior WorkflowMail from the source archive if reverting routing. Preserve the new job, queue service, configuration file, and command so existing serialized pickup jobs stay interpretable and fail closed while disabled. Do not blindly overwrite .env or the cached configuration with an old archive over later unrelated settings.
4. Recheck HTTP health, source hashes, the baseline jobs, and the unchanged SMS wrapper. Retain queued records and the private backup; never purge queues or restore the database over live data.

Resume by restoring the same boundary 46, rebuilding configuration cache, and re-enabling the dedicated cron. This resumes eligible post-activation Queued intents, but does not automatically replay Failed/Uncertain sends.
