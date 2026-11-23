# SEC01 owner assisted recovery progress

## Status and decision

21 November 2026, Asia/Manila. **SEC-01 remains open; production application deployment is prohibited.** The owner reports that a separate Windows computer is available, no IT responder is currently available, and backups must be verified before considering a workstation reinstall. These are owner statements, not independently verified device clearance.

This phase preserves local evidence and prepares recovery. It does not rotate credentials, invalidate sessions, change the application key, access production, process queues or send notifications. Independent approval fields remain unsigned.

## Local preservation and investigation

The application-independent collector `scripts/collect-sec01-owner-evidence.mjs` creates a new directory beneath `%USERPROFILE%\.hoa-sec01-owner-evidence`, outside the repository and web root. It verifies a protected ACL granting access only to the current user and SYSTEM. Existing broad-access or linked directories are refused rather than silently repaired. ACL protection is not encryption and does not protect against a compromised current user, administrator or host.

The collector preserves current worktree files, raw Git metadata/objects, quarantined dependencies, local logs, available local runtime data, configuration and existing built assets in separate scopes. Copies retain their original bytes but use `.evidence` filename suffixes. No application bootstrap, Git command, repository hook, preserved script or quarantined dependency is executed. Symlinks/junctions are not followed. Limits and unreadable or changing files are recorded as gaps; generated dependency/runtime directories are explicitly excluded. The original files are not overwritten or deleted. Reading may affect access timestamps.

The manifest records source/copy hashes, source stability and timestamps. The verifier checks preserved bytes and can copy them to a fresh private `restore-check-*` directory and recheck hashes. This is **byte-restoration evidence only**, not a working application restore, a transaction-consistent database backup, an off-device backup, a forensic disk image or proof of host trust. File-level stability does not establish an atomic snapshot of the entire worktree.

The bounded Windows collector records startup entries, services, tasks, processes, current TCP connections, Defender-reported status and selected event metadata. Raw paths/arguments stay in the private output; console output contains only counts and diagnostic flags. Event contents and complete Windows logs are not preserved by these metadata checks. Missing channels, permissions, absent retained events and result caps remain explicit coverage gaps. Generic encoded-command matches are review candidates, not malware verdicts; this recovery tooling itself uses PowerShell.

## Key and credential dependencies

| Dependency | Recovery requirement before any cutover |
| --- | --- |
| `EmailDelivery.payload` | Preserve and test decryption of existing queued-delivery payloads without dispatching them. |
| `SmsDelivery.phone`, `body`, `context` | Preserve encrypted delivery history and idempotency; never replay the older backlog as a test. |
| `SmsVerification.phone` and verification bindings | Account for remaining ciphertext, expiring proofs and intentional invalidation without generating OTPs. |
| `PhilippineMobile::fingerprint()` | It uses HMAC with `app.key`. Inventory consent fingerprints, opt-out states, delivery identity, budget counters and rate-limit bindings together. Do not regenerate hashes blindly or erase unmatched suppression records. |
| Landlord-selection tokens, sessions and signed links | Rehearse controlled invalidation and restored authorized access; do not retain a potentially exposed previous key indefinitely as the recovery solution. |

`SmsEnrollment`, `SmsEligibility`, `SmsSynchronizer`, `WorkflowSms` and `SmsBudget` depend on these relationships. An unchanged business database plus a newly generated `APP_KEY` is not a safe recovery procedure. No re-encryption, key change or consent reset is included in this phase.

Prepare rotation in dependency order from the separate device: primary account/recovery access and MFA; GitHub/hosting accounts and sessions; SSH/deploy keys; database, SMTP and SMS integrations. Record service names, dependencies, scheduled maintenance, old-credential rejection and rollback arrangements—never secret values. No replacement credentials should be entered on the affected workstation. Worker and application configuration must be coordinated before future rotation; preserve queue rows and pickup activation boundaries.

## Steps on the separate Windows computer

1. Establish the device's trusted OS/tooling provenance before account recovery. Do not transfer browser profiles, credential stores, installed executables, dependency trees or build caches from the affected workstation as its runtime environment.
2. Prepare restricted, preferably encrypted, off-device storage. Copy the evidence manifest and preserved files as data; keep the original evidence and quarantine intact. Do not open or execute `.evidence` files. Do not publish the manifest: filenames and configuration copies can be confidential.
3. Review the collection/verifier source before using it with a trusted Node installation; no NPM dependencies are required. Create a new owner-private destination using the helper's `newOwnerRun()` function, copy the evidence contents into it without importing old ACLs, then run `node scripts/verify-sec01-owner-evidence.mjs <private-run-directory>`. Compare the manifest checksum with the recorded source reference. A checksum match establishes transfer consistency, not independent authenticity.
4. From the separate device, use authorized hosting access to preserve available backup/export files, required uploads/configuration and origin/access logs before retention removes them. Do not use the independently restricted production collector under an invented clearance reference. No production collection has been performed by this local phase.
5. Verify checksums and rehearse the production database/application restore in a private disposable environment with real delivery disabled and unexpected outbound requests blocked. Privately compare record counts, financial totals, required documents, encryption readability, consent/suppression and queue isolation. Never restore over the live database or use real residents for test submissions.

Do not run `composer setup`, `key:generate`, production migrations, cleanup/quarantine commands, queue workers or a workstation reinstall as shortcuts. Complete source/install-script review before any clean dependency installation or build. Any required rebuild remains a separate decision after backup and restoration prerequisites are met.

## Verification and remaining work

Helper tests cover traversal/absolute/stream/reserved paths, private output, overwrite refusal, symlinks/junctions, bounded collection, byte restoration, tampering, manifest validation, supplemental metadata, and command-forwarding refusal. A synthetic hook/quarantine fixture is copied without execution. Windows command-AST inspection restricts metadata collection to the listed read-only cmdlets. These tests are not host clearance.

The next recovery decision remains **Backup prerequisites incomplete; retain the current installation and evidence** until the separate-device copy and actual database/application restore are verified. Production historical access, full workstation persistence, credential exposure and independent recovery remain unresolved. Reinstalling first or signing an empty closure record would not resolve those unknowns.

## Recorded local evidence

The initial preservation run is retained privately at `C:\Users\bargo\.hoa-sec01-owner-evidence\2026-11-20T16-38-44-105Z-8904`. It preserved **13,800 files / 202,722,824 bytes**, with no recorded collection gaps and stable before/copy/after hashes for each file. All preserved bytes passed a copy-and-recheck restore exercise. The manifest SHA-256 is `128ce3de4e7449ba36a8880e474fadfcaa82bce0b2454e7f0aef9f799aca8b19`.

| Preserved scope | Files |
| --- | ---: |
| Worktree | 1,083 |
| Sensitive configuration | 8 |
| Raw Git metadata and objects | 6,169 |
| Quarantined dependencies | 6,181 |
| Existing built assets | 26 |
| Available local runtime data | 72 |
| Local application logs | 261 |

These are local file copies, not production database exports. The source manifest is file-level evidence from the initial capture; later recovery-helper/document edits are not automatically included in that capture. No original evidence or user work was deleted. All evidence remains confidential, including filenames, configuration and logs. Do not upload this directory to GitHub or the website.

The first collector command returned a nonzero shell exit because its `.ps1` Windows metadata invocation was unavailable. A separate reproducer preserved the script-file failure privately and confirmed a policy block. All execution-policy scopes were Undefined, producing Windows' default Restricted policy. The file-preservation/byte-restore results remain valid; the failed metadata step was not relabeled as successful.

The subsequent `scripts/collect-sec01-command-metadata.mjs` run used explicit individual read-only command sessions, without loading a script file or changing policy. [Microsoft documents that Restricted permits individual commands but not script files](https://learn.microsoft.com/en-us/powershell/module/microsoft.powershell.core/about/about_execution_policies?view=powershell-5.1). Its private directory is `C:\Users\bargo\.hoa-sec01-owner-evidence\2026-11-20T16-50-46-831Z-6240`; metadata SHA-256 is `f4e02b1052ab6d09f03bbbcbab4535f4e403efa2d9b251b91ce107c32ff60f4c`.

The command run completed 10 of 12 checks and returned nonzero with three explicit coverage gaps: no retained matching task-change events, the 50-event PowerShell metadata cap, and no retained matching security-log-clear events. Absence of retained matches does not establish that the underlying activity never occurred. Collected counts were 9 startup entries, 286 services, 191 scheduled tasks, 263 processes, 122 TCP records, 28 service-installation event records and 50 PowerShell event metadata records.

Defender reported its service, antivirus and real-time protection enabled; no scan or update was triggered. The checked local Git hooks directory contained 14 sample files and no active hook files; the local Git config had none of the inspected program-launch keys. No exact historical loader marker was found in the bounded command metadata. These observations are **not a malware-free verdict** and do not establish credential safety or host recovery. No personal paths, command arguments or resident data are reproduced here.

The helper/tooling run passed **43 tests**, zero failures/skips. Source screening passed with 1,092 inventoried files and no known-loader rule finding. The isolated focused PHP run `hoa-native-audit-RxqV7U` passed **46 tests / 298 assertions**, zero errors/failures/skips; this includes the unchanged production-readiness gate tests. Those results are unrecovered-workstation diagnostics, not independent acceptance. The private JUnit/report retain the candidate identity and commands.

Final same-source focused rerun: `hoa-native-audit-g3ZAF2`, **46 tests / 298 assertions**, zero errors/failures/skips, exit 0, 40.508s, 124 MB. Before/after source hashes match `0616060d2227af6ede0d4980cf7e49dde2bbb154c50a9a81e6eed1078e512e33`. The earlier focused run's matched hash was `0d9e404323908837c0b34850d5acb9536382d4e2e369d3a22ff385ab7de64b76`; retain both rather than assigning one run's result to another candidate. Application source under app/bootstrap/config/database/lang/resources/routes is unchanged from the previously completed full-suite candidate. New work is recovery tooling, tests and documentation; no asset build or migration is required for it.

The standalone verifier was run again against the initial evidence set after the helper changes. It exited 0, rechecked all 13,800 files and the saved history checksum, and completed a second byte-only restore. The original source, production-collector restriction, release-check implementation, release configuration, closure template and workspace `.env` were not changed. The script-file reproducer and original unavailable-metadata result remain retained; the subsequent command-session findings do not replace those failed outputs. All diagnostic child commands have completed.

Selected event queries begin at 27 September 2026, 00:00 +08:00, and are capped. Earlier events and complete log retention are not covered. No full event-message or disk/memory forensic collection was performed. Policy remains Restricted; no policy, Defender, startup, task, service or connection setting was changed. No signed recovery or release attestation was added.

**Still required:** a separate-device/off-device backup copy, actual production backup and isolated database/application restoration, encrypted-data and SMS-relationship recovery rehearsal, clean-runtime review/rebuild decisions, credential/session recovery and independent verification. Neither local ACLs nor these passing tests satisfy those requirements. No production SSH connection, migration, notification, queue processing or record change occurred.
