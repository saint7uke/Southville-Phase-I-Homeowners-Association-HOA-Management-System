# Certificate approval feedback — 2026-11-16

## Deployment

Deployed the approval-action feedback fix to Hostinger over host-key-verified SSH.

- A successful table approval now produces one success notification after the domain action commits. The table refresh reflects `Approved`, removes the Approve action, and exposes the next certificate action.
- Validation failures show the specific domain message; unexpected failures are logged and show a safe retry message. Neither path emits success.
- Existing staff/admin permissions, dues eligibility lock/check, approval transaction, and audit behavior are unchanged.
- Preserved the production's existing icon-only Approve/Reject styling. The release did not overwrite unrelated source styling differences.
- Deployed one PHP source file and English/Filipino JSON translations. No asset build, migration, cache rebuild, database backup, or production record change was needed.

## Verification

- `php artisan test --filter=ServiceRequestEditingTest` — 13 passed, 1 skipped (Cohabitation rendering prerequisite unavailable), 249 assertions.
- `php artisan test --filter=CertificateDuesEligibilityTest` — 23 passed, 74 assertions.
- Pint, translation JSON parsing, and `git diff --check` passed.
- Deployed PHP passed `php -l`; deployed source and translations matched the reviewed release SHA-256 values.
- Read-only HTTP checks: `/up` returned 200; `/login` returned 200; `/admin/service-requests` redirected to login (200 after redirect). Authenticated production approval was not exercised to avoid changing a real request.

## Backup and rollback

Private backup directory: `/home/u130796816/.hoa-deploy/approval-feedback-20261116` (directory mode 0700; backup mode 0600).

- `before.tar.gz` SHA-256: `972e949bd4c6eeba007d08fc948bd82e3ad1186cd12e0df71892f2e42ee1fbc1`
- `release.tar.gz` SHA-256: `cbbb09adf5a829eec47b7af9abe5ef02450dcd9aa9aee9b225298565b37752e5`
- Post-deploy SHA-256 — `ServiceRequestsTable.php`: `e4d2b904aea0ce6b2fa00862de9ee3403159700bb58881c0079186d62689de13`
- Post-deploy SHA-256 — `lang/en.json`: `e6655196755d170d052d3dac8b835a4f3c031ad0478755c02620ca06b2f21400`
- Post-deploy SHA-256 — `lang/fil.json`: `467829675e5fb79f8734e1785b913b8d0c45b2f5f4d4f5c644f250940e26c982`

Rollback by extracting `before.tar.gz` over the three affected paths. No database rollback or cache operation is required.
