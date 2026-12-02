import { test, expect as baseExpect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const expect = baseExpect.configure({ timeout: 120000 });
function php(code) {
    const result = spawnSync('php', ['artisan', 'tinker', '--execute='+code.replaceAll('\\\\', '\\')], { env: process.env, windowsHide: true, encoding: 'utf8', timeout: 60000 });
    expect(result.status, result.stderr).toBe(0);
    return JSON.parse(result.stdout.trim());
}
for (const [role, locale, theme, width] of [['admin', 'en', 'light', 1280], ['admin', 'fil', 'dark', 390], ['staff', 'en', 'dark', 390]]) {
    test(`reviewed billing SMS ${role} ${locale} ${theme}`, async ({ page }, info) => {
        test.skip(process.env.HOA_BILLING_SMS_BROWSER !== 'true', 'Requires isolated fake-gateway browser harness.');
        test.setTimeout(1200000);
        page.setDefaultTimeout(120000);
        page.setDefaultNavigationTimeout(180000);
        const dict = JSON.parse(readFileSync(`lang/${locale}.json`, 'utf8'));
        const t = key => dict[key] ?? key;
        const token = `${info.project.name}-${role}-${locale}`;
        await page.addInitScript(value => localStorage.setItem('theme', value), theme);
        const fixture = php(`$u=App\\Models\\User::factory()->create(['email'=>'${token}@example.test','account_status'=>'Active','contact_number'=>'09171234567']); $u->assignRole('homeowner'); $h=$u->homeowner()->create(['block'=>'99','lot'=>(string)$u->id,'phase'=>'Southville Phase I','phase_suffix'=>'A','ownership_type'=>'Owner','status'=>'Active','residency_date'=>'2020-01-01']); App\\Models\\SmsContactPreference::create(['user_id'=>$u->id,'transactional_opt_in'=>true,'verified_at'=>now(),'verified_phone_hash'=>App\\Support\\PhilippineMobile::fingerprint('+639171234567')]); $actor=App\\Models\\User::where('email','${role}@alerts.example.test')->sole(); $b=app(App\\Actions\\Dues\\BulkMonthlyBilling::class); $r=$b->preview(['dues_setting_id'=>App\\Models\\DuesSetting::first()->id,'billing_year'=>now('Asia/Manila')->year,'start_month'=>11,'end_month'=>12],$actor); $b->confirm($r,$actor); do{$b->process($r,$actor);}while($r->fresh()->status==='Running'); App\\Models\\SystemSetting::current()->update(['sms_enabled'=>true,'sms_billing_enabled'=>false]); echo json_encode(['run'=>$r->id,'deliveries'=>App\\Models\\SmsDelivery::count(),'bills'=>App\\Models\\DuesObligation::count()]);`);
        await page.setViewportSize({ width, height: 900 });
        await page.route('**/*', route => new URL(route.request().url()).origin === new URL(process.env.PLAYWRIGHT_BASE_URL).origin ? route.continue() : route.abort());
        await page.goto('/login', { waitUntil: 'domcontentloaded' });
        const response = await page.request.post('/login', { form: { _token: await page.locator('input[name="_token"]').inputValue(), email: `${role}@alerts.example.test`, password: 'AlertFixture!2026' }, maxRedirects: 0 });
        expect(response.status()).toBe(302);
        await page.goto(`/${role}/annual-dues`, { waitUntil: 'domcontentloaded' });
        await page.waitForFunction(() => document.documentElement.dataset.hoaAlertsReady === 'true');
        await page.locator('.swal2-confirm').click();
        const setLocale = value => page.evaluate(async locale => (await fetch('/locale', { method:'POST', headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({locale}) })).status,value);
        expect(await setLocale(locale)).toBe(200);
        try {
            await page.goto(`/${role}/annual-dues?tab=billing&billingRun=${fixture.run}`, { waitUntil: 'domcontentloaded' });
            await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
            await expect(page.getByRole('tab', { name:t('Billing Runs'), exact:true })).toHaveAttribute('aria-selected','true');
            if (role === 'staff') {
                await expect(page.getByText(t('Billing SMS requires Admin review and confirmation. Staff billing access is unchanged.'),{exact:true})).toBeVisible();
                await expect(page.getByRole('button',{name:t('Review SMS recipients'),exact:true})).toHaveCount(0);
            } else {
                await expect(page.getByText(t('Billing notice SMS is disabled. Enable it in SMS Settings before confirmation.'),{exact:true})).toBeVisible();
                php("App\\Models\\SystemSetting::current()->update(['sms_billing_enabled'=>true]); echo json_encode(true);");
                await page.reload();
                await page.getByRole('button',{name:t('Review SMS recipients'),exact:true}).click();
                await expect(page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true})).toBeDisabled();
                await expect(page.locator('input[type="checkbox"][wire\\:model\\.live="smsSelected"]:checked')).toHaveCount(0);
                const recipient = page.locator('input[type="checkbox"][wire\\:model\\.live="smsSelected"]').first();
                await recipient.focus();
                await page.keyboard.press('Space');
                await expect(recipient).toBeChecked();
                await recipient.uncheck();
                await page.getByLabel(t('Search SMS recipients or properties')).fill('no matching synthetic recipient');
                await expect(page.getByText(t('No matching SMS recipients.'),{exact:true})).toBeVisible();
                await page.getByLabel(t('Search SMS recipients or properties')).fill('');
                await expect(page.getByText(t('No matching SMS recipients.'),{exact:true})).toHaveCount(0);
                await page.getByRole('button',{name:t('Select all eligible'),exact:true}).click();
                await page.getByRole('button',{name:t('Check SMS Device'),exact:true}).click();
                await expect(page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true})).toBeEnabled();
                await page.getByRole('button',{name:t('Cancel SMS review'),exact:true}).click();
                await expect(page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true})).toHaveCount(0);
                expect(php('echo json_encode(App\\Models\\SmsDelivery::count());')).toBe(fixture.deliveries);
                await page.getByRole('button',{name:t('Review SMS recipients'),exact:true}).click();
                await expect(page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true})).toBeDisabled();
                await page.getByRole('button',{name:t('Select all eligible'),exact:true}).click();
                await page.getByRole('button',{name:t('Check SMS Device'),exact:true}).click();
                await expect(page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true})).toBeEnabled();
                await page.getByRole('button',{name:t('Confirm Billing SMS'),exact:true}).click();
                const dialog = page.locator('.swal2-popup');
                await expect(dialog).toContainText(t('Confirm Billing SMS'));
                expect(php('echo json_encode(App\\Models\\SmsDelivery::count());')).toBe(fixture.deliveries);
                await dialog.locator('.swal2-confirm').click();
                await expect(dialog).toBeHidden();
                expect(php('echo json_encode(App\\Models\\SmsDelivery::count());')).toBe(fixture.deliveries+1);
                await page.reload();
                await expect(page.getByText(t('Review delivery results below. Queued or Accepted does not mean Delivered; failed or uncertain notices are not automatically resent.'),{exact:true})).toBeVisible();
            }
            expect(php('echo json_encode(App\\Models\\DuesObligation::count());')).toBe(fixture.bills);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1)).toBe(true);
            await page.screenshot({path:path.join(process.env.HOA_PROJECT_REVIEW_DIR,`${token}-billing.png`),fullPage:true});
            if (role === 'admin') {
                await page.goto('/admin/sms-notifications', { waitUntil: 'domcontentloaded' });
                await expect(page.getByRole('tab',{name:t('Delivery History'),exact:true})).toHaveAttribute('aria-selected','true');
                await page.getByRole('button',{name:t('Check SMS Device'),exact:true}).click();
                await expect(page.locator('.swal2-popup')).toBeVisible();
                await page.locator('.swal2-confirm').click();
                await expect(page.getByText(t('Gateway enabled'),{exact:true})).toBeVisible();
                await expect(page.getByText('heartbeatIntervalMinutes',{exact:true})).toHaveCount(0);
                await page.reload();
                await expect(page.getByRole('tab',{name:t('Device & Limits'),exact:true})).toHaveAttribute('aria-selected','true');
                await page.evaluate(theme => document.documentElement.classList.toggle('dark', theme === 'dark'), theme);
                expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1)).toBe(true);
                await page.screenshot({path:path.join(process.env.HOA_PROJECT_REVIEW_DIR,`${token}-device.png`),fullPage:true});
            }
        } finally { expect(await setLocale('en')).toBe(200); }
    });
}
