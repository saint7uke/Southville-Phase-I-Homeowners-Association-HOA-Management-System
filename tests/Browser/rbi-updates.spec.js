import { test, expect as baseExpect } from '@playwright/test';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 45_000 });
test.use({ reducedMotion: 'reduce' });

async function noOverflow(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2)).toBe(true);
}

async function login(page, panel) {
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
    await page.route('**/login', async route => {
        if (route.request().method() !== 'POST') return route.fallback();
        const response = await route.fetch({ maxRedirects: 0 });
        await route.fulfill({ response, headers: { ...response.headers(), location: new URL(`/${panel}/households`, process.env.PLAYWRIGHT_BASE_URL).href } });
    });
    await page.goto('/login');
    await page.getByLabel('Email address').fill(`${panel}@alerts.example.test`);
    await page.locator('input[type=password]').fill('AlertFixture!2026');
    await page.locator('button[type=submit]').click();
    await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
    await page.locator('.swal2-confirm').click();
    await expect(page).toHaveURL(new RegExp(`/${panel}/households`));
}

for (const [panel, width] of [['admin', 1440], ['admin', 390], ['staff', 390]]) {
    test(`${panel} RBI exports and dues modal at ${width}px`, async ({ page }) => {
        test.skip(process.env.HOA_PROJECT_BROWSER !== 'true', 'Use the isolated interface browser runner.');
        test.setTimeout(240_000);
        await page.setViewportSize({ width, height: 950 });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await login(page, panel);
        await page.getByRole('tab', { name: /Form B/ }).click();
        await expect(page.locator('#rbi-residents')).toContainText(/Alert.*Resident/);
        const pdf = page.getByRole('link', { name: 'RBI Form B PDF', exact: true });
        if (panel === 'admin') {
            await expect(pdf).toHaveCount(1);
            const response = await page.request.get(await pdf.getAttribute('href'));
            expect(response.status()).toBe(200);
            expect(response.headers()['content-type']).toBe('application/pdf');
            expect((await response.body()).subarray(0, 4).toString()).toBe('%PDF');
        } else {
            await expect(pdf).toHaveCount(0);
        }
        await page.getByRole('tab', { name: /Form C/ }).click();
        await page.getByRole('button', { name: 'Preview report', exact: true }).click();
        await expect(page.locator('.hoa-rbi__summary')).toContainText('Total population');
        await expect(page.getByRole('button', { name: 'Save reviewed snapshot', exact: true })).toBeDisabled();
        await noOverflow(page);

        await page.goto(`/${panel}/annual-dues`);
        const view = page.getByRole('button', { name: 'View dues', exact: true }).first();
        await view.focus();
        await expect(view).toBeFocused();
        await view.click();
        const dialog = page.locator('.fi-modal-window:visible');
        await expect(dialog).toContainText(/Annual dues details for Alert.*Resident/);
        await expect(dialog.locator('tbody tr')).toHaveCount(12);
        await expect(dialog).toContainText('Yearly totals');
        for (const theme of ['light', 'dark']) {
            await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `dues-${panel}-${theme}-${width}.png`) });
            await noOverflow(page);
        }
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        await expect(view).toBeFocused();
        expect(errors).toEqual([]);
    });
}

test('landing map and directions are localized and responsive', async ({ page }) => {
    test.skip(process.env.HOA_PROJECT_BROWSER !== 'true', 'Use the isolated interface browser runner.');
    test.setTimeout(120_000);
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
    await page.goto('/');
    for (const width of [320, 1440]) {
        await page.setViewportSize({ width, height: 950 });
        await page.locator('#contact').scrollIntoViewIfNeeded();
        const frame = page.locator('#contact iframe');
        await expect(frame).toHaveAttribute('loading', 'lazy');
        await expect(frame).toHaveAttribute('src', /Southville%20Phase%20I.*Trece%20Martires.*output=embed/);
        await expect(page.getByRole('link', { name: 'Open directions in Google Maps' })).toHaveAttribute('href', /google\.com\/maps\/search/);
        await noOverflow(page);
        await page.locator('#contact').screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `office-map-${width}.png`) });
    }
    await page.locator('[data-locale-switcher] select').first().selectOption('fil');
    await expect(page.locator('#contact iframe')).toHaveAttribute('title', 'Mapa papunta sa tanggapan ng HOA sa Southville Phase I');
    await expect(page.getByRole('link', { name: 'Buksan ang direksyon sa Google Maps' })).toBeVisible();
});
