# Recovery verification — 22 November 2026

Technical checks requested by the owner. This is a partial verification record, not independent security closure. The initial inspections did not change production; subsequent owner-directed deployment exceptions are recorded separately below and do not establish that release gates passed.

## Backup integrity

Read local Downloads files using Python standard-library hashing, ZIP CRC verification and gzip decompression. No archived application code was executed and no files were extracted.

| File | Bytes | Result | SHA-256 |
| --- | ---: | --- | --- |
| public_html.zip | 4,408,956,149 | All 58,554 entries passed CRC verification; declared uncompressed size 4,393,935,247 bytes | a68facdb53d7c380caee1ac3b611b3eb0caa463d95ff38feee8ba873040d9063 |
| u130796816_hoa_system.sql | 1,645,220 | SHA-256 recorded; no database import performed | bd9a38449f3d391dd03a68ac32d9da2c508d805027fe00c84cdc1a4c0ed093af |
| u130796816_hoa_system.20261118230704.sql.gz | 163,154 | Full gzip read passed | 657b1e378faf573492015f4912f81d6b566ec172a62e62fe1166b8d79fdc81a6 |

These hashes provide a reference for later transfer checks, not proof of trustworthy source contents. Off-device copies, database import, record reconciliation, document retrieval and encrypted-data recovery remain unverified. Earlier inspection dated the plain SQL export to 21 November and the compressed export to 18 November; neither is asserted to be a current production snapshot.

## Production observations

Authenticated SSH inspection used the existing known host and noninteractive authentication. The certificate worker was invoked only with `--check`; no worker or scheduler was started.

- Homepage and `/up` HEAD requests returned HTTP 200.
- Certificate pickup check: queue `certificate-mail`, activation boundary above delivery ID 46, zero eligible queued intents.
- Certificate worker last-run log modification time reported by the server: `2026-11-21 17:00:03.378178553 +0000`. File modification time alone does not establish successful execution or message delivery; log contents were not inspected.
- Root `.htaccess` SHA-256: `48debc7b48a1510aeda96e7479d8c1938c7a67b809bf2f6d85f7d589ff547b76`.
- `public/.htaccess` SHA-256: `96c19a7f2a109fdb0983dd50ec2e594a6ae863d6930426cb409dacc4ffb59605`.
- Both rewrite hashes match the recorded temporary-upload containment. No sensitive upload URL or file content was requested.

The preceding live release check returned `ready: false`: default private storage failed, and queue worker, scheduler, backup restoration, mail delivery, private storage and security closure attestations were false. This inspection does not turn those checks into passing results.

## Storage review

Local source explicitly uses the local disk for several private document flows and the public disk for announcement images. Local Livewire configuration pins temporary uploads to the local disk. These are local source observations, not proof that production has the same configuration or that all historical uploads are private. A production storage change needs compatibility and access verification before activation.

## Remaining evidence

- Off-device transfer verified against the checksums above.
- Disposable database/application restore with outbound delivery disabled, plus record, document and encrypted-data verification.
- General worker and scheduler execution evidence; a dedicated certificate queue check is insufficient.
- Controlled inbox-delivery evidence. No test notification was sent.
- Production private-storage compatibility and access tests.
- Actual security recovery, credential disposition and independent approval in a completed closure record.

The owner stated that all requirements were available, but no completed verification record or sign-off reference has yet been supplied. The blank closure template was not signed or altered. Do not infer completion from this report or set operational attestations solely from backup integrity checks.

## Local storage readiness repair

The previous `private_default_storage` predicate checked only that the disk name was not `public` and its `serve` setting was false. An undefined disk defaulted to `serve=false`; a local disk with a public root or visibility could also pass. The revised check validates disk existence, supported driver, serving, file/directory visibility and the local root's relationship to the web root, public disk and declared links. It evaluates the default disk, local documents and Livewire temporary uploads separately.

`storage_configuration` exposes only boolean diagnostic results. Checks resolve existing ancestors without reading documents or creating storage directories. Remote bucket policies and undeclared web-server aliases still need operational verification. Private file/directory visibility is explicit in the local source configuration; announcement media remains public on its existing disk. No production setting, cache, upload, link, record, queue, application key or release attestation was changed in this repair.

The recorded production failure cannot yet be attributed to a specific environment value or stale configuration cache. Reviewed source defaults are not evidence that production is configured identically. Use the [operations procedure](../OPERATIONS.md#private-storage-release-diagnostics) for compatibility checks and a separately reviewed recovery cutover; do not simply set `HOA_PRIVATE_STORAGE_VERIFIED` or the incident flag.

Initial isolated diagnostic run `hoa-native-audit-iDgufE` passed **58 tests / 345 assertions**, zero errors/failures/skips, exit 0. Before/after candidate SHA-256 matched `e22872e6e3de7b5b9cbb8b1f753990d259e131cdd5f27899d6160e1f5dcff4a8`; base revision was `3965cdcdce686e1e5fef2fdb7e88c47fbe1e7ccd` with preserved pre-existing worktree changes. The subsequent candidate adds diagnostic-redaction, read-only, remote-default and temporary-disk checks plus broader privacy regressions; its results must be recorded separately.

The tooling suite passed **43 tests**, zero failures/skips. Pint checks passed on the modified PHP files. No frontend assets or schema changed, so no asset build or migration is needed for this repair. These are local diagnostics on the unrecovered workstation, not independent clearance or full-system acceptance.

Final expanded run `hoa-native-audit-kTcoH8` passed **106 tests / 635 assertions**, zero errors/failures/skips, exit 0, 1m51.522s, 132 MB. Before/after candidate SHA-256 matched `7714c01dbd16c0280e48127fd738e9b7a894479f3325d32ed75ddfb4ed41db3e`. The runner retained sanitized logs, JUnit and source manifests beneath the private temporary run directory. Coverage includes readiness rejection/diagnostics, temporary-upload privacy, case attachments, verification-document authorization, homeowner profile updates, public landing-page media, RBI snapshots/review labels, notification commit boundaries and the other focused regressions named in the runner. It does not replace the outstanding trusted-environment native-MySQL/browser/restore/operational acceptance.

No production connection was made during this local repair. The known malicious source removal, archive integrity checks, local storage hardening and these passing diagnostics do not close SEC-01. Independent host/credential recovery, an actual protected production-data restore, verified private-storage compatibility and the remaining operational attestations are still required before an application release.

## Subsequent owner directed deployment

Later on 22 November, the owner explicitly directed deployment despite the gates. The three reviewed storage-readiness files were deployed with private source/cache backups and checksum verification; no closure signature or attestation was changed. This is a specific owner-directed exception, not a passing release decision. The [deployment record](../deployments/storage-readiness-2026-11-22.md) contains scope, verification and rollback details.

The deployed check returned `ready=false`: private document and temporary-upload configuration passed, while the default disk remained public and operational/security attestations remained false. Public page and health checks passed; guest Admin routes redirected to authentication. The existing local evidence directory failed its private-access check and was not used or altered; a newly restricted staging directory was used instead. SEC-01 and independent recovery requirements remain unresolved.

## Subsequent application and dependency deployment

At the owner's further direction, included the approved dependency upgrades after additional testing and deployed the remaining reviewed UI changes. The [application and dependency deployment record](../deployments/remaining-ui-dependencies-2026-11-22.md) preserves exact scope, backups, checksums, exclusions and guarded rollback. No SEC-01 signature or recovery attestation was asserted, and the readiness command was not weakened; deployment proceeded as a documented owner exception.

Fresh complete native MySQL 8.4.9 testing ran 1,064 cases: 1,063 passed, one Windows-inapplicable POSIX permission skip, 11,643 assertions and zero failures/errors/risky tests. SQLite ran the same 1,064 cases: 1,045 passed, 19 skips and 11,534 assertions; all 18 MySQL-only skips actually passed on native MySQL. The POSIX case remains unverified on an enforcing non-root Linux runner. Both source fingerprints matched `8f9dd24e308308f3a200338b0ef95c5b0b9a86f4a276ca3e2250868abf3a3b7d` before/after. Tooling passed 43 cases, the asset build passed, and 24 synthetic landing-browser cases passed. Targeted formatting passed, but full-project Pint still flags 11 unchanged, out-of-payload files.

Installed source/assets and all 140 runtime package versions/checksums passed verification. All 115 baseline default jobs remained unchanged. Thirty-three read-only HTTP checks passed and the public page references the new landing bundle. No migration, production snapshot/issuance, queue replay or test notification was performed. These HTTP checks are not authenticated production CRUD acceptance. The release check remains `ready=false`; public default storage, operational verification and independent SEC-01 recovery remain outstanding.

## Formatting cleanup on 23 November 2026

At the owner's direction, corrected and deployed the eleven outstanding formatting failures. Maintained PHP source passes Pint; all eleven files pass local and production PHP syntax checks. A fresh isolated SQLite run passed 1,045 of 1,064 cases with 19 explicitly disclosed skips, 11,534 assertions and zero failures/errors/risky tests. Native MySQL was not rerun for this import-only candidate. Generated package/provider caches failed an earlier overly broad style-check invocation and were left untouched.

The [formatting deployment record](../deployments/formatting-cleanup-2026-11-23.md) contains private backups, checksums, health results and guarded rollback. All eleven installed hashes and protected configuration/access-rule hashes passed verification. Seven before/after HTTP checks passed. SEC-01 remains open and `hoa:release-check` still returns `ready=false`; no closure signatures or readiness flags were changed. No production business records, queues or notifications were modified.
