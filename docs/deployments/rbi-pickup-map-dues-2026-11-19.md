# RBI PDF, pickup notices, office map, and Annual Dues rollout

Deployed over SSH to southvillehoams.com on 19 November 2026, Asia/Manila.

## Changes

- Fixed the Form B HTTP 500 identified in production logs: a null suffix was passed to a strict string parameter. Nullable PDF name components now render as blanks. The original supplied template and continuation pages remain intact.
- Added a direct Admin Form B PDF action to the resident roster, clarified current-record Form A/B exports, and retained reviewed Form C snapshots and their restricted PDF export. Fixed the Form B linked-name search to query stored name components rather than the computed users.full_name accessor.
- Added the address-based Google Maps embed and directions link under Contact and Office. The supplied office address drives the map search; precise office coordinates were not supplied.
- Added tracked pickup email and SMS intents on the first ready-for-pickup transition. Channel settings, recipient eligibility, verified transactional SMS consent, suppression, expiry/revocation/collection rechecks, duplicate prevention, and existing transport failure handling remain enforced. Added the certificate SMS setting and English/Filipino copy.
- Converted the Admin/Staff View dues action into a read-only modal using the existing annual summary service. Added the collection indicator to the resident certificate table.

## Verification

- Focused regression suite: 100 tests, 885 assertions, zero failures/errors; 97 passed and 3 skipped. The skips require the licensed Arial font for original Cohabitation certificate rendering.
- Earlier broad regression run found three existing concern-modal tests that expect the previously removed viewConcern action. Those unrelated tests remain unchanged; the affected RBI, dues, certificate, and notification checks passed after test updates.
- Four isolated Chromium checks passed at desktop/mobile widths, including Admin/Staff access, Form B HTTP PDF output, Form C snapshot blocking, light/dark dues modal, keyboard focus/close, localized map labels, and no page-wide overflow. Repeated against the matching production-based asset bundle.
- Production builds passed, with the existing runtime-resolved hero-image path warnings. PHP formatting and whitespace checks passed.
- Form B was rendered with a synthetic nullable-name profile and both pages visually inspected.
- Compared affected source with production before deployment. Production-only translation keys and frontend source were preserved by building from a private production-source staging tree and merging only the approved translation additions. No unrelated dirty-worktree source was deployed.
- Applied only 2026_11_19_000002_add_certificate_pickup_sms_setting; refreshed compiled views. All 46 deployed source/assets/manifest checksums matched; all 25 compiled assets also matched over HTTPS.
- Live homepage and /up returned 200. Protected Admin pages and Form B redirected unauthenticated requests to login. The production renderer generated a valid two-page PDF for existing member 1 (162,428 bytes), without exporting personal data to this report or creating an export audit/snapshot.
- Live Contact section loaded the Google map, with zero page script errors and no desktop overflow. Production write workflows were exercised only in the isolated local tests.
- No production request, resident, certificate, snapshot, queue, or consent record was edited for verification; no test message was sent. Existing runtime settings and cron wrappers were preserved. The migration adds a default-enabled certificate SMS type under the existing master switch.

## Delivery runtime limitation

SMTP, certificate email notices, the SMS master switch/gateway, and the new certificate SMS setting are enabled. The existing private SMS worker wrapper consumes only sms-otp and sms and remains unchanged; ongoing SMS housekeeping was visible.

Email intents use the existing default queue. Read-only inspection found 115 default-queue jobs, the oldest from 1 November 2026, no recorded EmailDelivery acceptance, and no default worker running at the observed moment. Earlier deployment notes explicitly left default/email processing disabled. The crontab command is unavailable on this Hostinger SSH account (exit 127), so hPanel schedules cannot be enumerated through it.

The pickup code queues email correctly, but this release does not establish SMTP inbox delivery. Activating email processing requires a separate operational decision that accounts for the existing backlog; do not run a default queue worker merely as a verification step. SMS consent and gateway processing also do not guarantee handset receipt.

## Private backups and rollout artifacts

Server directory (mode 0700):

`/home/u130796816/.hoa-private/backups/rbi-pickup-dues-20261119-2335`

- predeploy-source-assets.tar.gz: original affected source and complete build directory, mode 0600; SHA-256 21462a1051de10d3d7fa0aec0797d111bcf4fa46ea95e97d7973697e7965014e.
- predeploy-database.sql.gz: private consistent database dump, mode 0600; gzip integrity verified; SHA-256 e79ee56b8211fd5ce329054088dec46023e3482e62ab960b8a6ebb3ff98da402.
- reviewed-release.tar.gz: reviewed source and matching assets; SHA-256 9a30da472a346a22e5c372ea81cdeeb1a7fbcd22bc98896585e2f45c4286beca.
- metadata.json: expected pre-deploy source hashes and all deployed hashes.
- stage/: the exact reviewed files and assets; install-rbi-pickup-deploy.php applies verified files with assets before the manifest and installs the notification trigger after its support classes.

Deployed manifest SHA-256:

`3217a8e21a830b7bfe2b7c41bf5a7c9d50041786497aa1183ee85eb3a381b06b`

Local private review directory:

`C:/Users/bargo/AppData/Local/Temp/hoa-rbi-pickup-review-0ac6f17439064a48b902ddc58021c2b4`

## Rollback

1. Restore the original affected source and build from predeploy-source-assets.tar.gz into /home/u130796816/domains/southvillehoams.com/public_html. Keep the new nullable-name Form B fix if reversing only the UI additions.
2. Preserve delivery compatibility for any pickup messages queued since deployment: retain the new CertificateReadyForPickup class and the staged WorkflowMail, SmsEligibility, WorkflowSms, SmsText, and SystemSetting classes. Restoring the old observer stops creating new pickup intents; retaining these support classes lets existing messages remain interpretable. Do not purge or replay queues.
3. Leave the additive SMS setting column and migration in place during an ordinary code rollback. Do not restore the database over live data. A schema rollback is unnecessary and should only be considered separately after confirming the setting is safely unused.
4. Run php artisan view:clear and php artisan view:cache, then repeat read-only health and checksum checks. Hashed assets no longer referenced by the restored manifest can remain on disk.
