# Projects single picture and description counter

Owner-requested Projects update deployed on 23 November 2026. SEC-01 and existing operational-readiness failures remain open; no closure flag or security attestation was changed. This narrow owner-directed rollout is not independent recovery clearance.

## Behavior

Projects accept zero or one optional picture per save, with the existing 15 MB, JPEG/PNG/WebP, dimension, private-storage and metadata-stripping safeguards. A successful replacement records a new image and atomically changes a nullable `primary_image_id`; previous image records/files remain private history. Other edits leave the picture unchanged. Legacy projects use the oldest image until explicitly replaced.

The landing page exposes only the effective primary picture. Public requests for older images return 404, while existing authorized project managers retain history access. Client-supplied primary-image references are prohibited and cross-project references cannot expose another project's picture. Publication, completion-status, archive and permissions rules remain unchanged.

Normal description fields use the existing live Unicode `n/255` counter. Legacy over-limit descriptions show the true count and a translated warning without clipping; only an exactly unchanged legacy value retains its exception. Modified descriptions must pass the server's 255-character limit.

The additive migration does not rewrite existing projects or delete image records/files. Its rollback refuses to remove the column once a primary reference is in use.

## Verification

The final SQLite focused run `hoa-native-audit-mSJrlc` passed 53 tests / 248 assertions, no failures/errors/skips, with before/after candidate inventories retained privately. The original rollback assertion compared an unsynchronized model's attributes to a freshly loaded record and failed in both initial SQLite/native runs; it was corrected to compare fresh database state. Original failures are retained separately (`hoa-native-audit-MTkngL`, `hoa-native-audit-JOw5Rr`).

Nine final isolated counter browser checks passed across Chromium, Firefox and WebKit: Unicode typed/pasted boundaries, unmodified legacy values above 255, and a reused textarea switching safely between legacy and normal modes. The production build passed after that final JavaScript refinement; existing runtime hero-image references produced build-time warnings and remain external to bundled assets. Targeted Pint, PHP syntax and four native-runner guard tests passed.

Actual Chromium project CRUD passed at 1280px and 390px, including the counter, single-file upload and edit preview. Final native MySQL 8.4.9 (`hoa-native-audit-tqO9QD`) passed 18 tests / 144 assertions, no failures/errors/skips, including real concurrent replacement and migration/rollback contracts; the owned server shut down successfully. Its before/after candidate hash matches the SQLite run: `703fe2ead5e7843ddab0aff856f2358035bb7561edfa6f178ca8f74285c54d52`. Application PHP did not change afterward; subsequent changes refine/test frontend modal reuse and appearance.

Additional appearance checks initially encountered a local build-order race (manifest temporarily absent while rebuilding) and a five-second assertion timeout waiting for the modal. Those interrupted runs remain under `hoa-alert-browser-interface-ZiikMr` and `hoa-alert-browser-interface-gXfUyN`. The final repeat (`hoa-alert-browser-interface-0hDWSx`) passed all four English/Filipino light/dark modal checks, including keyboard focus and no page-wide horizontal overflow. All four desktop/mobile screenshots were visually reviewed. Checks ran after the completed build and used the existing workflow test's 60-second assertion bound, without suppressing page errors or weakening product assertions. The actual CRUD run is retained under `hoa-alert-browser-interface-8dKV5d`. All tests use synthetic accounts, isolated databases/storage and disabled real delivery. These are local diagnostics, not independent recovery acceptance; a complete application suite and authenticated production CRUD were not rerun for this scoped change.

## Private staging and deployment

Local staging: `C:\Users\bargo\AppData\Local\Temp\hoa-project-single-20261123`.

Production private staging: `/home/u130796816/.hoa-private/backups/projects-20261123-c8134f2e`, mode 0700. The payload contains 20 files: reviewed source/migration, merged English/Filipino translations and changed build artifacts/manifest. Unrelated SEC-01 preparation files are excluded. Production-specific translation entries are retained, and frontend source checksums matched the expected baseline.

Final payload SHA-256: `3106e7a997a111e16b0e3ac1496ae5c10a629358672cd04bd8d2b0e36c717ccf`. The earlier staged archive is superseded and was not activated.

The guarded helper verifies baseline/payload hashes, holds the existing email/SMS process locks, backs up affected source/configuration/assets and the database privately, enters maintenance, applies only the named additive migration, installs assets before the manifest, refreshes compiled views and leaves maintenance. It verifies existing project/image records and all 115 baseline default jobs remain unchanged. No worker/scheduler, test notification, production project or upload is created during verification.

Activation returned exit 0 with 20 installed-file checksums verified, protected configuration unchanged, project/image rows unchanged apart from the new nullable schema column, and all 115 baseline default jobs unchanged. The named migration is recorded as batch 21, Ran. Existing production-specific translation entries were retained. No old image record or file was deleted.

| Private artifact | SHA-256 |
| --- | --- |
| Compressed database backup | `eb221a856708f905e1d7bbbadd64c4fc8cb150daa545c31672e959a84abc2f37` |
| Deployment manifest | `af89f25001ccde8706f4a452b154c210236a85a7c339ae4c34353f3bb3eb0b8d` |
| Deployment/rollback helper | `51058cab4b0907913754c2ca16e6faf7b15c8784a39beabba957f854fb69eea0` |

Database dump/compression integrity checks passed; this is not a disposable restore rehearsal. Sensitive backups, queue hashes and configuration remain private and outside Git.

The initial pre-deployment health probe deliberately found the not-yet-implemented one-picture goal unsatisfied: two public projects exposed three pictures. Its original result is retained. The explicit baseline reference passed 12 availability/access checks while recording that observation. After deployment, all 37 checks passed: two public projects now expose at most one picture each, both current pictures return 200, the formerly public non-primary picture returns 404, all 25 referenced build assets return 200, protected Admin routes redirect to authentication, and both temporary-upload URL prefixes remain 403. Runtime hero images also return 200. No protected resident documents were fetched.

The read-only release check still returns exit 1, `ready=false`: public default storage and existing operational/security attestations remain unresolved. Private document and temporary-upload configuration checks still pass. No release-check logic or attestation was weakened.

## Rollback boundary

Before any primary references are used, the guarded source rollback is:

```sh
/opt/alt/php83/usr/bin/php /home/u130796816/.hoa-private/backups/projects-20261123-c8134f2e/deploy.php rollback
```

It refuses later file changes or non-null primary references. Once replacements exist, use a reviewed fix-forward or retain the new model/controller visibility protections: restoring the old gallery controller could publicly expose retained history. Do not force an old full-source restore. Leave the additive column and image history intact; never restore the database over live transactions or purge queues for a code rollback. New hashed assets remain inert when no longer referenced.
