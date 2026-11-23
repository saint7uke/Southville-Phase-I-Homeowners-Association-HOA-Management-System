import { expect as baseExpect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFile } from 'node:fs/promises';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 60_000 });
function state() {
    return JSON.parse(execFileSync('php', ['tests/Support/interface-audit-state.php'], { env: process.env, windowsHide: true, encoding: 'utf8', timeout: 60_000 }));
}
async function feedback(page, title) {
    await expect(page.locator('.swal2-popup')).toContainText(title);
    await page.locator('.swal2-confirm').click();
}
async function ready(page) {
    await expect(page.locator('main')).toBeVisible();
    await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true' && window.Livewire?.all().length > 0);
}
async function dashboardReady(page) {
    // Visit and load the actual read-only widgets before leaving the dashboard.
    // Fast navigation while imports hydrate is a separate retained scenario.
    const ids = await page.evaluate(() => window.Livewire.all()
        .filter(component => component.snapshot.memo.lazyLoaded === false).map(component => component.id));
    for (const id of ids) {
        const widget = page.locator(`[wire\\:id="${id}"]`);
        await widget.scrollIntoViewIfNeeded();
        await expect.poll(() => page.evaluate(id => window.Livewire.find(id).__instance.snapshot.memo.lazyLoaded !== false, id), { timeout: 180_000 }).toBe(true);
    }
    await page.waitForFunction(() => [...document.querySelectorAll('.fi-wi-chart-frame')].every(node =>
        node._x_dataStack?.some(state => typeof state.initChart === 'function')), undefined, { timeout: 180_000 });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}
async function login(page, role, destination) {
    await page.goto('/login', { timeout: 180_000, waitUntil: 'domcontentloaded' });
    const email = page.locator('#email');
    await expect(email).toBeVisible();
    await page.locator('label[for=email]').click();
    await expect(email).toBeFocused();
    await email.fill(`${role}@alerts.example.test`);
    await page.locator('input[type=password]').fill('AlertFixture!2026');
    await page.locator('button[type=submit]').click();
    await feedback(page, 'Login Successful!');
    // The success dialog starts a redirect. Do not race it with a second goto:
    // cancelling a navigation can strand a Windows single-process PHP server.
    await page.waitForURL(url => url.pathname === `/${role === 'resident' ? 'homeowner' : role}`, { waitUntil: 'domcontentloaded' });
    await ready(page);
    await dashboardReady(page);
    const listing = role === 'admin' ? '/admin/contact-messages' : destination;
    const navigation = page.getByRole('navigation', { name: 'Sidebar navigation', exact: true });
    await navigation.locator(`a[href="${new URL(listing, process.env.PLAYWRIGHT_BASE_URL).href}"]`).click();
    await page.waitForURL(url => url.pathname === listing, { waitUntil: 'domcontentloaded' });
    await ready(page);
    if (listing !== destination) {
        await page.getByRole('link', { name: 'Edit', exact: true })
            .and(page.locator(`a[href="${new URL(destination, process.env.PLAYWRIGHT_BASE_URL).href}"]`)).click();
    }
    await ready(page);
}
test('actual resident submissions, private upload, staff review and admin closure synchronize', async ({ browser, baseURL }, info) => {
    test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires the disposable --functional-audit runner.');
    test.setTimeout(900_000);
    const contexts = [];
    const pageErrors = [];
    async function actor(role, destination) {
        const context = await browser.newContext({ baseURL, viewport: { width: 1280, height: 950 } });
        contexts.push(context);
        const page = await context.newPage();
        page.setDefaultTimeout(60_000);
        page.setDefaultNavigationTimeout(180_000);
        page.on('pageerror', error => { pageErrors.push(error.message); console.log(`${role}: browser error: ${error.message}`); });
        page.on('requestfailed', request => {
            if (new URL(request.url()).origin === new URL(baseURL).origin) console.log(`${role}: local request failed: ${new URL(request.url()).pathname}: ${request.failure()?.errorText}`);
        });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
        await login(page, role, destination);
        return page;
    }
    const suffix = info.project.name;
    const inquirySubject = `Functional inquiry ${suffix}`;
    const complaintSubject = `Functional complaint ${suffix}`;
    try {
        const resident = await actor('resident', '/homeowner/my-concerns');
        await resident.getByRole('button', { name: 'Submit Concern', exact: true }).click();
        let dialog = resident.locator('.fi-modal-window:visible');
        await dialog.getByRole('combobox', { name: /^Type/ }).selectOption('Inquiry');
        await dialog.getByRole('textbox', { name: /^Subject/ }).fill(inquirySubject);
        await dialog.getByRole('textbox', { name: /^Description/ }).fill('Synthetic office-hours inquiry for cross-portal synchronization.');
        await dialog.locator('button[type=submit]').click();
        await feedback(resident, 'Inquiry Submitted Successfully!');
        await expect(resident.locator('.hoa-concern-list')).toContainText(inquirySubject);
        await expect(resident.getByRole('button', { name: /View details/i })).toHaveCount(0);
        await resident.getByRole('button', { name: 'Submit Concern', exact: true }).click();
        dialog = resident.locator('.fi-modal-window:visible');
        await dialog.getByRole('combobox', { name: /^Category/ }).selectOption('Others');
        await dialog.getByRole('textbox', { name: /^Please Specify/ }).fill(complaintSubject);
        await dialog.getByRole('textbox', { name: /^Description/ }).fill('Synthetic complaint detail that remains within the current 255-character limit.');
        // Use the valid GD-generated synthetic PNG from this private fixture.
        // A malformed base64 PNG tests decoder rejection, not upload success.
        await dialog.locator('input[type=file]').setInputFiles(path.join(process.env.LARAVEL_STORAGE_PATH, 'app/private/synthetic-concern/proof.png'));
        await expect(dialog.locator('[data-filepond-item-state="processing-complete"]')).toHaveCount(1);
        await dialog.locator('button[type=submit]').click();
        await feedback(resident, 'Complaint Submitted Successfully!');
        await expect(resident.locator('.hoa-concern-list')).toContainText(complaintSubject);
        console.log(`${suffix}: resident inquiry and private complaint submitted`);
        let persisted = state();
        const inquiry = persisted.inquiries.find(row => row.subject === inquirySubject);
        const complaint = persisted.complaints.find(row => row.subject === complaintSubject);
        expect(inquiry?.status).toBe('New');
        expect(complaint?.status).toBe('Pending');
        expect(complaint.case_attachments).toHaveLength(1);
        expect(complaint.case_attachments[0].disk).toBe('local');
        const privateProbe = await resident.request.head(`/storage/${complaint.case_attachments[0].path}`);
        expect([403, 404]).toContain(privateProbe.status());
        const unauthorized = await resident.request.get(`/admin/contact-messages/${inquiry.id}/edit`, { maxRedirects: 0 });
        expect([302, 403]).toContain(unauthorized.status());

        const staff = await actor('staff', '/staff/contact-messages');
        const inquiryRow = staff.getByRole('row').filter({ hasText: inquirySubject });
        await inquiryRow.getByRole('link', { name: 'Edit', exact: true }).click();
        await expect(staff.getByRole('heading', { name: /^Inquiry / })).toBeVisible();
        await ready(staff);
        console.log(`${suffix}: staff inquiry opened`);
        await staff.getByRole('button', { name: 'Add internal note', exact: true }).click();
        dialog = staff.locator('.fi-modal-window:visible');
        await expect(dialog).toBeVisible();
        await dialog.getByRole('textbox', { name: /^Internal note/ }).fill(`Private review note ${suffix}`);
        await dialog.locator('button[type=submit]').click();
        await feedback(staff, 'Contact Inquiry Internal Note Created Successfully!');
        await staff.getByRole('button', { name: 'Update status', exact: true }).click();
        dialog = staff.locator('.fi-modal-window:visible');
        await dialog.getByRole('combobox').selectOption('In Progress');
        await dialog.locator('button[type=submit]').click();
        await feedback(staff, 'Contact Inquiry Status Updated Successfully!');
        expect(state().inquiries.find(row => row.id === inquiry.id).status).toBe('In Progress');
        const admin = await actor('admin', `/admin/contact-messages/${inquiry.id}/edit`);
        await expect(admin.getByText(`Private review note ${suffix}`, { exact: true })).toBeVisible();
        await admin.getByRole('button', { name: 'Update status', exact: true }).click();
        dialog = admin.locator('.fi-modal-window:visible');
        await dialog.getByRole('combobox').selectOption('Closed');
        await dialog.locator('button[type=submit]').click();
        await feedback(admin, 'Contact Inquiry Status Updated Successfully!');
        persisted = state();
        expect(persisted.inquiries.find(row => row.id === inquiry.id).status).toBe('Closed');
        expect(persisted.audit.some(row => row.auditable_id === inquiry.id && row.auditable_type.endsWith('ContactMessage'))).toBe(true);
        await resident.reload();
        await expect(resident.locator('.hoa-concern-list article').filter({ hasText: inquirySubject })).toContainText('Closed');
        await expect(resident.getByText(`Private review note ${suffix}`)).toHaveCount(0);
        for (const width of [390, 768, 1440]) {
            await resident.setViewportSize({ width, height: 950 });
            expect(await resident.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2)).toBe(true);
        }
        await resident.screenshot({ path: path.join(process.env.HOA_PROJECT_REVIEW_DIR, `functional-concerns-${suffix}.png`) });
        await writeFile(path.join(process.env.HOA_PROJECT_REVIEW_DIR, `functional-state-${suffix}.json`), JSON.stringify(persisted, null, 2));
        expect(pageErrors).toEqual([]);
    } finally {
        await Promise.allSettled(contexts.map(context => context.close()));
    }
});
