import path from 'node:path';

export function junitSummary(xml, name) {
    const header = xml.match(/<testsuite\s[^>]+>/)?.[0] || '';
    const count = key => Number(header.match(new RegExp(`\\b${key}="(\\d+)"`))?.[1] ?? NaN);
    // A self-closing passing testcase must not absorb a later skipped case.
    const skips = [...xml.matchAll(/<testcase\b([^>]*?)(?<!\/)>([\s\S]*?)<\/testcase>/g)]
        .filter(match => /<skipped\b/.test(match[2])).map(match => ({
            class: match[1].match(/\bclass="([^"]+)"/)?.[1],
            name: match[1].match(/\bname="([^"]+)"/)?.[1],
            reason: 'PHPUnit JUnit omits skip reasons; see retained --display-skipped output.',
        }));
    return { name, tests: count('tests'), assertions: count('assertions'), errors: count('errors'), failures: count('failures'), skipped: count('skipped'), skips };
}

export function auditProfile(args) {
    if (args.length > 1 || args.some(value => !['--races', '--full', '--sqlite', '--focused', '--native-regressions', '--projects', '--projects-native', '--dues', '--request-navigation', '--bulk-billing', '--bulk-billing-native', '--bulk-billing-core-native', '--bulk-billing-core', '--billing-sms-core', '--billing-sms', '--billing-sms-native'].includes(value))) {
        throw new Error('Usage: node scripts/run-native-audit.mjs [--races|--full|--sqlite|--focused|--native-regressions|--projects|--projects-native|--dues]');
    }
    return args[0] || '--races';
}

export function assertNativeAuditTarget({ host, port, database, destructiveOptIn }) {
    if (host !== '127.0.0.1' || !Number.isInteger(port) || port < 1024 || port > 65535
        || !/^hoa_sms_tests_certificate_dues_tests_[a-f0-9]{12}$/.test(database) || destructiveOptIn !== true) {
        throw new Error('Refusing an unapproved native audit database target.');
    }
}

export function assertFreshAuditDirectory(directory, datadir, temporaryRoot) {
    const relative = path.relative(temporaryRoot, directory);
    if (!relative || relative.startsWith('..') || path.isAbsolute(relative)
        || !path.basename(directory).startsWith('hoa-native-audit-') || path.dirname(datadir) !== directory
        || path.basename(datadir) !== 'mysql-data') {
        throw new Error('Refusing a data directory outside the private temporary audit run.');
    }
}
