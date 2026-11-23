import { expect, test } from '@playwright/test';

test('255-character counters count Unicode code points and cap typed or pasted content', async ({ page }) => {
    await page.setContent('<html lang="fil"><body><label>Message <textarea id="message" maxlength="255"></textarea></label></body></html>');
    await page.addScriptTag({ path: 'resources/js/character-counts.js' });

    const field = page.locator('#message');
    const counter = page.locator('[data-hoa-character-counter]');

    await field.fill('A😀');
    await expect(counter).toHaveText('2/255');
    await expect(counter).toHaveAttribute('aria-label', 'Bilang ng karakter: 2 sa 255');

    await field.fill('😀'.repeat(260));
    await expect.poll(() => field.evaluate((element) => Array.from(element.value).length)).toBe(255);
    await expect(counter).toHaveText('255/255');

    await field.press('End');
    await field.pressSequentially('x');
    await expect.poll(() => field.evaluate((element) => Array.from(element.value).length)).toBe(255);
    await expect(counter).toHaveText('255/255');
});

test('legacy description counter discloses over-limit text without silently clipping it', async ({ page }) => {
    await page.setContent('<html lang="en"><body><label>Description <textarea id="description" maxlength="300" data-hoa-legacy-character-limit="255"></textarea></label></body></html>');
    await page.locator('#description').fill('x'.repeat(300));
    await page.addScriptTag({ path: 'resources/js/character-counts.js' });
    await expect(page.locator('[data-hoa-character-counter]')).toHaveText('300/255');
    await expect(page.locator('#description')).toHaveValue('x'.repeat(300));
    await page.locator('#description').fill('😀');
    await expect(page.locator('[data-hoa-character-counter]')).toHaveText('1/255');
});

test('reused project modal textarea switches safely between legacy and normal limits', async ({ page }) => {
    await page.setContent('<html lang="en"><body><label>Description <textarea id="description" maxlength="255"></textarea></label></body></html>');
    await page.addScriptTag({ path: 'resources/js/character-counts.js' });
    const field = page.locator('#description');
    await field.evaluate(element => { element.dataset.hoaLegacyCharacterLimit = '255'; element.value = 'x'.repeat(300); element.dispatchEvent(new Event('input', { bubbles: true })); });
    await expect(field).toHaveValue('x'.repeat(300));
    await expect(page.locator('[data-hoa-character-counter]')).toHaveText('300/255');
    await field.evaluate(element => { delete element.dataset.hoaLegacyCharacterLimit; element.setAttribute('maxlength', '255'); element.value = ''; });
    await field.fill('😀'.repeat(260));
    await expect(field).toHaveValue('😀'.repeat(255));
    await expect(page.locator('[data-hoa-character-counter]')).toHaveCount(1);
    await expect(page.locator('[data-hoa-character-counter]')).toHaveText('255/255');
});
