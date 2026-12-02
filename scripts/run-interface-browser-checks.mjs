import { mkdtemp, mkdir, writeFile } from 'node:fs/promises';
import { randomBytes } from 'node:crypto';
import os from 'node:os';
import path from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { syntheticProcessEnvironment } from './lib/synthetic-process-environment.mjs';

const directory = await mkdtemp(path.join(os.tmpdir(), 'hoa-alert-browser-interface-'));
const paymentFixtures = process.argv.includes('--installments') || process.argv.includes('--dues-availability');
const rbiUpdates = process.argv.includes('--rbi-updates');
const systemAudit = process.argv.includes('--system-audit');
const dashboardAudit = process.argv.includes('--dashboard-audit');
const projectAppearance = process.argv.includes('--project-appearance');
const duesDeletion = process.argv.includes('--dues-deletion');
const requestNavigation = process.argv.includes('--request-navigation');
const landingStatistics = process.argv.includes('--landing-statistics');
const overdueWidget = process.argv.includes('--overdue-widget');
const complaintNavigation = process.argv.includes('--complaint-navigation') || landingStatistics;
const bulkBilling = process.argv.includes('--bulk-billing');
const billingSms = process.argv.includes('--billing-sms');
const projectsAudit = process.argv.includes('--projects-audit') || projectAppearance;
const functionalAudit = process.argv.includes('--functional-audit') || dashboardAudit || projectsAudit || duesDeletion || requestNavigation || complaintNavigation || bulkBilling || billingSms || overdueWidget;
const storage = path.join(directory, 'storage');
await mkdir(path.join(directory, 'environment'), { mode: 0o700 });
await writeFile(path.join(directory, 'environment/.env'), '', { mode: 0o600, flag: 'wx' });
for (const child of ['framework/views', 'framework/cache/data', 'framework/sessions', 'logs', 'app/private', 'app/public']) {
    await mkdir(path.join(storage, child), { recursive: true });
}
const environment = { ...syntheticProcessEnvironment(), HOA_ISOLATED_ENV_PATH: path.join(directory, 'environment'), APP_ENV: 'testing', APP_DEBUG: 'false',
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`, LARAVEL_STORAGE_PATH: storage,
    VIEW_COMPILED_PATH: path.join(storage, 'framework/views'),
    APP_CONFIG_CACHE: path.join(directory, 'unused-config.php'), DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(directory, 'testing.sqlite'), DB_URL: '',
    APP_ROUTES_CACHE: path.join(directory, 'unused-routes.php'), APP_EVENTS_CACHE: path.join(directory, 'unused-events.php'),
    APP_PACKAGES_CACHE: path.join(directory, 'packages.php'), APP_SERVICES_CACHE: path.join(directory, 'services.php'),
    CACHE_STORE: 'array', SESSION_DRIVER: 'file', MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', BCRYPT_ROUNDS: '4',
    HOA_PROJECT_BROWSER: 'true', HOA_PAYMENT_BROWSER: paymentFixtures ? 'true' : 'false', HOA_PROJECT_REVIEW_DIR: directory, SESSION_SECURE_COOKIE: 'false', SESSION_COOKIE: 'hoa_project_test', CI: '1',
    HOA_RBI_BROWSER: rbiUpdates || systemAudit || functionalAudit ? 'true' : 'false',
    HOA_FUNCTIONAL_AUDIT: functionalAudit ? 'true' : 'false',
    HOA_BILLING_SMS_BROWSER: billingSms ? 'true' : 'false',
    PLAYWRIGHT_HTML_OUTPUT_DIR: path.join(directory, 'html-report'),
    MAIL_URL: '', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_USERNAME: '', MAIL_PASSWORD: '',
    TEXTBEE_ENABLED: 'false', TEXTBEE_TEST_MODE: 'true', TEXTBEE_TEST_NUMBERS: '', TEXTBEE_API_KEY: 'synthetic-key', TEXTBEE_DEVICE_ID: 'synthetic-device',
};
if (billingSms) environment.CACHE_STORE = 'file';
function run(args) {
    const result = spawnSync('php', args, { env: environment, stdio: 'inherit', windowsHide: true });
    if (result.error || result.status !== 0) throw new Error('Isolated fixture preparation failed.');
}
console.log(`Synthetic interface browser database: ${environment.DB_DATABASE}`);
run(['artisan', 'migrate', '--force', '--no-interaction']);
run(['artisan', 'db:seed', `--class=Tests\\Support\\${paymentFixtures ? 'InstallmentBrowserSeeder' : 'InterfaceBrowserSeeder'}`, '--force', '--no-interaction']);
if (overdueWidget) run(['artisan', 'db:seed', '--class=Tests\\Support\\OverdueWidgetBrowserSeeder', '--force', '--no-interaction']);
// Keep cold compilation outside browser interaction timeouts; this cache is private
// to the disposable database/storage and never writes application compiled views.
if (paymentFixtures || rbiUpdates || systemAudit || functionalAudit) run(['artisan', 'view:cache', '--no-interaction']);
const socket = createServer();
await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
const port = socket.address().port;
await new Promise(resolve => socket.close(resolve));
environment.APP_URL = `http://127.0.0.1:${port}`;
environment.PLAYWRIGHT_BASE_URL = environment.APP_URL;
// Browser uploads need the real HTTP upload lifecycle, not Livewire's
// request-local tmp-for-tests fake disk. The database and all storage stay isolated.
const serverEnvironment = { ...environment, APP_ENV: 'local' };
// Cold Filament view compilation on Windows can exceed the default 60 seconds.
// This override applies only to the disposable installment browser server.
const serverOptions = paymentFixtures || rbiUpdates || systemAudit || functionalAudit ? ['-d', 'max_execution_time=180'] : [];
const server = spawn('php', [...serverOptions, '-d', `error_log=${path.join(directory, 'php-errors.log')}`, '-S', `127.0.0.1:${port}`, '../tests/Support/isolated-interface-browser-router.php'],
    { cwd: path.resolve('public'), env: serverEnvironment, stdio: 'ignore', windowsHide: true });
try {
    let ready = false;
    for (let attempt = 0; attempt < 80; attempt++) {
        try { if ((await fetch(`${environment.APP_URL}/up`)).ok) { ready = true; break; } } catch {}
        await new Promise(resolve => setTimeout(resolve, 250));
    }
    if (!ready) throw new Error('Isolated project server failed to start.');
    const scrollOnly = process.argv.includes('--registration-scroll');
    const picturesOnly = process.argv.includes('--concern-pictures');
    const documentOnly = process.argv.includes('--registration-document');
    const spec = complaintNavigation ? 'tests/Browser/complaint-navigation.spec.js' : billingSms ? 'tests/Browser/billing-sms.spec.js' : bulkBilling ? 'tests/Browser/bulk-billing.spec.js' : requestNavigation ? 'tests/Browser/service-request-navigation.spec.js' : duesDeletion ? 'tests/Browser/dues-deletion.spec.js' : projectAppearance ? 'tests/Browser/project-appearance.spec.js' : projectsAudit ? 'tests/Browser/projects.spec.js' : dashboardAudit ? 'tests/Browser/dashboard-audit.spec.js' : functionalAudit ? 'tests/Browser/functional-audit.spec.js' : systemAudit ? 'tests/Browser/system-audit.spec.js' : rbiUpdates ? 'tests/Browser/rbi-updates.spec.js' : process.argv.includes('--dues-availability') ? 'tests/Browser/dues-availability.spec.js' : process.argv.includes('--installments') ? 'tests/Browser/installments.spec.js' : documentOnly ? 'tests/Browser/registration-document.spec.js' : picturesOnly ? 'tests/Browser/concern-pictures.spec.js' : scrollOnly ? 'tests/Browser/registration-scroll.spec.js' : 'tests/Browser/interface-revisions.spec.js';
    const browserArgs = process.argv.slice(2).filter(argument => !['--complaint-navigation', '--billing-sms', '--bulk-billing', '--request-navigation', '--dues-deletion', '--project-appearance', '--projects-audit', '--dashboard-audit', '--functional-audit', '--system-audit', '--rbi-updates', '--registration-scroll', '--concern-pictures', '--registration-document', '--installments', '--dues-availability'].includes(argument));
    const defaultProject = browserArgs.some(argument => argument === '--project' || argument.startsWith('--project=')) ? [] : ['--project=chromium'];
    const selectedSpec = overdueWidget ? 'tests/Browser/overdue-widget.spec.js' : landingStatistics ? 'tests/Browser/landing-statistics.spec.js' : spec;
    const result = spawnSync(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', selectedSpec, ...defaultProject, '--workers=1', '--retries=0', '--output', path.join(directory, 'results'), ...browserArgs.filter(argument => !['--landing-statistics', '--overdue-widget'].includes(argument))],
        { env: environment, stdio: 'inherit', windowsHide: true });
    if (result.error) throw result.error;
    process.exitCode = result.status ?? 1;
} finally { server.kill(); }
