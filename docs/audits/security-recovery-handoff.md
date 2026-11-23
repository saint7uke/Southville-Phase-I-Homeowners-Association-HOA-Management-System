# SEC-01 independent host and credential recovery handoff

Status: **externally blocked; production release prohibited**. Prepared 2026-10-20.

Latest update, 21 November 2026: the owner reports a separate Windows computer is available but no IT responder is available now. [Owner-assisted preservation and recovery preparation](sec01-owner-assisted-2026-11-21.md) is proceeding without independent clearance. Historical checklists below retain their original dates; no closure, credential rotation or production deployment is implied.

Owner-assisted local result: 13,800 files (202,722,824 bytes), including raw Git metadata and quarantined dependencies, were preserved outside the repository with owner/SYSTEM-only ACLs and verified byte copies. Ten bounded Windows command checks completed with three disclosed historical-coverage gaps. This is not an off-device or production database restore. Independent approval remains pending; see the linked report for checksums, failed script-file invocation, diagnostic limits and clean-device next steps.

The initial evidence set also passed standalone re-verification and a second byte-only restore. Recovery tooling passed 43 tests; the final isolated focused PHP rerun passed 46 tests / 298 assertions with matching before/after source hashes. The existing release gate, trusted production-collector restriction, application source, workspace configuration and unsigned closure template remain unchanged. Next action is the separate-device/off-device backup and real disposable database/application restore—not a reinstall or SSH application release.

The confirmed remote loader, affected commits, static decoding and evidence hash are recorded in `system-wide-audit.md`. It executed during prior builds. Its second-stage effects, persistence and credential exposure are not established or excluded. Source removal and passing application tests do not establish host trust.

## Ownership and evidence preservation

- Assign an independent incident-response owner and a trusted device/environment before using administrative credentials.
- Identify every workstation, CI runner/cache, deployment host and build artifact that processed affected commits. Record dates, operators and evidence locations; do not infer the initial entry point or attribute an attacker without evidence.
- Preserve affected Git objects, logs, quarantined dependencies and relevant host evidence under access control. Record hashes and handling. Do not execute quarantined files or force-push away history; do not upload secrets, browser profiles or complete session-bearing exception dumps to Git/issues.
- Contain affected hosts according to the responder's evidence-preservation process. Collect volatile evidence before rebuild if the responder requires it. This repository change does not perform containment or forensic collection.

## Recovery sequence — trusted administrator execution only

1. From a trusted device, review GitHub users, keys, tokens, OAuth/apps, Actions runs, secrets and deployment integrations. Revoke suspicious or potentially exposed credentials/sessions; retain evidence of the decisions.
2. Inventory accessible SSH/deployment, database, SMTP, cloud/storage and other service credentials. Rotate/restrict them in a dependency-aware maintenance window. Separate application, migration and test database permissions. Verify old credentials no longer work without logging their values.
3. Rebuild affected workstations/build/deployment hosts from trusted media or replace them. Recreate dependencies from reviewed lockfiles with trusted tooling and fresh caches. Do not restore executable caches or dependency trees from the quarantined system.
4. Review startup tasks/services, scheduled tasks, extensions, repository hooks and host/browser persistence with the incident responder. Restore only reviewed data and configuration. A single antivirus scan is not a clearance criterion.
5. Re-establish workers, scheduler, mail and private storage on the recovered environment using test destinations first. Verify permissions, TLS, access logs, backups and a disposable restore exercise.
6. Run application acceptance, native MySQL verification and dependency checks again on the trusted environment. Retain sanitized evidence separately from the compromised host's earlier results.

## Application-key and session assessment

Do **not** blindly run `key:generate` on an existing installation. First inventory Laravel encrypted attributes/casts, encrypted files, cookies, sessions, signed URLs, queue payloads and integrations that depend on the key. Preserve a secured backup and test a staged recovery on a disposable restored copy. Decide with the responder whether and how existing ciphertext can be safely re-encrypted or retired. Keeping old keys for decryption also retains exposure if those keys were compromised; it is not automatically safe recovery.

Plan session/remember-token and password-reset-token invalidation for affected accounts, coordinated with key rotation and sign-in communications. Do not alter accounts or erase audit logs automatically. Test authorized access and intentional invalidation before deployment.

## Required release sign-off

Record incident owner, affected-asset inventory, evidence reference, rebuild provenance, credential classes rotated/revoked (never values), key/data recovery decision, restore-test outcome, trusted-environment acceptance results, outstanding risks, approving authority and date. Release remains blocked until independent sign-off is supplied. HOA approval is a separate gate.

No host rebuild, external credential rotation, account revocation, real notification or deployment was performed by preparing this handoff.

## Recovery owner checklist for 20 November 2026

The user has confirmed no independent responder is appointed. **SEC-01 remains Blocked**, not closed by local diagnostics. The HOA owner must name an incident owner, an independent security reviewer and a verified-clean collection/recovery environment. Do not use this unrecovered workstation to rotate administrative credentials or collect resident documents.

| Required step | Responsible party | Required private evidence | Current state |
| --- | --- | --- | --- |
| Appoint incident owner and independent reviewer | HOA deployment owner | Names, roles, scope and approval date | Blocked: no responder |
| Preserve affected workstation, CI and hosting evidence | Independent responder | Source/artifact/log hashes, collection times and handling log | Pending independent collection |
| Scope affected devices, builds, deployment accounts and integrations | Independent responder | Asset inventory and disposition for each asset | Not independently established |
| Preserve the exposed upload and available origin/CDN access logs | Trusted collector | Restricted file/log copies where authorized, hashes, timestamps, permissions and retention gaps | Blocked: no trusted collector; existing URL block retained |
| Review other public aliases, sensitive stores and legacy files | Trusted collector | Private inventory, bounded HEAD checks, explicit tested/untested URL coverage | Not independently verified |
| Rotate/revoke exposed credential classes and reject old credentials | Recovery administrators on a trusted device | Service-level outcome and non-secret reference, never credential values | Not performed |
| Rehearse application-key recovery and session invalidation | Recovery administrator + security reviewer | Disposable-restore results, decryptability/retirement decision, controlled invalidation plan | Not performed |
| Rebuild affected infrastructure and dependencies | Recovery administrator | Trusted image/tool provenance, reviewed lockfile hashes and fresh-cache installation record | Not performed |
| Re-run complete acceptance and restore rehearsal | Engineering on recovered infrastructure | Native DB/browser/PDF/operational results tied to exact candidate | Local diagnostics do not satisfy this step |
| Sign closure and verify all release checks | Independent reviewer + deployment approver | Completed SEC01_CLOSURE_TEMPLATE and dated approval | Blocked |

`SmsDelivery` encrypts `phone`, `body` and `context`; landlord-selection tokens also use Laravel encryption. Include these, cookies/sessions, signed URLs and queued payloads in the application-key rehearsal. Do not drop ciphertext, overwrite resident/financial records, deactivate accounts or purge old queues to simplify recovery. Retaining a compromised key indefinitely is not an automatic recovery solution.

The 21 November dependency inventory also includes encrypted `EmailDelivery.payload` and `SmsVerification.phone`. `PhilippineMobile::fingerprint()` derives HMAC identities from `app.key`; SMS consent, suppression, verification bindings, delivery deduplication and usage/rate limits depend on those identities. Re-encryption alone is insufficient. Preserve unmatched suppression records and rehearse the complete relationship recovery before any key cutover.

### Metadata collector

`scripts/collect-storage-exposure.php` is an optional, fail-closed, non-Laravel metadata/hash collector for the designated trusted operator. It has **not been run against production**. It requires a non-secret `HOA_TRUSTED_COLLECTION_REFERENCE`, the exact production root, and a pre-existing owner-private `/home/u130796816/.hoa-private/incident-evidence` directory. Its output filename must be a new `.json` file in that directory. The reference identifies external provenance; setting the variable does not establish trust or close SEC-01.

The collector records private paths, file metadata/hashes and symlink targets without printing them. It does not follow symlinks, download documents, preserve log contents or verify HTTP access. Its 20,000-file limit and unavailable-directory errors are explicit gaps, not passing findings. Treat the entire resulting inventory as confidential.

The operator must separately preserve authorized upload/log evidence before normal retention removes it, record origin/CDN log coverage and time zones, and evaluate successful GET/range/cache requests. Exclude documented audit probes using their recorded request window and identifiers. Missing or incomplete logs mean historical access is **Unknown**. A current 403 does not establish absence of prior disclosure. Do not paste file contents, sensitive filenames, signed URLs or raw access logs into chat or Git.

### Containment and release boundary

Keep the approved `/storage/livewire-tmp/` and `/public/storage/livewire-tmp/` blocks during recovery and any later release. If new exposure is found, report its severity and request a separately reviewed emergency containment change; do not automatically rewrite public-storage permissions or remove files. Private default-storage recovery needs compatibility checks for explicitly public announcement images and existing document records.

No production collection, key rotation, session invalidation, upload move/deletion, host rebuild, database change or application deployment is authorized by this checklist alone. Independent closure and genuine operational evidence precede any release attestation.
