# Operations and Recovery

## Daily operation

- Keep Apache/PHP, MySQL, one queue worker, and the Laravel scheduler running.
- Review failed jobs, application errors, disk usage, and the age of the most recent backup.
- Review `php artisan queue:failed` and retry only after the underlying transport issue is corrected. Use `php artisan queue:retry <job-id>` for a reviewed job; never use bulk retry while the SMTP outage remains active.
- Check the oldest row in the `jobs` table when mail appears delayed. On shared hosting, confirm the one-minute bounded worker cron is running and not overlapping.
- The scheduler generates monthly obligations on day 1, marks overdue obligations daily, evaluates delinquent accounts after the overdue sweep, and removes expired private report files while retaining their metadata.
- Admins can temporarily disable Staff or Homeowner access in System Settings. Admin access remains available for recovery.

## Monitoring thresholds

Alert the system owner when `/up` fails twice, any failed job appears, the oldest queued job exceeds five minutes, disk usage exceeds 80%, error rate rises above baseline, a TLS certificate has fewer than 14 days remaining, or the newest backup is older than 26 hours. `/up` is a readiness check: it returns success only when Laravel boots and the configured database accepts a read query. Never place passwords, uploaded documents, or raw personal data in monitoring messages.

Mail logs and incident reports may include only an exception class, a stable failure category, job identifier, and timestamps. Never record SMTP credentials, recipient addresses, message bodies, password-reset tokens, or reset URLs. Set `HOA_QUEUE_WORKER_VERIFIED=true` and `HOA_MAIL_DELIVERY_VERIFIED=true` only after retaining dated evidence that the worker drains jobs and controlled messages reach the designated mailbox.

## Backups

Back up both the MySQL database and the complete `storage/app` tree, including private resident documents and public announcement media. Encrypt the archive and copy it off-site. Retain seven daily, four weekly, and six monthly copies unless the HOA adopts a stricter retention policy.

Example MySQL database backup from an administrator terminal:

```powershell
& "F:\Xampp 8\mysql\bin\mysqldump.exe" --single-transaction --routines --triggers -u root -p hoa_system > hoa_system.sql
```

Store the resulting dump and a storage archive outside the web root. The redirection example is an operator command, not an application task.

## Restore drill

During SEC-01 recovery, use a recovered, trusted environment for production data. A backup CRC/hash check alone is not a restore drill. Local synthetic diagnostics on the unrecovered workstation do not satisfy the release attestation.

1. Create an isolated empty recovery database; never test a restore over production.
2. Import the selected database dump and restore uploaded files to an isolated application copy.
3. Use a loopback-only application URL, disable outbound email and SMS, block unexpected outbound network access, and keep workers and scheduler stopped. Use a private mail sink or fake transport; do not rely on changing only the mailer while SMS remains configured. Do not copy production provider credentials into the test runtime.
4. Run `php artisan migrate:status`, sign in with a controlled admin account, open representative homeowner/payment/case records, and verify one private file and certificate.
5. Compare record counts, financial totals, document checksums, encrypted-data readability, SMS consent/suppression relationships and queue state privately. Do not replay queued deliveries, reset resident passwords, change the application key or create test transactions in restored real records.
6. Record elapsed time, missing data, backup timestamp and the exact recovered candidate. Perform this drill at least quarterly. Keep old failed results and gaps alongside any successful rerun.

Target recovery objectives for the capstone deployment are RPO 24 hours and RTO 4 hours. Revisit them if the HOA begins recording payments continuously throughout the day.

## Private storage release diagnostics

`php artisan hoa:release-check --json` reports configuration failures for the default disk, the local document disk and Livewire temporary uploads separately. `storage_configuration` contains boolean checks only, not paths, credentials or resident filenames. The check does not write files, move uploads, modify links, contact storage providers or establish historical confidentiality.

For reviewed recovery maintenance on a trusted environment:

- Keep the local disk rooted at `storage/app/private`, with `serve=false`, `visibility=private` and `directory_visibility=private`. Do not point it at `public/`, the public media root or a public symlink target. Keep Livewire temporary uploads explicitly on the local disk.
- Keep announcement images on their existing public disk. Do not globally make all storage public or move/delete legacy evidence to satisfy a check.
- Review the effective default disk and compiled configuration privately. A stale cache or `FILESYSTEM_DISK=public` can conflict with reviewed source defaults, but the recorded production failure alone does not identify which setting is wrong. Compare source/configuration before changing it; never set operational attestations merely to clear the command.
- Preserve private source/configuration/database/uploads backups and the existing temporary-upload URL containment. Inventory legacy document paths and verify authorized/unauthorized access in a disposable restore before a separately reviewed production cutover. Then verify compiled configuration and read-only deployed health without requesting residents' documents as public probes.

`root_not_publicly_mapped` checks the configured web root, local public disk and declared storage links, resolving existing ancestors. Undeclared server aliases, remote bucket policies, document existence, permissions, restore capability and prior disclosure still require operational verification. Remote private defaults do not exempt local documents or temporary uploads from checks.

The SEC-01 closure and deployment gates remain separate. Recovery maintenance is not authorization for a full application deployment, blind key rotation, queue replay or a production database restore.

## Incident response

For suspected account compromise: disable the affected account, revoke sessions by changing its password/status, preserve audit logs, rotate exposed credentials, and document the time window. For lost private media: stop writes, preserve the current storage tree, restore to an isolated location, compare database paths, then copy only verified missing objects.
