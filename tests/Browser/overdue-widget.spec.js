import { expect as baseExpect, test } from '@playwright/test';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 120000 });
for (const width of [1280, 390]) {
    test(`admin overdue widget loads and refreshes ${width}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires isolated fixtures.');
        test.setTimeout(900000);
        page.setDefaultTimeout(120000);
        const serverErrors = [];
        page.on('response', response => {
            if (new URL(response.url()).origin === process.env.PLAYWRIGHT_BASE_URL && response.status() >= 500) serverErrors.push(response.status());
        });
        await page.setViewportSize({ width, height: 950 });
        await page.route('**/*', route => new URL(route.request().url()).origin === process.env.PLAYWRIGHT_BASE_URL ? route.continue() : route.abort());
        await page.goto('/login');
        await page.getByLabel('Email address').fill('admin@alerts.example.test');
        await page.locator('input[type=password]').fill('AlertFixture!2026');
        await page.locator('button[type=submit]').click();
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
        await page.locator('.swal2-confirm').click();
        await page.waitForURL(url => url.pathname === '/admin');
        for (const pass of [0, 1]) {
            if (pass) await page.reload();
            const heading = page.getByText('Most overdue accounts', { exact: true });
            // Scroll every placeholder into view so lazy widget requests really execute.
            await page.waitForFunction(() => window.Livewire?.all().length > 0);
            const lazyIds = await page.evaluate(() => window.Livewire.all().filter(c => c.snapshot.memo.lazyLoaded === false).map(c => c.id));
            for (const id of lazyIds) {
                await page.locator(`[wire\\:id="${id}"]`).scrollIntoViewIfNeeded();
                await expect.poll(() => page.evaluate(id => window.Livewire.find(id)?.__instance.snapshot.memo.lazyLoaded !== false, id)).toBe(true);
            }
            await expect(heading).toBeVisible();
            const widget = page.locator('.fi-wi-widget').filter({ has: heading });
            await expect(widget.getByRole('columnheader', { name: 'Days overdue', exact: true })).toBeVisible();
            const rows = widget.locator('tbody tr');
            await expect(rows).toHaveCount(3);
            for (const [index, days] of [31, 15, 1].entries()) await expect(rows.nth(index).locator('td').last()).toHaveText(String(days));
            await expect(page.locator('.swal2-popup')).toHaveCount(0);
            expect(serverErrors).toEqual([]);
            if (pass) await widget.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `overdue-widget-${width}.png`) });
        }
    });
}
