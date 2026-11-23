import { test } from 'node:test';
import assert from 'node:assert/strict';
import path from 'node:path';
import os from 'node:os';
import { auditProfile, assertNativeAuditTarget, assertFreshAuditDirectory, junitSummary } from '../../scripts/lib/native-audit-guards.mjs';
import { syntheticProcessEnvironment } from '../../scripts/lib/synthetic-process-environment.mjs';

test('diagnostic children retain OS essentials but not inherited secrets or configuration', () => {
    const result = syntheticProcessEnvironment({ Path: 'synthetic-path', TEMP: 'synthetic-temp', SystemRoot: 'synthetic-windows',
        DB_PASSWORD: 'not-inherited', AWS_SECRET_ACCESS_KEY: 'not-inherited', MAIL_URL: 'not-inherited',
        TEXTBEE_API_KEY: 'not-inherited', GITHUB_TOKEN: 'not-inherited', SSH_AUTH_SOCK: 'not-inherited', PHPRC: 'not-inherited' });
    assert.deepEqual(result, { Path: 'synthetic-path', TEMP: 'synthetic-temp', SystemRoot: 'synthetic-windows' });
});

test('JUnit reconciliation never assigns a skip to a self-closing passing case', () => {
    const xml = '<testsuites><testsuite tests="3" assertions="4" errors="0" failures="0" skipped="1">'
        + '<testcase name="passed" class="Passing" />'
        + '<testcase name="permission" class="Permission"><skipped /></testcase>'
        + '<testcase name="passed-too" class="Passing" /></testsuite></testsuites>';
    const summary = junitSummary(xml, 'synthetic');
    assert.equal(summary.tests, 3);
    assert.equal(summary.skipped, 1);
    assert.deepEqual(summary.skips.map(({ class: cls, name }) => [cls, name]), [['Permission', 'permission']]);
});

test('native audit accepts only its exact loopback disposable namespace', () => {
    const safe = { host: '127.0.0.1', port: 33489, database: 'hoa_sms_tests_certificate_dues_tests_012345abcdef', destructiveOptIn: true };
    assert.doesNotThrow(() => assertNativeAuditTarget(safe));
    for (const change of [{ host: 'localhost' }, { host: '145.79.30.41' }, { host: '0.0.0.0' },
        { database: 'hoa_test' }, { database: 'hoa_system' }, { database: `${safe.database};DROP DATABASE real` },
        { port: 330 }, { port: '33489' }, { destructiveOptIn: false }]) {
        assert.throws(() => assertNativeAuditTarget({ ...safe, ...change }));
    }
});

test('native audit rejects arbitrary commands and reused or broad data directory paths', () => {
    for (const args of [[], ['--races'], ['--full'], ['--sqlite'], ['--focused'], ['--native-regressions']]) assert.doesNotThrow(() => auditProfile(args));
    for (const args of [['--host=remote'], ['--full', '--races'], ['--production']]) assert.throws(() => auditProfile(args));
    const directory = path.join(os.tmpdir(), 'hoa-native-audit-synthetic');
    assert.doesNotThrow(() => assertFreshAuditDirectory(directory, path.join(directory, 'mysql-data'), os.tmpdir()));
    for (const datadir of [os.tmpdir(), path.dirname(directory), path.join(directory, '..', 'mysql-data'), path.join(directory, 'existing')]) {
        assert.throws(() => assertFreshAuditDirectory(directory, datadir, os.tmpdir()));
    }
});
