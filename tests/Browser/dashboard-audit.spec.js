import { test, expect as baseExpect } from '@playwright/test';

const expect = baseExpect.configure({ timeout: 60_000 });

for (const role of ['resident', 'staff', 'admin']) {
    for (const mode of ['immediate', 'settled']) {
        test(`${role} dashboard ${mode} navigation has no script errors`, async ({ page, baseURL }, info) => {
            test.skip(process.env.HOA_FUNCTIONAL_AUDIT !== 'true', 'Requires the disposable dashboard audit runner.');
            test.setTimeout(300_000);
            let phase = 'login';
            const errors = [];
            const failures = [];
            const bodies = [];
            page.on('pageerror', error => errors.push({ phase, message: error.message, stack: error.stack }));
            page.on('requestfailed', request => {
                if (new URL(request.url()).origin === new URL(baseURL).origin) {
                    failures.push({ phase, path: new URL(request.url()).pathname, resource: request.resourceType(), error: request.failure()?.errorText });
                }
            });
            page.on('response', response => {
                if (new URL(response.url()).pathname !== '/livewire/update') return;
                const startedPhase = phase;
                bodies.push(response.finished().then(error => ({ phase: startedPhase, status: response.status(), bodyFinished: !error })));
            });
            await page.route('**/*', route => new URL(route.request().url()).origin === new URL(baseURL).origin ? route.continue() : route.abort());
            try {
                await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: 180_000 });
                await page.locator('#email').fill(`${role}@alerts.example.test`);
                await page.locator('input[type=password]').fill('AlertFixture!2026');
                await page.locator('button[type=submit]').click();
                await expect(page.locator('.swal2-popup')).toContainText('Login Successful!');
                await page.locator('.swal2-confirm').click();
                const panel = role === 'resident' ? 'homeowner' : role;
                await page.waitForURL(url => url.pathname === `/${panel}`, { waitUntil: 'domcontentloaded' });
                phase = 'dashboard';
                await expect(page.locator('main')).toBeVisible();
                if (mode === 'settled') {
                    await page.waitForFunction(() => window.Livewire?.all().length > 0);
                    for (const id of await page.evaluate(() => window.Livewire.all().filter(component => component.snapshot.memo.lazyLoaded === false).map(component => component.id))) {
                        await page.locator(`[wire\\:id="${id}"]`).scrollIntoViewIfNeeded();
                        await expect.poll(() => page.evaluate(id => window.Livewire.find(id).__instance.snapshot.memo.lazyLoaded !== false, id)).toBe(true);
                    }
                    await page.waitForLoadState('networkidle');
                    await page.waitForFunction(() => [...document.querySelectorAll('[data-chart-type]')].every(node =>
                        node._x_dataStack?.some(state => typeof state.getChart === 'function' && state.getChart())), undefined, { timeout: 60_000 });
                    phase = 'resize';
                    for (const width of [390, 768, 1440]) {
                        await page.setViewportSize({ width, height: 950 });
                        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                    }
                }
                phase = 'navigation';
                const destination = role === 'resident' ? '/homeowner/my-concerns' : `/${panel}/contact-messages`;
                await page.getByRole('navigation', { name: 'Sidebar navigation', exact: true })
                    .locator(`a[href="${new URL(destination, baseURL).href}"]`).click();
                await page.waitForURL(url => url.pathname === destination, { waitUntil: 'domcontentloaded' });
                await expect(page.locator('main')).toBeVisible();
                await page.waitForLoadState('networkidle');
                expect(errors).toEqual([]);
            } finally {
                await info.attach('dashboard-network-diagnostic', { body: JSON.stringify({ errors, failures, responses: await Promise.all(bodies) }, null, 2), contentType: 'application/json' });
            }
        });
    }
}
