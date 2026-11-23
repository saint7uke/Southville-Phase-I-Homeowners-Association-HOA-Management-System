import { expect as baseExpect, test } from '@playwright/test';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const expect = baseExpect.configure({ timeout: 60_000 });
function state() {
    return JSON.parse(execFileSync('php', ['tests/Support/interface-audit-state.php'], { env: process.env, windowsHide: true, encoding: 'utf8', timeout: 60_000 }));
}
test.beforeEach(async ({ page }) => {
    test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires the isolated --projects-audit runner.');
    test.setTimeout(600_000);
    await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
    await page.goto('/login');
    await page.getByLabel('Email address').fill('admin@alerts.example.test');
    await page.locator('input[type="password"]').fill('AlertFixture!2026');
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
    await page.locator('.swal2-confirm').click();
    await page.waitForURL(url => url.pathname === '/admin', { waitUntil: 'domcontentloaded' });
    // A dashboard has lazy widgets and polling; global network-idle is not a
    // readiness contract for its navigation. Exercise the actual sidebar link.
    await expect(page.locator('main')).toBeVisible();
    await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true' && window.Livewire?.all().length > 0);
    // Finish initial dashboard hydration before leaving the single-process
    // disposable Windows server. Immediate navigation is tested separately.
    const widgets = await page.evaluate(() => window.Livewire.all()
        .filter(component => component.snapshot.memo.lazyLoaded === false).map(component => component.id));
    for (const id of widgets) {
        await page.locator(`[wire\\:id="${id}"]`).scrollIntoViewIfNeeded();
        await expect.poll(() => page.evaluate(id => window.Livewire.find(id).__instance.snapshot.memo.lazyLoaded !== false, id), { timeout: 180_000 }).toBe(true);
    }
    await page.waitForFunction(() => [...document.querySelectorAll('[data-chart-type]')].every(node =>
        node._x_dataStack?.some(state => typeof state.getChart === 'function' && state.getChart())), undefined, { timeout: 180_000 });
    await page.getByRole('navigation', { name: 'Sidebar navigation', exact: true })
        .locator(`a[href="${new URL('/admin/projects', process.env.PLAYWRIGHT_BASE_URL).href}"]`).click();
    await expect(page.getByRole('button', { name: 'Add project', exact: true })).toBeVisible();
    await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true' && window.Livewire?.all().length > 0);
});

async function saved(page, title) {
    await expect(page.locator('.swal2-popup')).toContainText(title);
    await expect(page.locator('.swal2-popup')).toHaveCount(1);
    await page.locator('.swal2-confirm').click();
}

for (const width of [1280, 390]) {
    test(`project creation, publication, cancellation and archival persist at ${width}px`, async ({ page, playwright }, info) => {
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const guest = await playwright.request.newContext({ baseURL: process.env.PLAYWRIGHT_BASE_URL });
        try {
        await page.setViewportSize({ width, height: 900 });
        await page.getByRole('button', { name: 'Add project', exact: true }).click();
        const dialog = page.locator('.fi-modal-window:visible');
        await expect(dialog).toBeVisible();
        const status = dialog.getByRole('combobox', { name: /^Completion status/ });
        const publish = dialog.getByRole('switch', { name: /^Publish/ });
        await expect(publish).toBeDisabled();
        await dialog.getByRole('textbox', { name: /^Title/ }).fill(`Private browser ${width}`);
        const description = dialog.getByRole('textbox', { name: /^Description/ });
        await expect(dialog.locator('[data-hoa-character-counter]').filter({ hasText: /^0\/255$/ })).toHaveCount(1);
        await description.fill('😀');
        await expect(dialog.locator('[data-hoa-character-counter]').filter({ hasText: /^1\/255$/ })).toHaveCount(1);
        await description.fill('x'.repeat(256));
        await expect(description).toHaveValue('x'.repeat(255));
        await description.fill('Retained synthetic project description.');
        await expect(dialog.getByText('One optional picture, up to 15 MB. A new upload replaces the current picture; previous pictures remain private.', { exact: true })).toBeVisible();
        await dialog.locator('input[type="date"]').fill('2026-01-01');
        if (width === 1280) {
            await dialog.locator('input[type="file"]').setInputFiles(path.resolve('public/images/hoa-hero.webp'));
            await expect(dialog.locator('[data-filepond-item-state="processing-complete"]')).toHaveCount(1);
        }
        await status.selectOption('Completed');
        await expect(publish).toBeEnabled();
        await publish.click();
        await expect(publish).toBeChecked();
        await status.selectOption('In Progress');
        await expect(publish).toBeDisabled();
        await expect(publish).not.toBeChecked();
        await status.selectOption('Completed');
        await expect(publish).not.toBeChecked();
        await status.selectOption('Planned');
        await expect(dialog.getByRole('textbox', { name: /^Title/ })).toHaveValue(`Private browser ${width}`);
        await dialog.getByRole('button', { name: 'Save Project', exact: true }).click();
        await saved(page, 'Project Created Successfully!');
        const row = page.getByRole('row').filter({ hasText: `Private browser ${width}` });
        await expect(row).toContainText('Planned');
        await expect(row).toContainText('Unpublished');
        let project = state().projects.find(project => project.title === `Private browser ${width}`);
        expect(project?.completion_status).toBe('Planned');
        expect(project?.published_at).toBeNull();
        expect(project?.images_count).toBe(width === 1280 ? 1 : 0);
        expect(await (await guest.get('/')).text()).not.toContain(project.title);
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        if (width === 1280) await expect(dialog.locator('img[src*="/projects/"]')).toBeVisible();
        await status.selectOption('Completed');
        await publish.click();
        await dialog.getByRole('button', { name: 'Save Project', exact: true }).click();
        await saved(page, 'Project Updated Successfully!');
        await expect(row).toContainText('Published');
        project = state().projects.find(record => record.id === project.id);
        expect(project.completion_status).toBe('Completed');
        expect(project.published_at).not.toBeNull();
        expect(await (await guest.get('/')).text()).toContain(project.title);
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        await status.selectOption('In Progress');
        const confirmation = dialog.getByRole('checkbox', { name: /I confirm that saving this unfinished project/ });
        await expect(confirmation).toBeVisible();
        await page.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `project-confirmation-${width}.png`) });
        await dialog.getByRole('button', { name: 'Cancel', exact: true }).click();
        await expect(row).toContainText('Completed');
        await expect(row).toContainText('Published');
        expect(state().projects.find(record => record.id === project.id).completion_status).toBe('Completed');
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        await status.selectOption('In Progress');
        await confirmation.check();
        await dialog.getByRole('button', { name: 'Save Project', exact: true }).click();
        await saved(page, 'Project Updated Successfully!');
        await expect(row).toContainText('In Progress');
        await expect(row).toContainText('Unpublished');
        expect(state().projects.find(record => record.id === project.id).published_at).toBeNull();
        expect(await (await guest.get('/')).text()).not.toContain(project.title);
        await row.getByRole('button', { name: 'Archive', exact: true }).click();
        await expect(page.locator('.swal2-popup')).toContainText('Archive');
        await page.locator('.swal2-cancel').click();
        expect(state().projects.find(record => record.id === project.id).deleted_at).toBeNull();
        await row.getByRole('button', { name: 'Archive', exact: true }).click();
        await page.locator('.swal2-confirm').click();
        await saved(page, 'Project Archived Successfully!');
        await expect(row).toHaveCount(0);
        const persisted = state();
        const archived = persisted.projects.find(record => record.id === project.id);
        expect(archived.deleted_at).not.toBeNull();
        expect(archived.images_count).toBe(width === 1280 ? 1 : 0);
        expect(persisted.audit.some(record => record.auditable_id === project.id && record.action === 'Project.deleted')).toBe(true);
        expect(await (await guest.get('/')).text()).not.toContain(project.title);
        await info.attach('project-persisted-state', { body: JSON.stringify({ archived, errors }, null, 2), contentType: 'application/json' });
        expect(errors).toEqual([]);
        } finally { await guest.dispose(); }
    });
}
