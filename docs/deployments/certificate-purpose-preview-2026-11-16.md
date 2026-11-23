# Certificate purpose and preview flow — 2026-11-16

## Change

- Residency request Subject is now the concise purpose printed on the certificate. Description remains available for HOA review and is not used as the printed purpose.
- Residency purpose submissions are validated against the approved layout’s registered font and actual field dimensions. Renderer checks remain in place for previews and issuance, including older requests and changed templates.
- The service-request list no longer offers a premature draft Preview action. Staff enter certificate preparation first; the old Residency request-preview URL now redirects to the preparation form without rendering a PDF. Cohabitation guidance and access controls are retained.
- Added English and Filipino labels, guidance, and field-specific validation text. No schema or business-data changes.

## Local verification

- Focused test command:
  `php artisan test tests/Feature/ServiceRequestPreviewApprovalTest.php tests/Feature/CohabitationRequestGuidanceTest.php tests/Feature/CertificateDuesEligibilityTest.php tests/Feature/AdminServiceRequestCreationTest.php tests/Feature/ServiceRequestMailEligibilityTest.php tests/Feature/IntegratedResidencyCertificatesTest.php tests/Feature/OriginalResidencyTemplateTest.php`
- Result: **100 passed, 1 skipped, 760 assertions**. The skip is the existing Cohabitation-rendering prerequisite case in `IntegratedResidencyCertificatesTest`; Residency rendering and request tests passed.
- Targeted Pint checks, English/Filipino JSON parsing, and `git diff --check` passed.
- `npm.cmd run build` passed. Vite reported the existing unresolved runtime image references `/images/southville-community-hero.webp` and `/images/hoa-hero.webp`; those remain runtime URLs and are unrelated to this change.
- The production bundle updates the app entry and its three imported chunks. The release manifest was merged with production’s existing manifest so unrelated asset entries were preserved.

## SSH rollout

Deployed to Hostinger using the verified SSH host key on 2026-11-16. The release contains nine PHP files, two translation JSON files, the legacy request form and its app entry, four matching JS assets, and the narrowly merged manifest. The existing production icon-only styling of Approve/Reject was preserved; the table change removes only the Preview action.

- Private backup directory (mode 0700): `/home/u130796816/.hoa-deploy/certificate-purpose-preview-20261116`
- Pre-deployment source and complete `public/build` backup: `before.tar.gz`, mode 0600, SHA-256 `df5d6417dcdf3f04ab837b05c2f36000f7488f3ae315a0532dee63040e3d746b`
- Reviewed release archive: `release.tar.gz`, mode 0600, SHA-256 `3bcec59403622e3e6f0d9dd0cadc74f208fc516a330230e42909feb6f59e9825`
- The deployed table source was prepared from the production copy, removing only the approved-request Preview action. This retained its production button styling and approval implementation.
- Deployed PHP passed `php -l`; production manifest parses and every app dependency resolves. Deployed source, translation, and asset SHA-256 values matched the staged release. Blade views were cleared and rebuilt.
- Read-only HTTP checks returned 200 for `/up`, `/`, `/login`, `/homeowner/login`, and all four newly referenced JS assets. The homeowner login page references the new app chunk.
- No authenticated production request, certificate, preview, or resident record was opened or changed. No email/SMS was sent; no queue, cron, `.env`, database, or production business data was changed. A database backup was not needed because this release has no migration or data operation.

## Rollback

First compare current files with the release to avoid overwriting any later changes. Restore the affected application sources, translations, Blade template and complete `public/build` directory from the private `before.tar.gz`, then run `php artisan view:clear` and `php artisan view:cache`. No database rollback is required. The new hashed JS assets may instead be left unused if restoring only the previous manifest.
