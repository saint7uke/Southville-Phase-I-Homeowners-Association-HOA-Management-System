import { test, expect } from '@playwright/test';
import { writeFile } from 'node:fs/promises';
import path from 'node:path';

const modules = {
    admin: ['', 'audit-logs', 'certificates', 'contact-messages', 'households', 'projects', 'homeowners', 'complaints', 'service-requests', 'annual-dues', 'dues-settings', 'payments', 'sms-notifications', 'announcements', 'reports', 'system-settings', 'users'],
    staff: ['', 'certificates', 'contact-messages', 'households', 'homeowners', 'complaints', 'service-requests', 'annual-dues', 'payments', 'dues-settings', 'announcements', 'reports'],
    homeowner: ['', 'my-household', 'my-profile', 'my-concerns', 'service-requests', 'annual-dues', 'dues/dues-obligations', 'payments', 'announcements'],
};

test.beforeEach(async ({ page }) => {
    test.skip(process.env.HOA_RBI_BROWSER !== 'true', 'Requires --system-audit and disposable interface fixtures.');
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
});

for (const [panel, routes] of Object.entries(modules)) {
    test(`${panel} module navigation, live table search, themes, and responsive smoke`, async ({ page }) => {
        test.setTimeout(900_000);
        const failures = [];
        const results = [];
        const scriptErrors = [];
        page.on('pageerror', error => scriptErrors.push(error.message));
        await page.goto('/login');
        await page.getByLabel('Email address').fill(`${panel === 'homeowner' ? 'resident' : panel}@alerts.example.test`);
        await page.locator('input[type=password]').fill('AlertFixture!2026');
        await page.locator('button[type=submit]').click();
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!', { timeout: 120_000 });
        await page.locator('.swal2-confirm').click();
        for (const route of routes) {
            const url = `/${panel}${route ? `/${route}` : ''}`;
            const started = Date.now();
            const errorsBefore = scriptErrors.length;
            const response = await page.goto(url, { waitUntil: 'networkidle', timeout: 180_000 });
            const status = response?.status();
            if (status !== 200) {
                failures.push(`${url}: HTTP ${status}`);
                results.push({ url, status, elapsedMs: Date.now() - started });
                continue;
            }
            const search = page.locator('.fi-ta-search-field input').first();
            if (await search.isVisible()) {
                await search.fill('NoMatchesSyntheticAudit94820');
                await expect(page.locator('.fi-ta-empty-state').first()).toBeVisible({ timeout: 30_000 });
                await search.fill('');
                await expect(search).toHaveValue('');
            }
            const overflow = [];
            for (const width of [390, 768, 1440]) {
                await page.setViewportSize({ width, height: 950 });
                for (const dark of [false, true]) {
                    await page.evaluate(dark => document.documentElement.classList.toggle('dark', dark), dark);
                    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2)) overflow.push({ width, dark });
                }
            }
            if (overflow.length) failures.push(`${url}: page-wide overflow ${JSON.stringify(overflow)}`);
            const errors = scriptErrors.slice(errorsBefore);
            if (errors.length) failures.push(`${url}: script errors ${JSON.stringify(errors)}`);
            results.push({ url, status, elapsedMs: Date.now() - started, overflow, scriptErrors: errors, tableSearchExercised: await search.count() > 0 });
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `audit-${panel}-${route.replaceAll('/', '-') || 'dashboard'}.png`), fullPage: false });
        }
        await writeFile(path.join(process.env.HOA_PROJECT_REVIEW_DIR, `audit-${panel}-results.json`), JSON.stringify(results, null, 2));
        expect(failures).toEqual([]);
        // Navigation checks are intentionally reported as smoke, not CRUD acceptance.
    });
}
