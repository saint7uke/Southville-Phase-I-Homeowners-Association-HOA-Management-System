import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 60000 });

for (const locale of ['en', 'fil']) {
    for (const theme of ['light', 'dark']) {
        test(`project modal ${locale} ${theme}`, async ({ page }) => {
            test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires the isolated --project-appearance runner.');
            test.setTimeout(300000);
            const dictionary = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
            const translated = text => dictionary[text] ?? text;
            const width = theme === 'dark' ? 390 : 1280;
            await page.setViewportSize({ width, height: 900 });
            await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
            await page.goto('/login');
            await page.getByLabel('Email address').fill('admin@alerts.example.test');
            await page.locator('input[type="password"]').fill('AlertFixture!2026');
            await page.locator('button[type="submit"]').click();
            await expect(page.locator('.swal2-popup')).toContainText('Login Successful!', { timeout: 60000 });
            await page.locator('.swal2-confirm').click();
            await page.waitForURL(url => url.pathname === '/admin', { waitUntil: 'domcontentloaded' });
            await page.goto('/admin/projects');
            const changeLocale = async value => page.evaluate(async locale => {
                const response = await fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) });
                return response.status;
            }, value);
            expect(await changeLocale(locale)).toBe(200);
            try {
                await page.reload();
                await page.waitForFunction(() => window.Livewire?.all().length > 0 && document.documentElement.dataset.hoaAlertsReady === 'true');
                await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.getByRole('button', { name: translated('Add project'), exact: true }).click();
                const dialog = page.locator('.fi-modal-window:visible');
                await expect(dialog).toBeVisible();
                await dialog.locator('input[type="text"]').first().fill('Synthetic appearance');
                const description = dialog.locator('textarea');
                await expect(dialog.locator('[data-hoa-character-counter]').filter({ hasText: /^0\/255$/ })).toHaveCount(1);
                await description.fill('😀');
                await expect(dialog.locator('[data-hoa-character-counter]').filter({ hasText: /^1\/255$/ })).toHaveCount(1);
                await description.focus();
                await expect(description).toBeFocused();
                await expect(dialog.getByText(translated('One optional picture, up to 15 MB. A new upload replaces the current picture; previous pictures remain private.'), { exact: true })).toBeVisible();
                expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
                await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `project-${locale}-${theme}-${width}.png`), fullPage: true });
                expect(errors).toEqual([]);
            } finally {
                expect(await changeLocale('en')).toBe(200);
            }
        });
    }
}
