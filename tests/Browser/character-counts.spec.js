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
