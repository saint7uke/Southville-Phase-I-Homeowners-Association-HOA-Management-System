import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 120000 });
for (const [locale, width, theme] of [['en', 1280, 'light'], ['fil', 390, 'dark']]) {
    test(`complaint edit redirects once ${locale} ${width}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires disposable interface fixtures.');
        test.setTimeout(900000);
        page.setDefaultTimeout(120000);
        const dictionary = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = text => dictionary[text] ?? text;
        const query = () => {
            const result = spawnSync('php', ['artisan', 'tinker', '--execute=echo App\\Models\\Complaint::where("subject", "Picture preview fixture")->sole()->toJson();'], { env: process.env, encoding: 'utf8', windowsHide: true });
            expect(result.status).toBe(0);
            return JSON.parse(result.stdout.trim());
        };
        const complaint = query();
        await page.setViewportSize({ width, height: 900 });
        await page.addInitScript(value => localStorage.setItem('theme', value), theme);
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        await page.goto('/login');
        await page.getByLabel('Email address').fill('admin@alerts.example.test');
        await page.locator('input[type="password"]').fill('AlertFixture!2026');
        await page.locator('button[type="submit"]').click();
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
        await page.locator('.swal2-confirm').click();
        await page.waitForURL(url => url.pathname === '/admin');
        expect(await page.evaluate(async locale => (await fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) })).status, locale)).toBe(200);
        await page.goto(`/admin/complaints/${complaint.id}/edit`);
        await page.locator('[id$=".category"]').selectOption('Common Area');
        await page.locator('[id$=".subject"]').fill('');
        await page.getByRole('button', { name: t('Save changes'), exact: true }).click();
        expect(await page.locator('[id$=".subject"]').evaluate(input => input.validity.valueMissing)).toBe(true);
        await expect(page).toHaveURL(new RegExp(`/admin/complaints/${complaint.id}/edit$`));
        expect(query().subject).toBe('Picture preview fixture');
        await page.locator('[id$=".subject"]').fill('Picture preview fixture');
        const remarks = `Reviewed navigation ${locale}.`;
        await page.locator('[id$=".admin_remarks"]').fill(remarks);
        await page.getByRole('button', { name: t('Save changes'), exact: true }).click();
        // The list must load before the success dialog is acknowledged.
        await expect(page).toHaveURL(/\/admin\/complaints$/);
        await expect(page.locator('.swal2-popup')).toHaveCount(1);
        await expect(page.locator('.swal2-popup')).toContainText(t('Complaint Updated Successfully!'));
        expect(query().admin_remarks).toBe(remarks);
        await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `complaint-updated-${locale}-${width}.png`), fullPage: true });
        await page.locator('.swal2-confirm').click();
        await page.reload();
        await expect(page.locator('.swal2-popup')).toHaveCount(0);
    });
}
