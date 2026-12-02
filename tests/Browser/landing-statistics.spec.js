import { expect as baseExpect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 120000 });
for (const [locale, width, reducedMotion] of [['en', 1280, 'no-preference'], ['fil', 390, 'reduce']]) {
    test(`public landing counts and contact ${locale} ${width} ${reducedMotion}`, async ({ page }) => {
        test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires isolated fixtures.');
        test.setTimeout(600000);
        page.setDefaultTimeout(120000);
        await page.setViewportSize({ width, height: 900 });
        await page.emulateMedia({ reducedMotion });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        await page.goto('/');
        expect(await page.evaluate(async locale => (await fetch('/locale', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ locale }) })).status, locale)).toBe(200);
        await page.reload();
        const dictionary = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = text => dictionary[text] ?? text;
        const statistics = await page.locator('#landing-root').evaluate(root => JSON.parse(root.dataset.communityStatistics));
        expect(Object.keys(statistics).sort()).toEqual(['households', 'residents']);
        expect(statistics.residents).toBe(1);
        expect(statistics.households).toBe(1);
        await page.locator('#about').scrollIntoViewIfNeeded();
        const cards = page.locator('.hoa-stats > div');
        await expect(cards).toHaveCount(4);
        await expect(cards.nth(0).locator('dt')).toHaveText(String(statistics.residents));
        await expect(cards.nth(1).locator('dt')).toHaveText(String(statistics.households));
        await expect(cards.nth(0)).toContainText(t('Residents'));
        await expect(cards.nth(1)).toContainText(t('Households'));
        await expect(page.locator('.hoa-stats [data-counter]')).toHaveCount(2);
        await expect(page.locator('.hoa-stats')).not.toContainText('24/7');
        await expect(page.locator('.hoa-stats')).not.toContainText('100%');
        await expect(cards.nth(2)).toContainText(t('Contact the HOA office during posted service hours'));
        await expect(cards.nth(3)).toContainText(t('Services for our community'));
        await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `landing-statistics-${locale}-${width}.png`), fullPage: true });
        const email = page.locator('#contact a[href="mailto:hoasouthville@gmail.com"]');
        await email.scrollIntoViewIfNeeded();
        await expect(email).toBeVisible();
        await expect(email).toHaveText('hoasouthville@gmail.com');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    });
}
