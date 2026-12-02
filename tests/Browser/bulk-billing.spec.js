import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 60000 });
function state() {
    const result = spawnSync('php', ['artisan', 'tinker', '--execute=echo json_encode(["bills"=>App\\Models\\DuesObligation::count(),"run"=>App\\Models\\BulkBillingRun::latest("id")->first()?->status]);'], { env: process.env, windowsHide: true, encoding: 'utf8' });
    expect(result.status).toBe(0);
    return JSON.parse(result.stdout.trim());
}
for (const [role, locale, theme, width] of [['admin', 'en', 'light', 1280], ['staff', 'fil', 'dark', 390]]) {
    test(`bulk monthly billing ${role} ${locale} ${theme}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires isolated bulk billing fixtures.');
        test.setTimeout(360000);
        page.setDefaultTimeout(60000);
        page.setDefaultNavigationTimeout(180000);
        const dict = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = text => dict[text] ?? text;
        await page.setViewportSize({ width, height: 900 });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        // Authenticate through the real CSRF-protected endpoint without
        // loading unrelated dashboard widgets on the single-threaded server.
        await page.goto('/login');
        const login = await page.request.post('/login', { form: {
            _token: await page.locator('input[name="_token"]').inputValue(),
            email: `${role}@alerts.example.test`, password: 'AlertFixture!2026',
        }, maxRedirects: 0 });
        expect(login.status()).toBe(302);
        await page.goto(`/${role}/annual-dues`, { waitUntil: 'domcontentloaded' });
        await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true');
        await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
        await page.locator('.swal2-confirm').click();
        const setLocale = value => page.evaluate(async locale => (await fetch('/locale', { method: 'POST', signal: AbortSignal.timeout(120000), headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) })).status, value);
        expect(await setLocale(locale)).toBe(200);
        try {
            await page.goto(`/${role}/annual-dues`, { waitUntil: 'domcontentloaded' });
            await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true' && window.Livewire?.all().length > 0);
            await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
            const before = state().bills;
            await page.getByRole('button', { name: t('Bill all eligible properties'), exact: true }).click();
            const dialog = page.locator('.fi-modal-window:visible');
            await dialog.locator('.fi-select-input-btn').first().click();
            await page.getByRole('option').filter({ hasText: 'Synthetic monthly dues' }).click();
            await dialog.getByRole('combobox', { name: new RegExp(t('From month')) }).selectOption('11');
            await dialog.getByRole('combobox', { name: new RegExp(t('Through month')) }).selectOption('12');
            await dialog.getByRole('button', { name: t('Preview billing'), exact: true }).click();
            await expect(dialog).toHaveCount(0);
            await expect(page.getByRole('button', { name: t('Confirm and issue monthly bills'), exact: true })).toBeVisible();
            expect(state().bills).toBe(before);
            await page.getByLabel(t('Search billing properties or status')).fill('no matching synthetic property');
            await expect(page.getByText(t('No matching billing properties.'), { exact: true })).toBeVisible();
            await page.getByLabel(t('Search billing properties or status')).fill('');
            await expect(page.getByText(t('No matching billing properties.'), { exact: true })).toHaveCount(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `bulk-preview-${role}-${locale}-${theme}.png`), fullPage: true });
            await page.getByRole('button', { name: t('Confirm and issue monthly bills'), exact: true }).click();
            await expect(page.locator('.swal2-popup')).toBeVisible();
            await page.locator('.swal2-confirm').click();
            await expect.poll(() => state().run).toBe('Completed');
            expect(state().bills).toBe(2);
            await page.reload();
            await expect(page.getByText(t('Processing completed. Review created, existing, skipped, and failed counts; completed does not mean every property was billed.'), { exact: true })).toBeVisible();
            await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
            await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `bulk-completed-${role}-${locale}-${theme}.png`), fullPage: true });
        } finally {
            expect(await setLocale('en')).toBe(200);
        }
    });
}
