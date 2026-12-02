import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 60000 });
for (const [locale, width] of [['en', 390], ['fil', 1280]]) {
    test(`service request create and edit redirect ${locale} ${width}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires isolated interface fixtures.');
        test.setTimeout(360000);
        page.setDefaultTimeout(60000);
        const dictionary = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = text => dictionary[text] ?? text;
        const subject = `Navigation ${locale}`;
        const changeLocale = value => page.evaluate(async locale => (await fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) })).status, value);
        await page.setViewportSize({ width, height: 900 });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        await page.goto('/login');
        await page.getByLabel('Email address').fill('admin@alerts.example.test');
        await page.locator('input[type="password"]').fill('AlertFixture!2026');
        await page.locator('button[type="submit"]').click();
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
        await page.locator('.swal2-confirm').click();
        await page.waitForURL(url => url.pathname === '/admin');
        expect(await changeLocale(locale)).toBe(200);
        try {
            await page.goto('/admin/service-requests/create');
            await page.locator('.fi-select-input-btn').first().click();
            await page.getByRole('option').filter({ hasText: /Alert .*Resident/ }).click();
            await page.locator('[id$=".request_type"]').selectOption('Certificate of Residency');
            await page.locator('[id$=".subject"]').fill(subject);
            await page.locator('[id$=".details"]').fill('Synthetic navigation details.');
            await page.getByRole('button', { name: t('Create'), exact: true }).click();
            await expect(page.locator('.swal2-popup')).toBeVisible();
            await page.locator('.swal2-confirm').click();
            await expect(page).toHaveURL(/\/admin\/service-requests$/);
            await expect(page.locator('.swal2-popup')).toHaveCount(1);
            await expect(page.locator('.swal2-popup')).toContainText(t('Service Request Submitted Successfully!'));
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `request-created-${locale}-${width}.png`), fullPage: true });
            await page.locator('.swal2-confirm').click();
            await page.reload();
            await expect(page.locator('.swal2-popup')).toHaveCount(0);
            const row = page.getByRole('row').filter({ hasText: subject });
            await row.getByRole('link', { name: t('Edit'), exact: true }).click();
            await expect(page).toHaveURL(/\/admin\/service-requests\/\d+\/edit$/);
            await page.waitForLoadState('load');
            await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true'
                && window.Livewire?.all().length > 0);
            await page.locator('[id$=".details"]').fill('Updated synthetic navigation details.');
            await expect(page.locator('[id$=".details"]')).toHaveValue('Updated synthetic navigation details.');
            await page.getByRole('button', { name: t('Save changes'), exact: true }).click();
            // Navigation must happen before acknowledging the success dialog.
            await expect(page).toHaveURL(/\/admin\/service-requests$/);
            await expect(page.locator('.swal2-popup')).toHaveCount(1);
            await expect(page.locator('.swal2-popup')).toContainText(t('Service Request Updated Successfully!'));
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `request-updated-${locale}-${width}.png`), fullPage: true });
            await page.locator('.swal2-confirm').click();
            await page.reload();
            await expect(page.locator('.swal2-popup')).toHaveCount(0);
            const db = spawnSync('php', ['artisan', 'tinker', '--execute=echo App\\Models\\ServiceRequest::where("subject", "'+subject+'")->sole()->details;'], { env: process.env, encoding: 'utf8', windowsHide: true });
            expect(db.status).toBe(0);
            expect(db.stdout.trim()).toBe('Updated synthetic navigation details.');
        } finally {
            expect(await changeLocale('en')).toBe(200);
        }
    });
}
