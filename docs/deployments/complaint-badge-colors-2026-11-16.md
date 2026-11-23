# Complaint badge colors — 2026-11-16

## Change

- Complaint Category badges are neutral gray; Priority uses Low gray, Medium blue, High amber, Urgent red.
- Applied to the Admin/Staff complaint table, the resident complaint resource, and the legacy resident complaints list. Existing semantic Status colors remain unchanged. Announcement-category badges and workflows are untouched.
- No database or business-data changes.

## Verification

- `php artisan test tests/Unit/StatusColorTest.php tests/Feature/ComplaintPermissionsAndReopeningTest.php`: passed (33 tests, 116 assertions).
- Production asset build passed. Vite emitted the existing unresolved runtime image references `/images/southville-community-hero.webp` and `/images/hoa-hero.webp`.
- `git diff --check` passed. Scoped Pint `--test` reports only the existing `fully_qualified_strict_types` and `ordered_imports` preferences in the two complaint table files; the new helper and unit test pass Pint.
- Production PHP syntax checks passed and Blade views were cleared/re-cached.
- Read-only production HTTP checks: `/up` 200, `/portal/complaints` 302 (expected authentication redirect), existing app CSS 200.

## SSH rollout

- Deployed on 2026-11-16 to `/home/u130796816/domains/southvillehoams.com/public_html` using narrow guarded edits to preserve production-specific UI code.
- Private backup: `/home/u130796816/.hoa-deploy/complaint-badge-colors-20261116/before.tar.gz`, mode 0600, SHA-256 `b535af27dc77598df98010aaac4555ff2ddb7aaf8dcc87b38bc64b77a868f195`; parent deployment directory is mode 0700.
- Deployed file hashes:
  - `app/Support/StatusColor.php`: `059f9f23953fc24dca9424624175550c0c4a94ae4c8a40d6cde90cf5979483ca`
  - `app/Filament/Resources/Complaints/Tables/ComplaintsTable.php`: `670591b822eba6ff9ebd359e6b9243e33d55a23a0961f933a6de340333168234`
  - `app/Filament/Homeowner/Resources/Complaints/ComplaintResource.php`: `cc1b4213e20551861da73464130a0d1912b500deec2a0a02834e43d5cb33c89f`
  - `resources/views/portal/complaints/index.blade.php`: `1ac833836b3ca090e43f29d236d8e74df96e2db8d998c843b1783a5d6b50d390`
- Existing compiled status-color CSS was already deployed and hash-verified in the prior status-color release; this change required no asset or manifest update.
- No production records, settings, queues, cron jobs, or notifications were changed. No database backup was needed.

## Rollback

Compare current sources to this release before restoring. Restore the four files from the private `before.tar.gz`, then run `php artisan view:clear` and `php artisan view:cache`. No database or asset rollback is required.
