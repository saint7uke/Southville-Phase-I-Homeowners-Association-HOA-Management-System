# HOA system audit — 20 November 2026

## Decision and scope

**Not release-ready. SEC-01 remains open.** The user confirmed independent incident recovery and credential rotation are not completed or uncertain. Application tests and source scans cannot establish host trust. No production application release, migration, CRUD, report snapshot, queue consumption, or test notification was authorized by this audit's security exception.

## Latest local diagnostic result

The latest complete-suite source candidate is Git HEAD `3965cdcdce686e1e5fef2fdb7e88c47fbe1e7ccd` plus the preserved dirty worktree, with before/after source-manifest SHA-256 `7bbbc86b3b5b2aba6b4f90790849f296b881c2f4902f6dc275a1fe87ccb46614`. Later test/harness-only changes and bounded browser results are recorded below; they do not change the application files covered by that suite. These results are from the unrecovered workstation and do not qualify as trusted release evidence. All new migrations, fixtures and asset builds were local; **no production application deployment, schema/record change, queue consumption or notification occurred in this continuation**.

| Check | Completed result | Acceptance boundary |
| --- | --- | --- |
| Complete native MySQL 8.4.9 PHP suite | 1,047 tests / 11,602 assertions; zero errors/failures/risky tests; one Windows POSIX-permission skip; exit 0 | Passed diagnostic suite; all 18 DB concurrency cases executed. Non-root Linux case remains Not tested. |
| Complete SQLite PHP suite | 1,047 tests / 11,493 assertions; zero errors/failures/risky tests; 19 individually reconciled skips; exit 0 | Passed diagnostic suite, not a substitute for native row locks. Same source hash as native. |
| Native affected-workflow regressions | 214 tests / 1,700 assertions; zero errors/failures/skips; exit 0 | Passed diagnostic cases; overlaps the complete suite, not an additional total. |
| Chromium RBI/dues/map repeat | Four scenarios passed; Admin desktop/mobile, authorized Staff mobile, map/directions localization | Named export/review-blocking/modal scenarios, not complete financial or RBI CRUD acceptance. |
| Actual concern workflow | Chromium and Firefox named scenarios passed; WebKit Failed after persisted workflow checks | WebKit dashboard cancellations/ResizeObserver remain unresolved. No page-error suppression. |
| WebKit dashboard reproduction | Three passed / three failed role/navigation cases | Resident cases and Staff immediate navigation passed; other Staff/Admin cases reproduce UI-02. |
| Projects actual CRUD | Chromium 390px and 1280px scenarios passed with persisted-state/audit assertions; desktop includes image upload | Named Admin scenarios only; other engines, full role matrix and trusted acceptance remain separate. |
| Tooling, source, dependencies, formatting and build | 27 tooling cases pass; latest source guard scans 1,084 files; zero reported Composer/npm advisories; scoped Pint/lint/diff pass; production asset build exit 0 | Diagnostic checks only; no host-integrity or provider/inbox attestation. |
| SEC-01 and trusted exposure investigation | Blocked; recovery handoff prepared, no independent responder/closure or trusted collection | Production release remains prohibited. |

Local application fixes verified here include Form B's native property-search query and the legacy international-contact column mismatch. Existing certificate current-read, PDF-label and success-feedback repairs are preserved. Test-lifecycle, database-specific assertions and buffered worker-readiness repairs preserve authorization, immutable records, validation and locking rather than weakening those rules. The detailed chronology below retains failed and corrected executions.

## Audit scope and retained evidence

The one production write was an explicitly approved, narrowly scoped emergency temporary-upload access block. See [containment evidence and rollback](../deployments/temporary-upload-containment-2026-11-20.md).

This is a bounded repository, automated workflow, synthetic browser/document and read-only production audit—not a penetration-test certification, complete manual UAT, or proof every possible workflow is correct. Existing unrelated dirty-worktree changes were preserved; the entire worktree must not be deployed wholesale.

## Initial findings and disposition

| Finding | Severity | Evidence / disposition |
| --- | --- | --- |
| SEC-01 unresolved historical build-loader incident | Critical | Independent trusted-host recovery, credential rotation, cache/session recovery and named signed closure are outstanding. Application deployment remains blocked. Existing source guard passes; this does not close the incident. |
| Public Livewire temporary upload | High | Production temporary upload disk inherits public default; HEAD on one existing file returned 200. No content downloaded. Approved rewrite containment now returns 403 through both direct URL variants; file preserved. Local configuration now pins future temporary uploads to the private local disk, covered by a regression test. The application configuration fix is **not deployed**. |
| RBI future birth dates | Medium | A legacy future DOB produced a negative age-bracket key and could break report calculation. Local fix treats it as invalid/unreviewed, discloses it in unknown/missing totals and blocks snapshots; no inferred age or record rewrite. Regression covers next-day and far-future dates. |
| Resident certificate request listing | Medium | Strict lazy loading raised an exception when the table read its certificate relation. Local resource query eagerly loads certificate/handler along with homeowner, retaining resident ownership restriction. Existing workflow regression now passes. |
| Direct alert-feedback view rendering | Low | A missing error bag raised an undefined-variable error outside normal HTTP shared-view setup. Local component supplies an empty error bag only when absent. Existing locale-render regression passes. |
| Dependency advisories | Security maintenance | Updated compatible locked dependencies locally: Laravel 12.73.0; PhpSpreadsheet 1.30.8; Symfony sanitizer/foundation/kernel 7.4.23, MIME 7.4.22, routing/YAML 7.4.23; follow-redirects 1.16.3. Post-update Composer/NPM audits report zero advisories. No dependency deployment was performed. |
| Localization gaps | Low / review remaining | Added missing English parity entries and targeted bilingual labels/messages. Dictionary parity is now 1,984 keys with no errors. Inventory still flags 43 candidates, including names, official/legacy PDF wording and unused welcome copy; not complete localization acceptance. |
| Sidebar icon duplication | Low | Annual Dues now has a calendar icon locally rather than reusing Payments' banknotes. Navigation tests retain icon identity, uniqueness and access checks. |
| Form B annex readability | Low, locally repaired in continuation | Initial visual review observed raw occupation-category keys and blank confirmed-review outcome cells. The shared bilingual formatter and regenerated synthetic documents described below repair those labels; independent document acceptance remains pending. |
| Production readiness evidence | High, open | `hoa:release-check --json` fails private-default-storage and operational/security attestations. Do not set attestations to true merely to pass the gate. |

## Test methodology and evidence

Local environment: Windows/XAMPP PHP 8.2.12; SQLite in-memory/disposable databases for ordinary feature tests. Real SMTP and SMS are faked or disabled. Browser suites use synthetic identities, private temporary databases/storage, and block external requests. Licensed local Arial was supplied process-locally for certificate rendering tests; no font provisioning on production was performed.

Primary private audit artifacts:

`C:\Users\bargo\AppData\Local\Temp\hoa-system-audit-20261120-5158e42a2b464b17ae6586364c22bb6b`

These include `full-baseline.xml`, `focused-remediation.xml`, `full-remediated.xml`, read-only HTTP results and synthetic PDF renders. Preserve the baseline; do not relabel stale failed runs as passing.

### Recorded results

| Check | Actual result |
| --- | --- |
| Initial complete PHP baseline | 1,035 tests; 6,865 assertions; 7 errors; 36 failures; 41 skips. Some were real app defects, others obsolete fixture/UI/access/queued-delivery expectations or worker-test memory inheritance. |
| First focused remediation run | 183 tests; 5,514 assertions; 1 error and 3 failures remained. The error was an obsolete street-snapshot expectation; failures compared Filament icon enum/string representations. Both test issues were subsequently corrected without weakening workflow rules. |
| Final corrections check | 24 tests / 406 assertions pass. An earlier overlapping run had a missing synthetic certificate-source fixture: independent `Storage::fake()` calls shared and cleared the same fake directory. The test base now supplies a process-specific fallback token while preserving real parallel-runner tokens; the corrected run passes. No production storage path was changed by this harness repair. |
| Complete post-update PHP run | 1,037 tests / 11,431 assertions; **0 assertion failures, 1 teardown error, 19 skips, 1 risky**; 15m14s. The error/risky outcome is the old health-outage full DB mock, already loaded before its correction. Its corrected partial-mock test passes in the follow-ups below. This full run itself is **not recorded as green**; a fresh complete run on the final trusted candidate remains required. |
| Final focused regression run | **188 tests / 5,680 assertions pass**, zero errors, failures or skips; 3m38s. Includes all originally failing feature classes plus the corrected health check, private temporary-upload regression and RBI future-date case, with process-isolated fake storage. Evidence: `final-focused.xml`. This overlaps the full suite and must not be added to its count. |
| Health outage test follow-up | 4 tests / 7 assertions pass. Laravel's updated teardown disconnects DB connections; the outage test's full DB mock lacked `getConnections`. Replaced it with a partial mock while keeping the simulated outage and HTTP 500 assertion. This was a test-harness error, not a live health endpoint failure. |
| Tooling tests | 21 / 21 pass after updating stale icon-and-label expectations to the approved icon-only record-action design, retaining accessibility/focus assertions. |
| Whole-system Chromium smoke | 3 / 3 pass: Admin 17, Staff 12, Resident 9 module routes. Real login, HTTP responses, available live table searches, script errors and page overflow at 390/768/1440px in light/dark themes. This is **38 route smoke coverage**, not CRUD acceptance. |
| RBI / dues / map browser | Final run 4 / 4 pass: Admin 1440/390px, Staff 390px, map/directions 320/1440px and Filipino localization. Tests cover Form B PDF permissions, Form C preview and review blocking, selected-resident dues modal, 12 months/totals, keyboard focus/Escape and no page-wide overflow. |
| Unicode live counter browser | 1 / 1 pass, including emoji code-point count, 255 boundary and over-limit content. |
| Real DB race checks | MariaDB **10.4.32**, not native MySQL 8.4: first run 6 tests / 38 assertions; settlement run 7 tests / 43 assertions; all pass, with 3 overlapping tenant tests. Coverage includes payment over-allocation/idempotency, tenant eligibility races, certificate dues locking, competing property claims and duplicate receipt previews. Disposable loopback instances only; shut down by runner. |
| Source guard | Pass: 1,064 files, no detected loader patterns. Does not certify host integrity. |
| Composer / NPM audits | Zero reported advisories after compatible local updates. |
| Formatting / diff | Scoped changed PHP Pint checks pass; `git diff --check` passes. Initial repository-wide Pint check found 12 pre-existing style differences; unrelated files were not automatically reformatted. |
| Production asset build | Pass: 129 modules. Two existing hero-image runtime resolution warnings remain; both referenced public image files exist locally. No production asset deployment under this audit. |
| Localization inventory | No parity errors; 1,984 dictionary keys; 43 candidates remain for manual assessment. |

Browser evidence directories:

- Whole-system: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-chPDp6` — per-role JSON and route screenshots.
- RBI/dues/map final: `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-0F00jY` — desktop/mobile light/dark dues and map screenshots.
- Earlier interrupted RBI run: `...\hoa-alert-browser-interface-aQLuuQ` — first desktop run hit the disposable Windows server's cold-view timeout; mobile Admin/Staff passed. The final guarded runner increases only isolated-test server limits; no production timeout was changed.
- Real DB races: `...\hoa-readiness-gaps-WSQzMR` and `...\hoa-readiness-gaps-RiAVif` — reports, JUnit and engine logs.

The full SQLite run's 19 skips comprise 18 intended-environment row-lock cases and one Windows/POSIX file-permission test. Ten of those 18 distinct DB cases were exercised successfully by the separate MariaDB runs (their shared three tenant cases overlap). The remaining schedule/complaint races, certificate issuance races and SMS budget/claim races still require their intended-database execution. Supplying Arial enabled certificate checks that the initial baseline skipped; it does not turn MariaDB into native MySQL 8.4.

## Module coverage and limits

| Area | Exercised evidence | Remaining acceptance boundary |
| --- | --- | --- |
| Accounts, registration, homeowners, roles | Full/focused PHP workflow and authorization tests; role-specific browser navigation; managed resident and landlord-link fixtures updated for current registration rules | Trusted-host rerun and real HOA account/UAT sign-off; no live account mutation |
| Households / RBI | Roster/member/review/snapshot/authorization regression tests; tabs/search and PDF/dues browser suite; corrected Form B annex and ten-page synthetic PDF visual review | Independent trusted-environment acceptance, official data/signatory approval and physical print review |
| Dues / payments / receipts | Complete native MySQL 8.4.9 suite including all 18 concurrency cases; Admin/Staff dues modal browser; resident navigation | Trusted-infrastructure rerun, full financial UI matrix/UAT and operational reconciliation; modal zero-charge fixtures do not prove paid/penalty arithmetic |
| Certificates / requests | Approval/eligibility/issuance/collection and notification-ledger regressions; null-safe PDF and ownership tests; local licensed rendering | Physical document acceptance; no production certificate issuance or inbox-delivery test |
| Complaints / inquiries | Feature authorization/state/privacy/XSS and queued operational-alert tests; actual current-UI Resident submission/private upload, Staff review and Admin inquiry closure pass in Chromium/Firefox | WebKit strict page-error acceptance fails; complaint resolution/archive and the remaining assigned/unassigned and ownership UI matrix remain unverified. Obsolete View/Restore and over-limit expectations were removed, not reintroduced into the application. |
| Announcements / projects / reports / audit | Feature suite and scoped export/access regressions; actual Admin project create/publish/cancel/unpublish/archive at 390/1280px, including desktop image retention and audit assertions | Remaining announcement/report/settings UI workflow matrix and human review of report content/filters and status/theme combinations; no live reports generated |
| Mail / SMS / workers | Fake delivery, queue routing/eligibility/failure/idempotency tests; preserved isolated pickup/default separation | Legitimate future pickup observation needed for end-to-end inbox/SMS delivery. SMTP acceptance is not proof of inbox placement. No test message sent. |
| Settings / dashboard / localization | Panel permissions, navigation assertions, smoke/theme/overflow and dictionary inventory | Remaining copy review, accessibility audit and operational attestations—not all combinations manually accepted |

External browser requests are intentionally blocked. The map check verifies the localized address-based embed, lazy loading, directions URL and responsive container—not Google Maps availability, live tiles, or an independently verified office coordinate. Blocked external avatar services in synthetic screenshots are not classified as application failures.

## Synthetic RBI PDF visual review

Generated Form A, Form B, a legitimately review-gated synthetic Form C snapshot, and a 13-member long-name Form A from an isolated in-memory fixture. All source data is fictional. Rendered with Poppler and inspected original pages plus continuation/annex pages.

- Supplied template page designs/sizes retained; exports are not redesigned substitute forms.
- Data aligned with the intended fields in the reviewed sample.
- Long names/rosters retained on continuation pages, without visible clipping in inspected pages.
- Explicit unknown values disclosed; no guessed classifications.
- Official signature/thumbprint and excluded sensitive fields remain blank.
- Form C annex discloses snapshot date, unknowns and lack of official certification.
- The initial Form B annex label finding was subsequently repaired and visually rerun in the continuation below; visual review is not a claim of final official document approval.

## Production read-only and containment results

43 public/guest HTTP checks: homepage and `/up` 200; `/.env` and `/.git/config` 403; 39 protected module/PDF requests redirect to authentication (302), not public data or 500/404. This does not verify authenticated production business workflows.

`hoa:audit-data --json`: seven integrity checks and nine review observations all zero for the checks implemented by that command. This is not an exhaustive review of every record.

Emergency upload containment: both existing-file direct paths now 403; homepage and `/up` remain 200; protected household/dues routes remain 302. One file retained; default queue count remains 115. No content was downloaded and no production notifications or jobs were processed.

Observed security headers include nosniff, SAMEORIGIN and Referrer-Policy. HSTS was not present in the sampled homepage response; CSP only upgraded insecure requests. Assess TLS/subdomain readiness and test Alpine/Livewire/Maps compatibility before introducing stricter headers. No unreviewed header policy was deployed.

Timing samples are low-volume unauthenticated requests, **not load testing**: homepage approximately 1.05s; health 0.85s; protected redirects roughly 0.27–0.43s. Slow synthetic Windows cold compilation is not a production performance benchmark.

## Required next steps

1. Keep the temporary-upload access block. Review/migrate temporary-upload storage privately; do not delete incident evidence or simply reopen URLs.
2. Assign the SEC-01 incident owner and complete the [trusted-host recovery runbook](../SECURITY_INCIDENT_RECOVERY.md) and signed [closure record](SEC01_CLOSURE_TEMPLATE.md). Rotate potentially exposed credentials from a trusted environment; do not paste secrets into chat.
3. Rebuild/retest the reviewed candidate on trusted infrastructure, including the remaining native MySQL/browser/document/UAT checks and operational recovery evidence.
4. Review final test outputs, local dependency changes and exact file diff separately from the pre-existing dirty worktree. Only then seek a release with private backups, checksum verification and narrowly scoped rollout.

No application SSH deployment was performed as part of this audit. The emergency rewrite change is documented separately and does not unblock release.

## Continuation — isolated diagnostics and recovery handoff

### Release decision and provenance

**Blocked.** The account owner reports that no independent responder is available. No SEC-01 closure, trusted-device credential rotation, old-credential rejection test, backup recovery attestation or production application deployment has been performed in this continuation. The existing temporary-upload block remains required; no exposed file was deleted or fetched. Denied access now is not evidence that earlier downloads did not occur.

The incident-owner checklist and safe collection procedure are in [security-recovery-handoff.md](security-recovery-handoff.md). The new `scripts/collect-storage-exposure.php` is prepared for a designated trusted collector only. It inventories metadata and symlinks without bootstrapping Laravel, refuses an unreferenced/untrusted invocation, and writes privately. **It has not been run on production.** Sensitive-file inventory, upload hash/association review, hosting/CDN log preservation, historical access analysis and additional bounded HTTP probes remain **Blocked**, not passed. Any newly discovered exposure requires a separate narrow containment decision.

Candidate baseline: Git HEAD `3965cdcdce686e1e5fef2fdb7e88c47fbe1e7ccd` plus a large pre-existing dirty worktree. Preserve all existing user work. Initial continuation runs recorded HEAD/diff statistics; these alone do not identify every untracked source file. The runner now retains before/after SHA-256 manifests of application, test, tooling and dependency source, excluding secrets, private storage and browser traces, and rejects changes during a final run. All current results remain **unrecovered-workstation diagnostic evidence**, not trusted release evidence.

### Implemented repairs and reruns

| Change | Reproducer / actual effect | Diagnostic result |
| --- | --- | --- |
| Certificate current-read race | Two native MySQL issuers observed the winning preview's certificate ID but a normal repeatable-read lookup could not see that newly committed certificate. Both idempotent return paths now use a locking current-read, retaining transaction, preview and permission rules. | Initial native run retained: 18 cases, 93 assertions, 3 errors and 3 failures. Corrected all-18 run: **18 cases / 110 assertions, zero errors/failures/skips**, including both original/cohabitation issuance races. No production records touched. |
| Disposable native concurrency lifecycle | Three classes used migration teardown that attempted to reverse the intentionally irreversible confirmed-property canonicalization. Switched only these test fixtures to the existing guarded disposable truncation/recreation pattern. | Irreversible migration unchanged; corrected native 18-case run passes. Schema recreation is not represented as populated rollback acceptance. |
| Form B annex labels | Raw occupation keys and blank confirmed-disposition cells reproduced in synthetic PDF render. Shared bilingual formatter now labels occupation categories and every review disposition explicitly. | Focused RBI/health/label run **21 tests / 150 assertions passed**. Fresh synthetic Form B template and annex both rendered and visually inspected: readable `Private employee` and `Confirmed`, no clipped content; excluded sensitive/signature fields remain blank. |
| Unexpected outbound HTTP guard | Base feature tests now reject unfaked Laravel HTTP calls. A dedicated SMTP catcher binds only to loopback and restricts synthetic recipients. | Synthetic SMTP handshake **1 test / 9 assertions passed**; only acceptance by the local catcher, not provider/inbox delivery. Real email/SMS remain disabled. |
| Native runner safety | Fresh MySQL 8.4.9 datadir, loopback port, database-scoped random credentials, exact joint test namespace, actual-server preflight before migrations; separate storage/cache/session/queue artifacts. | Native guard tooling initially 2/2 passed; subsequent JUnit parser regression adds a third passing case. Initial datadir-escaping refusal preserved; fixed client `--raw`, without bypassing identity checks. Instances shut down through their own loopback ports. |

Fresh complete SQLite run: **1,039 tests / 11,470 assertions, 0 errors, 0 failures, 0 risky, 19 skips**, exit 0, 27m diagnostic run. This resolves the previous health-check teardown error in that run. Certificate code changed while the run was active, so it is **not final-revision acceptance**; the later native race rerun specifically covers that repair. A complete native suite and final candidate checks are recorded separately when complete, never inferred from this result.

### Reconciliation of the 19 previous skips

Each of rows 1–18 was skipped on SQLite because its row-lock behavior requires a real database engine. All executed on native MySQL 8.4.9 in `hoa-native-audit-2cUyAV/all-native-races.xml`; none was skipped there. Licensed Arial, Times New Roman Bold and Calibri were available locally; no font substitute was used. Row 19 is environment-inapplicable on Windows but still an unfulfilled Linux acceptance requirement.

| # | Exact class / scenario | Result and scope |
| --- | --- | --- |
| 1 | MySqlAuditConcurrencyTest — generation waits for schedule update/current amount | Passed, native diagnostic |
| 2 | MySqlAuditConcurrencyTest — generation waits for closure | Passed, native diagnostic |
| 3 | MySqlAuditConcurrencyTest — generation commits first/freezes financial edits | Passed, native diagnostic |
| 4 | MySqlAuditConcurrencyTest — stale complaint save cannot overwrite resolution | Passed, native diagnostic |
| 5 | MySqlCertificateDuesConcurrencyTest — partial payment remains blocked | Passed, native diagnostic |
| 6 | MySqlCertificateDuesConcurrencyTest — full payment unlocks eligibility | Passed, native diagnostic |
| 7 | MySqlCertificateDuesConcurrencyTest — new assessment blocks empty ledger | Passed, native diagnostic |
| 8 | MySqlCohabitationCertificateConcurrencyTest — parallel confirmation issues once | Passed after current-read fix, native diagnostic |
| 9 | MySqlOriginalCertificateConcurrencyTest — two issuers create one certificate | Passed after current-read fix, native diagnostic |
| 10 | MySqlPaymentConcurrencyTest — concurrent payments cannot overallocate | Passed, native diagnostic |
| 11 | MySqlPaymentConcurrencyTest — matching tokens return one payment | Passed, native diagnostic |
| 12 | MySqlPropertyAndReceiptConcurrencyTest — competing owner claims | Passed, native diagnostic |
| 13 | MySqlPropertyAndReceiptConcurrencyTest — two receipt previews/one document | Passed, native diagnostic |
| 14 | MySqlSmsConcurrencyTest — daily budget cap reservations | Passed, native diagnostic |
| 15 | MySqlSmsConcurrencyTest — same batch claimed once | Passed, native diagnostic |
| 16 | MySqlTenantPropertyPaymentsTest — unlinked tenant while waiting | Passed, native diagnostic |
| 17 | MySqlTenantPropertyPaymentsTest — deactivated landlord while waiting | Passed, native diagnostic |
| 18 | MySqlTenantPropertyPaymentsTest — co-owner linked tenant concurrent cash | Passed, native diagnostic |
| 19 | ResidencyFontConfigurationTest — unreadable override on POSIX-enforcing host | Environment-inapplicable on Windows; **Not tested on non-root Linux** |

Do not use the first runner's parsed skip-class list for attribution: a self-closing passing testcase could incorrectly absorb a subsequent skipped testcase. Original JUnit is intact and authoritative. The parser was corrected and a focused tooling regression verifies this exact case. PHPUnit puts skip reasons in `--display-skipped` output rather than the JUnit `<skipped />` element; both artifacts must be retained.

### Scenario acceptance matrix

Statuses refer to the named evidence only; no whole-module acceptance is implied.

| Module / roles | Expected verification | Actual database effects / evidence | Status / unresolved dependency |
| --- | --- | --- | --- |
| SEC-01 / recovery owner | Trusted rebuild, rotation, rejection checks, session/key rehearsal and signed closure | Handoff/checklist prepared; no privileged recovery action performed | Blocked — independent owner and trusted environment |
| Upload privacy / all roles | Private documents inaccessible through every relevant public path; preserved forensic history | Prior approved URL block retained; no new trusted production inventory or access-log analysis | Blocked — trusted collector and historical logs |
| Finance / owners, co-owners, tenants, staff | No over-allocation; idempotent payments; current eligibility and one receipt | 18-case native run includes allocation, payer-link, property, receipt and dues races in disposable data | Passed for these diagnostic cases; comprehensive UI finance chain Not tested |
| Certificates / Admin, Staff | One issuance, correct concurrent return, preserved permission and dues rules | Native original/cohabitation/dues cases pass after repair; synthetic documents only | Passed for specified races; full cross-browser lifecycle Not tested |
| RBI / authorized reviewers | Readable annex, explicit dispositions, no guessed classifications | 21-case focused run and fresh Form B page/annex renders; existing preview/blocking smoke retained | Passed for specified checks; complete multi-role reviewed snapshot UI chain Not tested |
| Notifications / worker | No real recipients, safe transport, no duplicate claim or queue leakage | Loopback SMTP 1/9; native SMS budget/batch cases pass; array mail/dummy disabled SMS | Passed for these diagnostics; provider/inbox delivery Not tested; default production backlog untouched |
| Concerns / Resident → Staff → Admin | Actual submissions, private file, staff note/status, admin closure, resident synchronization | Chromium `xskmT4` and Firefox `seNPlM` completed the named flow and DB/privacy assertions; WebKit `UtVYaz` completed persisted state checks but reported dashboard page errors | Passed for named Chromium/Firefox diagnostic scenarios; WebKit scenario Failed; complaint resolution/archive still Not tested through this UI chain |
| Accounts / assigned and unassigned Staff, Owner, Co-owner, Tenant, unrelated Resident | Actual registration/account/household UI changes and isolation | Previous feature tests/smoke are retained, not substituted for the requested full UI role matrix | Not tested for complete current-UI matrix |
| Announcements, projects, settings, reports / permitted roles | Supported create/edit/publish/archive, filters, export, dashboard reconciliation | Existing baseline tests and route smoke only at this point | Not tested for complete functional UI chains |
| Native migrations / synthetic records | Fresh schema, populated upgrades and safe rollback contracts | Fresh native migrations pass; irreversible down contract left intact | Passed for fresh schema; populated native upgrade/rollback matrix remains unverified until full-suite evidence |
| Linux permissions, backup restoration, production operations | Non-root chmod case and recovered infrastructure acceptance | No qualifying execution or independent attestation | Blocked / Not tested, not waived |

### Private continuation artifacts

These directories contain only isolated test artifacts; browser traces can include synthetic sessions and must stay private. Do not publish incident-sensitive filenames, credentials, resident data or trace payloads.

- `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-l2hcOQ`: initial datadir identity refusal, no destructive operations against an unverified server.
- `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-TdHeqm`: initial 18-case native failures, preserved.
- `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-2cUyAV`: corrected 18-case native run, JUnit/report/logs, instance shutdown exit 0.
- `C:\Users\bargo\AppData\Local\Temp\hoa-native-audit-tj8pcn`: complete SQLite 1,039-case run, original JUnit/console skips retained.
- `C:\Users\bargo\AppData\Local\Temp\hoa-audit-continuation-1795139037354`: synthetic regenerated PDFs and page images; no previous evidence overwritten.
- `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-8Qyhfy`: initial Chromium timeout after actual submissions; remaining engines interrupted rather than allowing the same unknown failure to repeat silently.
- `C:\Users\bargo\AppData\Local\Temp\hoa-alert-browser-interface-PfWK6Z`: subsequent navigation-timeout reproducer, preserved.

Further runs and exact final checks are appended below. Until independently recovered infrastructure repeats acceptance and all release gates pass, the decision remains **Blocked; no production application deployment**.

### Follow-up repairs and retained executions

- Success feedback could be attached to a Filament form that was unmounted after saving. The shared alert policy now targets the stable page for success feedback, while validation/error feedback stays inside the form's focus trap. The policy regression passes. A later actual Chromium concern workflow successfully observed submission feedback, staff note/status changes, admin closure, persisted audit activity and resident synchronization; it is not generalized to all other modules or engines.
- Removed obsolete browser expectations for View/Restore controls and multi-thousand-character descriptions. Tests now reflect the approved removed controls and 255-character limit; no application View/Restore actions or immutable-record deletion were introduced for coverage.
- Added guarded private environment loading and OS-only child-process environment inheritance. Earlier profiles overrode delivery/DB settings but could still load other workspace `.env` values; these are explicitly earlier-isolation diagnostics. The new guard rejects production/unrelated paths and excludes credential variables from children. Windows cache-path normalization was repaired within the diagnostic opt-in, not vendor or ordinary production bootstrap.
- The first stronger-isolation focused run (`hoa-native-audit-jKa7YC`) found 24 setup errors from Windows absolute package-cache paths; retained rather than accepted. The repaired prefix and complete-JSON font check prevent a CLI-rendered exception with exit 0 from becoming false preflight evidence.
- The next focused run (`hoa-native-audit-pCEmlq`) had 24 tests / 170 assertions and one fixture error: a new in-memory SQLite PDO inherited a migrated flag from a previous RefreshDatabase case. Explicit disposable-schema recreation fixes the two general migration/commit fixture classes. Application migrations, rollback guards and legitimate-style fixture data remain intact.
- Corrected focused run (`hoa-native-audit-zW01PJ`): **24 tests / 173 assertions passed**, no errors/failures/skips, exit 0. Before/after candidate SHA-256 both `2a268c6668deabe67e1903dc8a7aa8b37ea8bacdec66e14cfc76e94073eb4f1c`. Includes environment guards, RBI, label formatting, migration/commit lifecycle and synthetic SMTP integration. This does not replace complete suites.
- A second complete SQLite run (`hoa-native-audit-osQVkM`) finished with **1,039 tests / 11,457 assertions, 2 errors, 19 skips**, exit 2. Both errors were the now-reproduced fixture-lifecycle issue in PropertyIdentityMigrationTest and SmsCommitBoundaryTest. Preserve this failed JUnit alongside the focused correction; do not call the complete run green.
- The earlier complete native attempt (`hoa-native-audit-ewLzsq`) was interrupted after source/harness changes, with no completed JUnit result. Its migration/identity evidence is retained but no functional test count is accepted. A subsequent bounded loopback probe confirmed its former port was closed; no other instance was changed.
- Native diagnostics under `hoa-native-audit-v0qqMG` used private environment/cache paths, native 8.4.9 identity, fresh migrations, complete font evidence and streamed events. The failed completed result is retained below; its passing events are not full-suite acceptance.

Visual follow-up inspected all ten regenerated synthetic pages across Form A, long-roster Form A continuation, Form B and Form C/annex. Original templates are intact; long names flow into continuation rows, occupation/review labels are readable, unknown classifications are explicit, and official signature areas remain blank. This is synthetic document review, not official certification or production export acceptance.

Browser artifacts: `hoa-alert-browser-interface-xskmT4` recorded **1 passed (Chromium), 2 failed**. Chromium's actual Resident → Staff → Admin workflow completed with read-only DB assertions, private-file denial and 390/768/1440px overflow checks. Firefox timed out locating the login input; WebKit rejected an intercepted redirect. These failures do not establish that either portal's workflows passed. The `hoa-alert-browser-interface-seNPlM` retry removes redirect interception, uses actual dashboard sign-in and explicitly checks label-to-input keyboard focus. It subsequently passed Firefox and failed WebKit's page-error check, as detailed below.

Latest build/tooling diagnostics: production Vite build exit 0 (129 modules; two existing unresolved optional hero-image references retained as warnings); Composer locked audit reports no advisories/abandoned packages, npm audit reports zero vulnerabilities; scoped PHP formatting and diff checks pass. Tooling passed 25 cases before the additional environment-inheritance guard, which then passed in the 4-case native-guard subset. Final combined tooling results are recorded separately after the candidate stabilizes.

Complete cross-portal acceptance still includes unexecuted scenarios: assigned versus unassigned Staff; Owner/Co-owner/Tenant/unrelated Resident UI matrix; complete account/household/RBI review and snapshot chains; financial reconciliation/proof/penalty flows through UI; full certificate lifecycle; complaint resolution/archive; announcement/project/settings/report CRUD; forged HTTP/Livewire, CSRF and cross-account browser checks; larger-dataset timings, query counts and memory. Prior feature checks or page smoke do not turn these into Passed module rows. Non-root Linux permission testing, trusted exposure investigation, operational restore proof and independent SEC-01 closure remain external dependencies.

### Complete native failure and follow-up scope

The native full suite in `hoa-native-audit-v0qqMG` completed on MySQL 8.4.9 with **1,042 tests / 11,484 assertions, 6 errors, 9 failures and 4 skips**, PHPUnit exit 2. The runner failed and shut down its own verified instance (shutdown exit 0). This is **Failed**, not native acceptance. Source changed during the run, so it also cannot establish frozen-candidate acceptance; no after-manifest was produced because the test command had already failed.

Findings from the completed JUnit:

- Two RBI errors are real property-search SQL failures: Filament treated a dotted relationship search column as a JSON expression on a nonexistent `household` column. A local explicit `whereHas` query now targets the related household's block/lot fields. A new regression requires the matching member to appear and an unrelated property to remain excluded for each field.
- Three phone errors expose a schema mismatch: supported legacy `+63` values do not fit `users.contact_number` (11 characters). An additive local migration widens only that column to 20 without rewriting rows or relaxing new-input validation. Its rollback refuses to narrow when any saved value exceeds 11; populated upgrade and refusal tests were added. This migration is undeployed.
- Six strict snapshot comparisons differed only because native JSON storage canonicalizes key order/serialization. Baselines now come from the persisted record before the tested edit; strict comparisons still require the stored snapshot/template attributes to remain unchanged, and certificate PDF-byte checks remain intact.
- One query-log assertion assumed SQLite double-quoted identifiers. It now normalizes identifier quotes while retaining bounded-query and exact selected-attribute privacy checks.
- The long-roster fixture inserted a 190-character street into the actual 100-character column. It now uses a valid 95-character street and retains the 13 long member names and continuation-page assertions; no application column was widened for this fixture.
- The RBI header assertion rejected additional restrictive cache directives even though `private` and `no-store` were present. It now checks those directives and explicitly rejects `public`, rather than requiring a weaker exact string.
- One schedule-lock test timed out in its child worker during the full run. Its earlier standalone all-18 run passed. The timeout remains unresolved until isolated reproduction/rerun; it is not dismissed as an environment issue.

The four native skips were the Windows POSIX permission case and three existing SQLite-only transactional missing-schema tests. The latter three must not drop tables inside MySQL fixture transactions because DDL commits implicitly. They now simulate only the missing-table availability probe on MySQL, exercising the real UI/routes/files; SQLite retains actual missing-table DDL. Passing such a probe test is not a physical native missing-schema recovery rehearsal. The runner still rejects unexpected full-suite skips; the POSIX case still requires non-root Linux execution.

Expanded isolated focused evidence before these newer fixes: `hoa-native-audit-pDLlFO`, **28 tests / 180 assertions, no errors/failures/skips**, exit 0. It includes four ApplicationConfiguration cases (including health), unlike the preceding 24-case subset. Before/after candidate hash matched `892e6f0e06009d5632038be70d6672dc4d9b7cd4a96b99fb5415044e6b8eeaeb`. This is not a rerun of the subsequent native findings.

Browser result correction: `hoa-alert-browser-interface-seNPlM` has a completed **Firefox pass** for the actual concern workflow. Its WebKit case completed the database workflow but failed the strict no-page-errors assertion. Trace metadata identified cancelled dashboard `__lazyLoad` requests and a cancelled chart module import, not failed inquiry mutations. Later `RB2qeA` also recorded a ResizeObserver error. Defensive notification-dismissal cleanup is not established as the cause or cure of these errors, and no broad error suppression was added. The `n0kKnW` retry stopped at an ambiguous Admin Edit locator (nine links to the same record); the locator was corrected to the actual accessible Edit action for another retained retry. Normal-navigation success would not erase the separately observed fast-navigation finding.

Latest completed combined tooling: **27/27 passed**. Production asset build completed with 129 modules, exit 0; both hero-image paths warned about by Vite exist under `public/images` and remain runtime references, not confirmed missing assets. All assets remain local. SEC-01 closure, trusted collection, provider delivery and production deployment remain **Blocked**.

### Native repairs verified on the stable source candidate

The first native follow-up (`hoa-native-audit-1wWuBr`) retained **214 tests / 1,689 assertions, 1 error and 3 failures**, exit 2. The new missing-schema simulation exposed a test-double error: a constructor-less schema partial mock lost its database connection. It now proxies the existing builder and overrides only the availability probe, preserving real connections and other methods. A schedule/complaint worker also reproduced the buffered-readiness issue. This failed run is retained; source changed during it, so it was never stable-candidate acceptance.

`ProcessReadiness` now reads accumulated stdout with a bounded deadline and requires the ready worker still to be running under the parent lock. This handles both previously buffered and split tokens without increasing database lock timeouts or removing the race. Its standalone tests passed **3 tests / 4 assertions**, including rejection of stderr-only/terminated workers.

The corrected fixed native regression profile (`hoa-native-audit-Lp4io4`) passed **214 tests / 1,700 assertions, zero errors/failures/skips**, PHPUnit and runner exit 0, 7m03s test runtime. Both source manifests match `7bbbc86b3b5b2aba6b4f90790849f296b881c2f4902f6dc275a1fe87ccb46614`. Native identity is MySQL 8.4.9, fresh migrations passed, and verified-instance shutdown exited 0. This covers all implicated classes, including Form B property lookup, both contact-preservation HTTP paths, SMS identity compatibility, populated contact upgrade/unsafe rollback, persisted JSON invariance, bounded household selection, receipt setup paths and all four schedule/complaint races. It is diagnostic evidence, not independent release acceptance.

An additional focused SQLite run (`hoa-native-audit-hwrqem`) passed **30 tests / 193 assertions**, no errors/failures/skips, exit 0, with matched source hash `e9253b9ce391313edd0cb86a3938afa73c68a1d5bf2be9ec1d217da9cb40e86b`. It predates the final schema-proxy adjustment and does not substitute for its native rerun. The tooling run again passed **27/27**; scoped Pint, PHP lint and `git diff --check` passed. Composer locked audit reports zero advisories/abandoned packages and npm reports zero vulnerabilities; neither scan certifies host or dependency-file integrity.

The final WebKit retry (`hoa-alert-browser-interface-UtVYaz`) failed after 5.8m at the strict empty-page-error assertion. Resident inquiry/complaint creation, private-file denial, staff note/status, admin closure/audit, resident-only visibility and responsive-width checks completed and were recorded before that assertion. Dashboard request cancellations and a ResizeObserver error remain open; there is no successful WebKit acceptance and no generic console-error suppression.

The complete profiles on the source candidate above are `hoa-native-audit-fRPw6s` (SQLite) and `hoa-native-audit-1ijzPW` (native). Their completed commands, JUnit counts, skip reasons and before/after hashes are recorded below. Public build assets and dependencies are outside the source-manifest hash and require separate reviewed artifact checks before any eventual release.

### Completed SQLite suite and isolated build

`node scripts/run-native-audit.mjs --sqlite` completed in `hoa-native-audit-fRPw6s`: **1,047 tests / 11,493 assertions, zero errors/failures/risky tests, 19 skips**, PHPUnit and runner exit 0. PHPUnit runtime was 14m56.727s, peak memory 190 MB. Both source manifests match `7bbbc86b3b5b2aba6b4f90790849f296b881c2f4902f6dc275a1fe87ccb46614`, the same source candidate as the passing 214-case native regression. This is the first completed full SQLite rerun after the lifecycle, property-search, phone-width and readiness fixes; prior failed runs remain preserved.

All 19 skip entries were retained in JUnit and console output: 18 native row-lock cases and the Windows POSIX permission case, matching the individual ledger above. Read-only local infrastructure inventory found no Docker executable and `wsl --list --quiet` reported that WSL is not installed. No Linux distribution, service or container runtime was installed or started. The non-root Linux permission requirement remains **Not tested**, not waived or passed.

Build checks were repeated without browser acceptance running. The normal `npm run build` exited 0 (129 modules). An additional Vite API invocation used an empty private environment directory and the OS-only child-process allowlist, excluding workspace `.env` loading and inherited provider credentials. It exited 0 in `hoa-audit-build-p4IUkh`; manifest SHA-256 is `6371e59ec6c6c1acd3e98536b25fe63fcc7f5755bc4cead83fc5a9adf4ffe57e`, matching the normal build. The preceding `hoa-audit-build-Ezu0FE` retained an exit-1 launcher quoting error before Vite started; it is not build acceptance. Both runtime hero-image warnings remain disclosed and both local image files exist. Process/environment isolation does not establish host trust.

The completed native suite in `hoa-native-audit-1ijzPW` and repeated Chromium RBI/dues/map scenarios in `hoa-alert-browser-interface-dc1vKl` are recorded next. No production application files, schema, records, credentials, queues or notifications have been changed by these local runs.

### Completed native suite and final release decision

`node scripts/run-native-audit.mjs --full` completed in `hoa-native-audit-1ijzPW` on **native MySQL 8.4.9**: **1,047 tests / 11,602 assertions, zero errors/failures/risky tests, one skip**, PHPUnit and runner exit 0. PHPUnit runtime was 43m37.295s, peak memory 192 MB. Fresh migrations and actual-server preflight exited 0; both source manifests match `7bbbc86b3b5b2aba6b4f90790849f296b881c2f4902f6dc275a1fe87ccb46614`. Completed JUnit independently contains all **18 MySql concurrency cases with zero skips**, including corrected schedule/complaint synchronization and certificate idempotency. The sole skip is the documented unreadable-font POSIX case, environment-inapplicable on Windows and still Not tested on non-root Linux.

The runner shut down its verified native instance with exit 0. Bounded loopback checks subsequently found the three native ports used by the follow-up runs closed; no existing service or unrelated process was stopped. Disposable databases/artifacts were retained. No tests are left running by this continuation.

`node scripts/run-interface-browser-checks.mjs --rbi-updates --project=chromium` completed in `hoa-alert-browser-interface-dc1vKl`: **4 passed**, exit 0, 2.7m. Assertions exercised Form B PDF response/access, Form C preview and incomplete-review blocking, the selected-resident/year dues modal with 12 monthly rows, Escape/focus return, mobile overflow and English/Filipino map/directions labels. Manual inspection of four captured desktop/mobile light/dark images confirms readable dues text; narrow tables scroll within the modal rather than the page. The fixture has no assessed charges, so these screenshots do not prove arithmetic for paid/penalty scenarios. Google Maps and other external images were intentionally blocked by the browser network guard; map pin accuracy/live third-party rendering was not accepted from these screenshots.

The stronger-isolation Vite build's 25 manifest-referenced files were checked for safe paths, existence and SHA-256; none was missing (1,698,636 bytes total). Individual hashes are retained privately in `hoa-audit-build-p4IUkh/assets.json`, with the manifest hash above. Final scoped PHP formatting and `git diff --check` exited 0. All source, migrations and assets remain undeployed. Before any eventual rollout, compare the actual production schema and source against this reviewed candidate; do not apply the contact-width change over an unrelated/custom wider column without review.

**Release decision: Blocked.** Complete local PHP suites now have no errors, failures or risky tests, but SEC-01 has no independent closure, trusted sensitive-file/log investigation and backup/key recovery proof remain outstanding, WebKit acceptance is failed, the non-root Linux case is unexecuted, and the broader cross-role actual-UI matrix above is incomplete. A source scan, fake notification, passing route smoke or these unrecovered-workstation results cannot satisfy those gates. No production SSH application update is authorized until independent recovery and all release-readiness requirements are verified.

### Dashboard navigation reproduction and project acceptance

The continuation added two guarded browser profiles to the existing disposable runner: `--dashboard-audit` and `--projects-audit`. Both use a fresh private SQLite database, storage, caches and synthetic accounts, with array mail and disabled SMS. External browser requests remain blocked. Application source and built assets were not changed in this continuation; comparison with the completed native suite's source manifest found changes only in diagnostic scripts and tests. The complete native/SQLite results above remain evidence for their named candidate, not a newly frozen release candidate.

`node scripts/run-interface-browser-checks.mjs --dashboard-audit --project=webkit` completed in `hoa-alert-browser-interface-CB0NEJ`: **3 passed, 3 failed**, exit 1, 7.0m. Each role used the actual sign-in and sidebar navigation. Settled cases loaded the initial lazy widgets, required actual chart instances, and resized to 390/768/1440px before leaving the dashboard.

| Scenario | Result | Evidence |
|---|---|---|
| Resident immediate navigation | Passed | No captured script errors in this bounded case. |
| Resident settled navigation and resize | Passed | No captured script errors in this bounded case. |
| Staff immediate navigation | Passed | No captured script errors in this bounded case. |
| Staff settled navigation and resize | Failed | Livewire fetch error during navigation. |
| Admin immediate navigation | Failed | Livewire fetch error during navigation; diagnostic events include cancelled same-origin requests. |
| Admin settled navigation and resize | Failed | ResizeObserver loop warning during dashboard hydration and Livewire fetch errors during navigation. |

Private trace attachments retain error stacks, phases, response status/body-completion metadata and failed-request paths without copying business payloads into this report. Some navigation errors say “access control checks,” while matching requests are reported as cancelled; successful same-origin Livewire responses also completed. This does **not** establish a server CORS-policy defect or justify changing access-control headers. UI-02 remains unresolved, and neither page errors nor failed cases were filtered out. No vendor files were edited.

The expanded project browser scenario asserts actual creation, image retention, publication/public visibility, cancellation without writes, explicit unpublication, recoverable archive and audit history. Its initial Chromium run in `hoa-alert-browser-interface-dX8O36` **failed both cases**: desktop timed out waiting for dashboard network-idle before Projects, and mobile did not observe the create modal. A desktop retry without the network-idle wait (`hoa-alert-browser-interface-wqIfum`) also **failed** to observe that modal. Neither run establishes project CRUD acceptance. The harness now explicitly completes initial dashboard hydration before navigation and waits for the Projects client to initialize; immediate dashboard departure remains a separate strict scenario above.

The guarded focused PHP profile now includes `ProjectPublicationTest`. `hoa-native-audit-kvy4Vl` passed **44 tests / 293 assertions**, zero errors/failures/skips, exit 0, 45.271s, 124 MB. Before/after source hashes matched `f75b3e542950cb3672c59338c704a393af79a5fb248b94f350fb14933b8dc055`; the later browser-readiness change is outside that named candidate. Existing tooling passed **27/27**, and scoped Pint, JavaScript syntax and diff checks exited 0. These backend regressions do not substitute for the failed actual-browser create action.

With the explicit hydration/readiness checks, the Chromium **390px project scenario passed** in `hoa-alert-browser-interface-H4lWQJ`, runner exit 0, 3.1m. Actual UI operations created a Planned/private project, published it as Completed, cancelled an unpublication edit without changing persisted state, explicitly unpublished it as In Progress, cancelled archival, and then archived it. Read-only assertions against the disposable database verified the saved values, retained archived row and `Project.deleted` audit entry; a separate guest HTTP context verified public visibility changed only when appropriate. The test observed the required feedback and no page errors during the project interactions. Dashboard errors are covered by the independent strict profile, not hidden by this project's post-login listener. The mobile case deliberately has no uploaded image. Its screenshot confirms the confirmation checkbox, live counters and readable form fit the narrow modal; the footer is reached by scrolling. This narrows the earlier create-modal failures to a repaired diagnostic-readiness path for this case, not a demonstrated application fix.

The interface runner now directs future Playwright HTML reports into each private run directory as well as traces/results, avoiding the shared default report directory. Earlier synthetic trace directories and failed outputs remain retained; no incident evidence or business data was removed.

The matching **1280px Chromium project scenario passed** in `hoa-alert-browser-interface-rTWTSf`, runner exit 0, 3.8m. It additionally uploaded a valid WebP image through the real form and verified that one image record remained after subsequent edits and archival. The same database, guest-publication, cancellation, archive/audit and strict project-interaction page-error assertions passed. Both desktop and mobile confirmation screenshots were inspected; text and confirmation controls are readable and modal content stays inside the viewport. This closes QA-02's bounded Chromium readiness/CRUD gap, not the other-engine, theme/localization or whole-system acceptance matrix. No project application behavior was changed to make these checks pass.

Final focused rerun after the diagnostic changes: `hoa-native-audit-reacrO`, **44 tests / 293 assertions**, zero errors/failures/skips, runner exit 0, 1m20.235s, 124 MB. Before/after source hashes both match `6105ded9d9cb77efaddc9d04c15a350264fe50224445b40967dda146d76dc872`. The source guard scanned 1,084 files without a known-loader finding; this is not host clearance. Final tooling again passed 27/27; scoped Pint, PHP/JavaScript syntax and diff checks passed. All browser/diagnostic child runs finished, and no isolated interface PHP server was left running. No asset build was repeated because application source and assets were unchanged.

SEC-01 remains open. No SSH connection, production deployment, production record mutation, real notification or default-queue processing was performed. Independent recovery/sign-off, trusted upload/history investigation, non-root Linux permissions, unresolved browser failures and the remaining cross-role workflows still block release.
