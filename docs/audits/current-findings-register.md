# Current Findings Register

Last reviewed: 2026-11-22. This register is the release-facing summary; chronological audit files remain the evidence trail and must not be deleted or rewritten.

Latest bounded audit: [20 November evidence and remaining acceptance gaps](hoa-system-audit-2026-11-20.md). The user confirmed SEC-01 recovery is incomplete or uncertain. A narrowly approved temporary-upload URL block was applied; it is not an application release or incident closure.

21 November: [owner-assisted evidence preservation and recovery preparation](sec01-owner-assisted-2026-11-21.md) is proceeding because no IT responder is currently available. A separate Windows device is owner-reported. Independent closure, production backups/restoration and trusted-environment acceptance remain pending; the release gate is unchanged.

Local preservation now verifies 13,800 files / 202,722,824 bytes, including Git metadata and quarantine, with owner-private storage and a byte-only restore. Ten of twelve bounded Windows checks completed; three explicit coverage gaps remain. Tooling passed 43 tests and isolated focused PHP passed 46 tests / 298 assertions. These results do not clear SEC-01, validate production backups or authorize deployment.

22 November: the owner subsequently clarified that no separate computer or external drive is available. The earlier separate-device statement is not a current recovery prerequisite satisfied. The encrypted evidence archive was uploaded by the owner to Google Drive; its downloaded copy matched the recorded 321,049,438 bytes and SHA-256 and WinRAR reported no errors during testing. This verifies transfer/archive integrity, not trusted recovery or a production restore. The [recovery verification](recovery-verification-2026-11-22.md) records separate production-backup integrity checks and unresolved operational requirements.

Local storage readiness now rejects undefined disks, public visibility/serving and public-root/link overlap, checking document and temporary-upload disks independently of the default. Final focused diagnostics passed 106 tests / 635 assertions, with matching candidate hashes, plus 43 tooling tests and PHP formatting. Production configuration and operational attestations remain unverified; this repair does not close SEC-01 or change its release restriction. See [local storage readiness repair](recovery-verification-2026-11-22.md#local-storage-readiness-repair).

Subsequently, the owner explicitly directed a [three-file storage-readiness deployment despite the gates](../deployments/storage-readiness-2026-11-22.md). Source/cache backups, installed checksums and availability checks passed; incident and operational flags were unchanged. The new live diagnostic confirms a public default disk while local documents and temporary-upload configuration pass. SEC-01 and OPS-01 remain open. The existing local evidence directory also failed its restricted-access check; it was not altered or used for staging. This narrow deployment exception is not a passing release decision or a general waiver for later changes.

## Open findings

| ID | Severity | State | Owner | Exit criterion |
|---|---|---|---|---|
| SEC-01 | Critical | Release blocker; source guard implemented | Named security owner | Trusted-host investigation, credential rotation, cache/dependency rebuild, session invalidation and signed [closure record](SEC01_CLOSURE_TEMPLATE.md) are complete. |
| SEC-02 | High | Public temporary-upload access contained; private-disk application fix local only | Engineering + security owner | Keep the [approved access block](../deployments/temporary-upload-containment-2026-11-20.md); review existing files privately and deploy/test private temporary storage only after SEC-01/release requirements are satisfied. No evidence deletion. |
| DATA-01 | Medium | Implemented; production migration pending | Engineering + data reviewer | Disposable MySQL migration/rollback passes, ambiguous legacy obligations are reviewed, and production migration is approved after SEC-01 closes. |
| OPS-01 | High | Automated gate implemented; staging evidence pending | Operations | `php artisan hoa:release-check` passes in production configuration with retained evidence for every attestation. |
| QA-01 | Medium | Acceptance pending | QA + HOA reviewers | Native MySQL, browser matrix, document review, volume/concurrency checks and UAT sign-off pass on the trusted release candidate. |
| CERT-02 | Medium | Local current-read fix passes all 18 races and the complete native suite | Engineering + independent QA | Independently rerun certificate issuance/idempotency on the recovered final candidate. A locking current-read retrieves the winning certificate instead of a stale repeatable-read snapshot. No production deployment. |
| RBI-02 | Medium | Native SQL defect locally repaired; 214-case native regression passes | Engineering + QA | Complete final-candidate and independently recovered acceptance, including authorized lookup and unrelated-property exclusion. No production deployment. |
| DATA-02 | Medium | Legacy contact width mismatch locally repaired; populated native upgrade and unsafe-rollback refusal pass | Engineering + data reviewer | Independently verify the additive migration and unchanged new-input validation before any reviewed rollout. No production migration authorized while SEC-01 remains open. |
| UI-02 | Low | WebKit dashboard navigation reports cancelled lazy requests/chart initialization errors | Engineering + browser QA | Reproduce and resolve on trusted infrastructure without suppressing page errors. Actual successful inquiry state changes alone do not pass the failed browser case. |

## Closed application findings

The historical `FIN-01` through `CERT-01` findings in [system-wide-audit.md](system-wide-audit.md) are repaired and covered by regression tests. They are not current defects unless a new reproduction is recorded. Dependency audits were clean on 2026-10-24.

QA-02's bounded Chromium project gap is closed locally: actual create/publish/cancel/unpublish/archive passed at 390px and 1280px, with an uploaded image retained in the desktop case and persisted-state/public-visibility/audit assertions. The diagnostic fix completes page hydration before interacting; it is not an application repair. Initial failed runs remain in the evidence trail. Other engines, role coverage and trusted acceptance remain under QA-01.

## Release rule

Deployment is prohibited while any Critical finding is open or `hoa:release-check` fails. Nonzero `hoa:audit-data` checks block release; review observations require a recorded disposition and must never trigger an automatic ledger or identity rewrite.

20 November continuation: all 18 previously skipped database race cases executed on native MySQL **8.4.9**, 110 assertions, no errors/failures/skips. This is diagnostic evidence from the unrecovered workstation, not independent acceptance. The POSIX permission case remains unexecuted on non-root Linux. The [continuation evidence](hoa-system-audit-2026-11-20.md#continuation--isolated-diagnostics-and-recovery-handoff) records limitations and failed runs; no module is accepted solely from a smoke test or skip.

Final same-source diagnostics: complete native suite **1,047 tests / 11,602 assertions**, zero errors/failures/risky tests and one Windows permission skip; complete SQLite **1,047 / 11,493**, zero errors/failures/risky tests and the 19 reconciled skips. Both before/after source hashes match `7bbbc86b3b5b2aba6b4f90790849f296b881c2f4902f6dc275a1fe87ccb46614`. Chromium's four RBI/dues/map checks pass; the named concern workflow passes in Chromium/Firefox but fails WebKit's page-error criterion. The release remains **Blocked**, not production-ready; no production application deployment or data changes were made in this continuation.

Further bounded diagnostics: WebKit dashboard reproduction completed **3 passed / 3 failed** across role and navigation modes; UI-02 is reproduced, not resolved. Initial project browser checks failed before completing creation; after diagnostic-readiness repair, actual **390px and 1280px Chromium project CRUD passed** with database/audit/public-visibility assertions, independently of the passing **44-test / 293-assertion** focused backend regression. Only test/harness changes were made; prior full-suite application source is unchanged. See the chronological [dashboard and project evidence](hoa-system-audit-2026-11-20.md#dashboard-navigation-reproduction-and-project-acceptance).
