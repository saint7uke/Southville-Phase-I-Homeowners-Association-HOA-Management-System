# Create-Another Suppression Deployment — 2026-11-19

## Result

Disabled Filament’s “Create and create another” action system-wide for resource create pages and modal Create actions across Admin, Staff, and Resident panels. The standard Create/Submit action remains available. No migrations, asset changes, record updates, or notification changes were made.

The production `AppServiceProvider.php` matched the local pre-change copy, so the reviewed provider update was deployed atomically without replacing unrelated production code.

## Verification

- Suppression tests passed: 2 tests / 12 assertions, covering all registered resource create pages and modal Create actions.
- Pint passed for the provider and regression test.
- Focused service-request, dues/payment, and user-role regressions passed.
- In the broader regression run, 2 existing `CertificateWorkflowTest` download assertions failed because the requests returned `403` instead of the expected `200` and `404`; the other 41 tests passed. This change does not touch certificate download routes or authorization.
- Production PHP lint and a CLI boot smoke check confirmed create-another is disabled for Admin and Resident pages and modal Create actions.
- Read-only HTTP checks: homepage `200`; unauthenticated `/admin/homeowners/create` redirected to login (`302`).
- Deployed provider SHA-256: `bcf035c98f0c4517f73f1decf2da1c37733db09e189c63737a6decabd9f8032c`.

## Private backup and rollback

Backup directory: `/home/u130796816/.hoa-private/backups/create-another-20261119` (mode `700`). The pre-deploy provider archive is `predeploy-source.tar.gz` (mode `600`), SHA-256 `d17224a1bd20d96fb823549a1fa674dad5b28550376bd07e4b09a27e7020d4e1`.

To roll back, extract the archive into `/home/u130796816/domains/southvillehoams.com/public_html` and run `php artisan view:clear` only if views were separately changed. No database or asset rollback is required.
