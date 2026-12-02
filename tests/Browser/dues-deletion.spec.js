import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 60000 });
for (const [locale, theme, width] of [['en', 'dark', 390], ['fil', 'light', 1280]]) {
    test(`dues deletion feedback ${locale} ${theme}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires isolated interface fixtures.');
        test.setTimeout(300000);
        const dictionary = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = value => dictionary[value] ?? value;
        const fixture = spawnSync('php', ['artisan', 'tinker', '--execute=$s=App\\Models\\DuesSetting::create(["name"=>"Protected browser '+locale+'", "amount"=>"100.00", "frequency"=>"Monthly", "starts_on"=>"2026-01-01", "is_active"=>true]); App\\Models\\DuesObligation::create(["homeowner_id"=>App\\Models\\Homeowner::firstOrFail()->id,"dues_setting_id"=>$s->id,"billing_year"=>2026,"billing_month"=>11,"due_date"=>"2026-11-30","amount_due"=>"100.00","status"=>"Pending"]);'], { env: process.env, encoding: 'utf8', windowsHide: true });
        expect(fixture.status).toBe(0);
        await page.setViewportSize({ width, height: 900 });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        await page.goto('/login');
        await page.getByLabel('Email address').fill('admin@alerts.example.test');
        await page.locator('input[type="password"]').fill('AlertFixture!2026');
        await page.locator('button[type="submit"]').click();
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
        await page.locator('.swal2-confirm').click();
        await page.waitForURL(url => url.pathname === '/admin');
        await page.goto('/admin/dues-settings');
        expect(await page.evaluate(async locale => (await fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) })).status, locale)).toBe(200);
        try {
            await page.reload();
            await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
            const row = page.getByRole('row').filter({ hasText: 'Synthetic monthly dues' });
            await row.getByRole('button', { name: t('Delete'), exact: true }).click();
            const alert = page.locator('.swal2-popup');
            await expect(alert).toBeVisible();
            await alert.locator('.swal2-confirm').click();
            await expect(alert).toContainText(t('Dues settings deletion results'));
            await expect(alert).not.toContainText('<p>');
            expect(await page.locator('.swal2-html-container').evaluate(node => node.children.length)).toBe(0);
            await alert.locator('.swal2-confirm').click();
            await expect(row).toHaveCount(0);
            const result = spawnSync('php', ['artisan', 'tinker', '--execute=echo App\\Models\\DuesSetting::where("name", "Synthetic monthly dues")->count();'], { env: process.env, encoding: 'utf8', windowsHide: true });
            expect(result.status).toBe(0);
            expect(result.stdout.trim()).toBe('0');
            const protectedRow = page.getByRole('row').filter({ hasText: 'Protected browser '+locale });
            await protectedRow.getByRole('button', { name: t('Delete'), exact: true }).click();
            await expect(alert).toBeVisible();
            await alert.locator('.swal2-confirm').click();
            await expect(alert).toContainText(t('Settings with payments or billing obligations cannot be deleted. Use Close schedule to stop future billing and preserve history.'));
            await expect(alert).not.toContainText('<p>');
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `dues-${locale}-${theme}-${width}.png`), fullPage: true });
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
            await alert.locator('.swal2-confirm').click();
            await expect(protectedRow).toBeVisible();
            // Each language gets its own eligible synthetic setting for the next case.
            if (locale === 'en') {
                const reset = spawnSync('php', ['artisan', 'tinker', '--execute=App\\Models\\DuesSetting::create(["name"=>"Synthetic monthly dues", "amount"=>"100.00", "frequency"=>"Monthly", "starts_on"=>"2026-01-01", "is_active"=>true]);'], { env: process.env, encoding: 'utf8', windowsHide: true });
                expect(reset.status).toBe(0);
            }
        } finally {
            await page.evaluate(async () => fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale: 'en' }) }));
        }
    });
}
