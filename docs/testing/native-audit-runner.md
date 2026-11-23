# Native audit runner

The runner supplies isolated diagnostic evidence, not SEC-01 clearance or permission to deploy. Production is never a fallback target.

```text
node scripts/run-native-audit.mjs --races
node scripts/run-native-audit.mjs --full
node scripts/run-native-audit.mjs --sqlite
node scripts/run-native-audit.mjs --focused
node scripts/run-native-audit.mjs --native-regressions
```

The Windows native profiles use MySQL Community Server 8.4 from `C:/Program Files/MySQL/MySQL Server 8.4/bin` (or explicit `HOA_NATIVE_MYSQL_BIN`). They initialize a new private temporary directory, choose a loopback port, verify the server datadir and actual native version, create a database-scoped test user, and invoke `hoa:verify-native-mysql` before migrations. No Windows service, existing datadir, `.env` or production credential is used. Shutdown targets only the created instance; diagnostic files are retained.

Client calls use both `--no-defaults` and `--no-login-paths`, with explicit loopback host/port/user, so personal MySQL login-path credentials are not consulted. The 8.4.9 clients accepted these flags in bounded read-only probes. Windows temporary-directory ACLs include the owner, administrators/system and runtime principals; these are not an independently trusted owner-only evidence vault. Store no real production data or credentials in diagnostic artifacts.

The database name `hoa_sms_tests_certificate_dues_tests_<12 hexadecimal characters>` satisfies both specialized race-test guards. The `--races` profile requires all 18 cases with no skips. The Windows `--full` profile permits only the documented POSIX unreadable-file test skip; unexpected skips fail the runner. The POSIX test still requires a separate non-root Linux execution. SQLite records its intended-environment skips separately and is never native DB acceptance.

`--focused` uses SQLite for a fixed, no-skip regression set covering diagnostic environment guards, RBI review labels/reporting, health, migration/commit lifecycle repairs and the loopback SMTP catcher. It does not accept arbitrary commands or production targets and never substitutes for the complete suites.

`--native-regressions` uses a newly created native instance with the same identity and database guards. Its fixed filter covers classes implicated in the complete native failure, including RBI/property lookup, phone preservation, JSON snapshot invariance, receipt setup fallback and the schedule/complaint races. It requires zero skips and does not replace `--full`. Diagnostic environment directories contain a newly created empty `.env`; the workspace file is never copied or modified.

Each run has separate storage, view/config caches, synthetic keys, queues and artifacts. SMTP defaults to an array transport, external mail configuration is disabled, and SMS uses disabled delivery and dummy credentials. Feature tests reject unexpected Laravel HTTP calls; tests requiring provider behavior must fake it explicitly. The synthetic SMTP integration case binds a catcher to loopback and accepts only `@audit.example.test` recipients, not real delivery destinations.

The updated runner also supplies a guarded `HOA_ISOLATED_ENV_PATH` under its private run directory. Laravel and inherited CLI workers use that empty environment directory instead of reading the workspace `.env`. Diagnostic children inherit only an OS/runtime allowlist, never provider secrets, SSH agents, GitHub tokens or alternate PHP configuration. Route/event/package/service manifests are private as well. The opt-in is rejected outside CLI/CLI-server testing/local runtimes and the exact temporary-run path pattern; normal production bootstrap is unchanged when unset. Earlier runs with delivery overrides but without this guard are retained as earlier-isolation diagnostics, not relabeled as having this stronger isolation.

This is configuration/process isolation, not an OS sandbox or recovery of a compromised workstation. Windows drive prefixes are registered only within this guarded runtime so Laravel does not resolve private cache paths relative to the repository. Font preflight requires its complete JSON success payload as well as exit 0; an exception rendered by a CLI bootstrap cannot be mistaken for success. PHPUnit event logs are streamed privately so interrupted runs retain progress, while JUnit remains the authoritative completed result. Network shutdown is permitted only after the created native instance's datadir is verified.

Licensed fonts are required: Arial, Times New Roman Bold and Calibri. Overrides use `HOA_TEST_CERTIFICATE_COHABITATION_FONT`, `HOA_TEST_CERTIFICATE_RESIDENCY_FONT`, and `HOA_TEST_CERTIFICATE_BUTAW_FONT`. Do not distribute proprietary fonts or substitute a face to obtain a green run. Linux CI now fails on skips; approved private font provisioning and its negative fixtures are prerequisites, not silently skipped acceptance.

Retain `report.json`, per-command logs and JUnit files under the printed private run directory. Reports identify local results as `unrecovered-workstation-diagnostic-only`. Capture the complete reviewed worktree, including untracked source, for final acceptance; the Git HEAD alone does not identify this dirty candidate. Never commit session-bearing browser traces, document contents or credentials.

Run builds outside browser acceptance so the asset manifest cannot change mid-scenario. Existing fixture databases and application queues must never be passed to this runner. Irreversible migration contracts must be respected; disposable-schema recreation is not proof that populated rollback is safe.
