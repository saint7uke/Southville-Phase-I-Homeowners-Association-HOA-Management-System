import { spawn } from 'node:child_process';
import { mkdtemp, mkdir, writeFile, readFile, stat, access, lstat } from 'node:fs/promises';
import { createServer } from 'node:net';
import { randomBytes, createHash } from 'node:crypto';
import path from 'node:path';
import os from 'node:os';
import { fileURLToPath } from 'node:url';
import { auditProfile, assertNativeAuditTarget, assertFreshAuditDirectory, junitSummary } from './lib/native-audit-guards.mjs';
import { syntheticProcessEnvironment } from './lib/synthetic-process-environment.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const profile = auditProfile(process.argv.slice(2));
const directory = await mkdtemp(path.join(os.tmpdir(), 'hoa-native-audit-'));
const storage = path.join(directory, 'storage');
await mkdir(path.join(directory, 'environment'), { mode: 0o700 });
// Keep Dotenv's missing-file warning out of diagnostic event logs; no secrets
// are loaded, and no existing workspace environment file is copied or edited.
await writeFile(path.join(directory, 'environment/.env'), '', { mode: 0o600, flag: 'wx' });
for (const child of ['framework/views', 'framework/cache/data', 'framework/sessions', 'logs', 'app/private', 'app/public']) {
    await mkdir(path.join(storage, child), { recursive: true, mode: 0o700 });
}
const password = randomBytes(24).toString('hex');
const key = `base64:${randomBytes(32).toString('base64')}`;
const secrets = [password, key];
const scrub = value => secrets.reduce((result, secret) => result.replaceAll(secret, '[redacted]'), String(value));
const environment = { ...syntheticProcessEnvironment(), HOA_ISOLATED_ENV_PATH: path.join(directory, 'environment'),
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: key, APP_URL: 'http://127.0.0.1',
    APP_CONFIG_CACHE: path.join(directory, 'unused-config.php'), LARAVEL_STORAGE_PATH: storage, VIEW_COMPILED_PATH: path.join(storage, 'framework/views'),
    APP_ROUTES_CACHE: path.join(directory, 'unused-routes.php'), APP_EVENTS_CACHE: path.join(directory, 'unused-events.php'),
    APP_PACKAGES_CACHE: path.join(directory, 'packages.php'), APP_SERVICES_CACHE: path.join(directory, 'services.php'),
    DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', DB_USERNAME: 'synthetic', DB_PASSWORD: 'synthetic-unused',
    CACHE_STORE: 'array', SESSION_DRIVER: 'array', QUEUE_CONNECTION: 'sync', BCRYPT_ROUNDS: '4', FILESYSTEM_DISK: 'local',
    MAIL_MAILER: 'array', MAIL_URL: '', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_USERNAME: '', MAIL_PASSWORD: '', MAIL_FROM_ADDRESS: 'audit@example.test',
    TEXTBEE_ENABLED: 'false', TEXTBEE_TEST_MODE: 'true', TEXTBEE_TEST_NUMBERS: '', TEXTBEE_API_KEY: 'synthetic-key', TEXTBEE_DEVICE_ID: 'synthetic-device',
    PULSE_ENABLED: 'false', TELESCOPE_ENABLED: 'false', NIGHTWATCH_ENABLED: 'false', HOA_ALLOW_DESTRUCTIVE_TEST_DATABASE: 'false',
};
const report = { profile, directory, environmentProvenance: 'unrecovered-workstation-diagnostic-only', productionAccessed: false,
    realMessagesSent: false, startedAt: new Date().toISOString(), commands: [], results: [] };
let server;
let mysqladmin;
let port;
let active;
let stopping = false;
let instanceVerified = false;

async function command(name, binary, args, env = environment, input = '') {
    console.log(`Starting ${name}`);
    const started = Date.now();
    const child = spawn(binary, args, { cwd: root, env, windowsHide: true, stdio: ['pipe', 'pipe', 'pipe'] });
    active = child;
    let output = '';
    child.stdout.on('data', bytes => { output += bytes; });
    child.stderr.on('data', bytes => { output += bytes; });
    child.stdin.on('error', () => {});
    child.stdin.end(input);
    const progress = setInterval(() => console.log(`${name}: running (${Math.round((Date.now() - started) / 1000)}s)`), 30_000);
    const timeout = setTimeout(() => child.kill(), 90 * 60_000);
    let code;
    try {
        code = await new Promise((resolve, reject) => { child.once('error', reject); child.once('close', resolve); });
    } finally {
        clearInterval(progress); clearTimeout(timeout); active = null;
    }
    const safeOutput = scrub(output);
    await writeFile(path.join(directory, `${name}.log`), safeOutput, { mode: 0o600 });
    report.commands.push({ name, binary: path.basename(binary), exitCode: code, elapsedMs: Date.now() - started });
    console.log(`${name}: exit ${code}\n${name.startsWith('candidate-files-') ? 'Source file inventory retained privately.' : safeOutput.slice(-2500)}`);
    return { code, output: safeOutput };
}

async function requireCommand(...args) {
    const result = await command(...args);
    if (result.code !== 0) throw new Error(`Check failed: ${args[0]}. Retained output must be reviewed.`);
    return result.output;
}

async function candidateManifest(phase) {
    // Include untracked source in this deliberately dirty worktree, but never
    // .env, private storage, credentials, node_modules, vendor or browser traces.
    const listed = await requireCommand(`candidate-files-${phase}`, 'git', ['ls-files', '-c', '-o', '--exclude-standard', '-z']);
    const allowed = /^(?:(?:app|bootstrap|config|database\/migrations|database\/seeders|lang|resources|routes|scripts|tests|\.github)\/|(?:composer\.(?:json|lock)|package(?:-lock)?\.json|phpunit\.xml|playwright\.config\.js|vite\.config\.js)$)/;
    const files = [];
    for (const name of [...new Set(listed.split('\0').filter(name => allowed.test(name)))].sort()) {
        const filename = path.join(root, name);
        try {
            const metadata = await lstat(filename);
            if (metadata.isSymbolicLink() || !metadata.isFile()) throw new Error(`Unsupported source entry: ${name}`);
            files.push({ path: name, sha256: createHash('sha256').update(await readFile(filename)).digest('hex') });
        } catch (error) {
            if (error.code !== 'ENOENT') throw error;
            files.push({ path: name, deleted: true });
        }
    }
    const manifest = JSON.stringify(files, null, 2);
    await writeFile(path.join(directory, `candidate-${phase}.json`), manifest, { mode: 0o600 });
    return createHash('sha256').update(manifest).digest('hex');
}

async function tests(name, filter) {
    if (profile === '--bulk-billing') filter = filter.replace('TenantPropertyPaymentsTest', '(?<!MySql)TenantPropertyPaymentsTest');
    if (profile === '--bulk-billing-native' || profile === '--bulk-billing-core-native') name = 'bulk-native-regressions';
    const junit = path.join(directory, `${name}.xml`);
    const args = ['vendor/phpunit/phpunit/phpunit', '--colors=never', '--display-skipped', '--fail-on-risky', '--log-junit', junit,
        '--log-events-text', path.join(directory, `${name}-events.log`)];
    if (filter) args.push('--filter', filter, '--fail-on-skipped');
    const result = await command(name, 'php', args);
    const xml = await readFile(junit, 'utf8');
    const summary = junitSummary(xml, name);
    report.results.push(summary);
    if (result.code !== 0 || !Number.isFinite(summary.tests) || summary.tests < 1) throw new Error(`${name} failed; see retained diagnostics.`);
    if (filter && summary.skipped !== 0) throw new Error('Intended diagnostic coverage skipped.');
    if (profile === '--races' && summary.tests !== 24) throw new Error('Expected all 24 native race cases; investigate discovery drift.');
    if (!filter && profile === '--full' && (summary.skipped !== 1 || summary.skips[0]?.class !== 'Tests\\Feature\\ResidencyFontConfigurationTest'
        || !result.output.includes('This platform does not enforce POSIX read permissions through chmod.'))) {
        throw new Error('Native full-suite skips differ from the one documented Windows permission case; investigate each skip.');
    }
}

async function shutdown() {
    if (stopping) return;
    stopping = true;
    if (active) active.kill();
    if (server && server.exitCode === null && port) {
        // Never issue a network shutdown against a port whose instance identity
        // has not been verified. Only the child we spawned may be stopped then.
        if (!instanceVerified) { server.kill(); report.unverifiedChildStopRequested = true; return; }
        const result = await command('shutdown-own-instance', mysqladmin, ['--no-defaults', '--no-login-paths', '--protocol=TCP', '--host=127.0.0.1', `--port=${port}`, '--user=root', '--connect-timeout=3', 'shutdown']);
        if (result.code !== 0 && server.exitCode === null) server.kill();
        report.instanceShutdownRequested = true;
    }
}
process.once('SIGINT', async () => { await shutdown(); process.exitCode = 130; });

try {
    console.log(`Private audit evidence: ${directory}`);
    await requireCommand('source-integrity', process.execPath, ['scripts/security-source-audit.mjs', '--json']);
    for (const [variable, fallback] of [['CERTIFICATE_COHABITATION_FONT', 'C:/Windows/Fonts/arial.ttf'], ['CERTIFICATE_RESIDENCY_FONT', path.join(root, 'storage/app/private/fonts/timesbd.ttf')], ['CERTIFICATE_BUTAW_FONT', 'C:/Windows/Fonts/calibri.ttf']]) {
        const font = process.env[`HOA_TEST_${variable}`] || fallback;
        if (!(await stat(font)).isFile()) throw new Error(`Required licensed font unavailable: ${variable}`);
        environment[variable] = path.resolve(font);
    }
    const fontCheck = JSON.parse((await requireCommand('font-preflight', 'php', ['scripts/check-readiness-prerequisites.php'])).trim());
    if (fontCheck.cohabitation_font_identity_verified !== true || fontCheck.font_cache_readable !== true
        || fontCheck.font_cache_writable !== true || fontCheck.outbound_requests !== false
        || !/^[a-f0-9]{64}$/.test(fontCheck.font_checksum || '')) throw new Error('Font preflight did not produce its complete success evidence.');
    report.revision = (await requireCommand('candidate-revision', 'git', ['rev-parse', 'HEAD'])).trim();
    await requireCommand('candidate-diff', 'git', ['diff', '--stat']);
    report.candidateSha256 = await candidateManifest('before');
    if (profile === '--billing-sms-core' || profile === '--billing-sms') {
        await tests('billing-sms', profile === '--billing-sms-core' ? '^Tests\\\\Feature\\\\BillingSmsTest::' : 'BillingSmsTest|BulkMonthlyBillingTest|SmsIntegrationTest|SmsMigrationTest|SmsEnrollmentHttpTest|SmsCommitBoundaryTest|CertificatePickupNotificationTest|WorkflowNotificationTest|DuesWorkflowTest|DuesAndPaymentManagementTest');
    } else if (profile === '--bulk-billing-core' || profile === '--bulk-billing' || profile === '--sqlite' || profile === '--focused' || profile === '--projects' || profile === '--dues' || profile === '--request-navigation') {
        await tests(profile === '--bulk-billing-core' ? 'bulk-billing-core' : profile === '--bulk-billing' ? 'bulk-billing' : profile === '--request-navigation' ? 'request-navigation' : profile === '--dues' ? 'dues-regressions' : profile === '--projects' ? 'project-regressions' : profile === '--focused' ? 'focused-regressions' : 'full-sqlite', profile === '--bulk-billing-core' ? 'BulkMonthlyBillingTest' : profile === '--bulk-billing' ? 'BulkMonthlyBillingTest|DuesWorkflowTest|DuesAndPaymentManagementTest|TenantPropertyPaymentsTest|InterfaceRevisionTest|CertificateDuesEligibilityTest|SharedPaymentReceiptsTest|ReportAndAuditTest|AccessAndApiTest' : profile === '--request-navigation' ? 'AdminServiceRequestCreationTest|ServiceRequestEditingTest|ServiceRequestPreviewApprovalTest|ServiceRequestMailEligibilityTest|CertificateDuesEligibilityTest|ActionFeedbackTest|AccessAndApiTest' : profile === '--dues' ? 'DuesSettingDeletionTest|ActionFeedbackTest|DuesSchedule|DuesWorkflowTest|DuesAndPaymentManagementTest|AnnualDues|AccessAndApiTest|InterfaceRevisionTest|RecordActionIconsTest' : profile === '--projects' ? 'ProjectSinglePictureTest|ProjectPublicationTest|LandingPageTest|StatusColorTest|RecordActionIconsTest' : profile === '--focused'
            ? 'IsolatedAuditEnvironmentTest|ProcessReadinessTest|RbiReviewLabelsTest|RbiPopulationReportTest|ApplicationConfigurationTest|SmsCommitBoundaryTest|PropertyIdentityMigrationTest|LegacyContactNumberMigrationTest|IsolatedSmtpTransportTest|ProjectPublicationTest|ProductionReadinessTest|TemporaryUploadPrivacyTest|CaseAttachmentTest|VerificationDocumentTest|HomeownerProfileTest|LandingPageTest' : null);
    } else {
        if (process.platform !== 'win32') throw new Error('This native standalone launcher is Windows-only; use the Linux CI acceptance job on trusted infrastructure.');
        const bin = process.env.HOA_NATIVE_MYSQL_BIN || 'C:/Program Files/MySQL/MySQL Server 8.4/bin';
        const mysqld = path.join(bin, 'mysqld.exe');
        const mysql = path.join(bin, 'mysql.exe');
        mysqladmin = path.join(bin, 'mysqladmin.exe');
        for (const binary of [mysqld, mysql, mysqladmin]) await access(binary);
        const version = await requireCommand('binary-version', mysqld, ['--no-defaults', '--version']);
        if (!/Ver 8\.4\.\d+/.test(version) || /mariadb/i.test(version)) throw new Error('Native 8.4 binary required.');
        const datadir = path.join(directory, 'mysql-data');
        assertFreshAuditDirectory(directory, datadir, os.tmpdir());
        try { await stat(datadir); throw new Error('Refusing to initialize an existing directory.'); } catch (error) { if (error.code !== 'ENOENT') throw error; }
        const socket = createServer();
        await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
        port = socket.address().port;
        await new Promise(resolve => socket.close(resolve));
        await requireCommand('initialize-fresh-instance', mysqld, ['--no-defaults', '--initialize-insecure', `--datadir=${datadir}`, `--basedir=${path.dirname(bin)}`]);
        server = spawn(mysqld, ['--no-defaults', `--datadir=${datadir}`, `--basedir=${path.dirname(bin)}`, '--bind-address=127.0.0.1', `--port=${port}`, '--mysqlx=OFF', '--log-error=' + path.join(directory, 'server.log')], { env: environment, windowsHide: true, stdio: 'ignore' });
        server.on('error', error => { console.error(`Standalone server launch failed: ${error.code}`); });
        let ready = false;
        for (let attempt = 0; attempt < 30; attempt++) {
            if (server.exitCode !== null) throw new Error('Standalone native instance stopped.');
            const probe = await command('native-probe', mysqladmin, ['--no-defaults', '--no-login-paths', '--protocol=TCP', '--host=127.0.0.1', `--port=${port}`, '--user=root', '--connect-timeout=1', 'ping']);
            if (probe.code === 0) { ready = true; break; }
            await new Promise(resolve => setTimeout(resolve, 500));
        }
        if (!ready) throw new Error('Native instance failed to start.');
        const client = ['--no-defaults', '--no-login-paths', '--protocol=TCP', '--host=127.0.0.1', `--port=${port}`, '--user=root', '--batch', '--raw', '--skip-column-names'];
        const actualData = (await requireCommand('instance-directory', mysql, client, environment, 'SELECT @@datadir;')).trim().replaceAll('\\', '/').replace(/\/$/, '').toLowerCase();
        if (actualData !== datadir.replaceAll('\\', '/').toLowerCase()) throw new Error('Connected instance is not this run\'s private server.');
        instanceVerified = true;
        const database = `hoa_sms_tests_certificate_dues_tests_${randomBytes(6).toString('hex')}`;
        assertNativeAuditTarget({ host: '127.0.0.1', port, database, destructiveOptIn: true });
        await requireCommand('create-disposable-schema', mysql, client, environment, `CREATE DATABASE \`${database}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER 'hoa_audit'@'127.0.0.1' IDENTIFIED BY '${password}'; GRANT ALL PRIVILEGES ON \`${database}\`.* TO 'hoa_audit'@'127.0.0.1';`);
        Object.assign(environment, { DB_CONNECTION: 'mysql', DB_HOST: '127.0.0.1', DB_PORT: String(port), DB_DATABASE: database, DB_USERNAME: 'hoa_audit', DB_PASSWORD: password, HOA_ALLOW_DESTRUCTIVE_TEST_DATABASE: 'true' });
        report.database = { host: '127.0.0.1', port, name: database, datadir };
        await requireCommand('native-server-preflight', 'php', ['artisan', 'hoa:verify-native-mysql']);
        await requireCommand('fresh-migrations', 'php', ['artisan', 'migrate', '--force', '--no-interaction']);
        const regressionFilter = 'CanonicalPropertyPhaseMigrationTest|CohabitationPhaseCorrectionTest|HomeownerAddressFormsTest|HomeownerProfileTest|MyHouseholdPageTest|MySqlAuditConcurrencyTest|RbiPopulationReportTest|SmsEnrollmentHttpTest|SmsIntegrationTest|LegacyContactNumberMigrationTest|ButawReceiptTest|SharedPaymentReceiptsTest';
        await tests(profile === '--races' ? 'all-native-races' : profile === '--projects-native' ? 'project-native-regressions' : profile === '--native-regressions' ? 'native-regressions' : 'full-native',
            profile === '--billing-sms-native' ? 'BillingSmsTest|MySqlBillingSmsConcurrencyTest|MySqlSmsConcurrencyTest|MySqlBulkBillingConcurrencyTest' : profile === '--bulk-billing-core-native' ? 'BulkMonthlyBillingTest|MySqlBulkBillingConcurrencyTest' : profile === '--bulk-billing-native' ? 'BulkMonthlyBillingTest|MySqlBulkBillingConcurrencyTest|MySqlAuditConcurrencyTest|MySqlTenantPropertyPaymentsTest|MySqlPaymentConcurrencyTest|MySqlPropertyAndReceiptConcurrencyTest|MySqlCertificateDuesConcurrencyTest' : profile === '--races' ? 'MySql.*Test' : profile === '--projects-native' ? 'ProjectSinglePictureTest|ProjectPublicationTest|MySqlProjectImageConcurrencyTest' : profile === '--native-regressions' ? regressionFilter : null);
    }
    report.finalCandidateSha256 = await candidateManifest('after');
    if (report.finalCandidateSha256 !== report.candidateSha256) throw new Error('Candidate source changed during testing; retain results but rerun the final candidate.');
    report.status = 'passed-diagnostic-only';
} catch (error) {
    report.status = 'failed'; report.failure = scrub(error.message); console.error(report.failure); process.exitCode = 1;
} finally {
    await shutdown();
    report.finishedAt = new Date().toISOString();
    await writeFile(path.join(directory, 'report.json'), JSON.stringify(report, null, 2), { mode: 0o600 });
    console.log(`Evidence retained: ${directory}. SEC-01 remains open; no production deployment.`);
}
