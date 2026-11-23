import { test } from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { access, chmod, mkdir, readFile, readdir, symlink, writeFile } from 'node:fs/promises';
import { execFileSync, spawnSync } from 'node:child_process';
import path from 'node:path';
import os from 'node:os';
import { classify, collectRepository, hashFile, inside, privateDirectory, safeRelative, verifyEvidence } from '../../scripts/lib/sec01-owner-evidence.mjs';
import { syntheticProcessEnvironment } from '../../scripts/lib/synthetic-process-environment.mjs';
import { collectWindowsCommands, windowsQueries } from '../../scripts/lib/sec01-windows-commands.mjs';

// Retain synthetic fixtures on failure; never point these tests at user data.
async function fixture() {
    const base = path.join(os.tmpdir(), `hoa-sec01-fixture-${randomUUID()}`);
    await privateDirectory(base, { create: true });
    const source = path.join(base, 'source');
    await mkdir(source);
    const run = path.join(base, 'evidence');
    await privateDirectory(run, { create: true });
    return { base, source, run };
}
async function put(root, relative, contents) {
    const filename = path.join(root, ...relative.split('/'));
    await mkdir(path.dirname(filename), { recursive: true });
    await writeFile(filename, contents);
}
async function absent(filename) {
    await assert.rejects(access(filename), error => error.code === 'ENOENT');
}

test('SEC01 paths reject traversal, absolute paths, streams, reserved names and aliases', () => {
    for (const bad of ['../outside', '/outside', 'a/../b', 'a//b', 'C:/outside', 'a\\b', 'a:stream', 'a\nsecret', 'a.', 'a ', 'NUL', 'a/COM1.txt']) {
        assert.throws(() => safeRelative(bad));
    }
    assert.equal(safeRelative('.git/hooks/pre-commit'), '.git/hooks/pre-commit');
    assert.equal(inside('C:/safe', 'C:/safe-neighbor/file'), false);
});

test('SEC01 classification separates secrets, local runtime, Git and quarantine from ordinary work', () => {
    assert.equal(classify('node_modules/package/index.js'), null);
    assert.equal(classify('node_modules.audit-quarantine-20261018/package/index.js'), 'quarantine');
    assert.equal(classify('.git/config'), 'git-metadata');
    assert.equal(classify('.env'), 'sensitive-config');
    assert.equal(classify('database/test.sqlite-wal'), 'sensitive-config');
    assert.equal(classify('storage/app/private/synthetic.pdf'), 'local-runtime-data');
    assert.equal(classify('storage/framework/views/cache.php'), null);
    assert.equal(classify('public/storage/file.pdf'), null);
    assert.equal(classify('app/Uncommitted.php'), 'worktree');
});

test('SEC01 preserves uncommitted bytes, Git hooks, quarantine and private data without executing them', async () => {
    const { base, source, run } = await fixture();
    const marker = path.join(base, 'must-not-exist');
    const executable = `require('node:fs').writeFileSync(${JSON.stringify(marker)}, 'executed');`;
    await put(source, 'app/Uncommitted.php', '<?php // synthetic unsaved-to-Git work');
    await put(source, '.git/hooks/pre-commit', executable);
    await put(source, '.git/config', '[core]\n fsmonitor = synthetic-program-that-must-never-run');
    await put(source, 'node_modules.audit-quarantine-20261018/loader.js', executable);
    await put(source, 'node_modules/ignored.js', executable);
    await put(source, '.env', 'SYNTHETIC_SECRET=not-for-console');
    await put(source, 'storage/app/private/synthetic.pdf', Buffer.from([0, 1, 2, 255]));
    const manifest = await collectRepository(source, run);
    assert.equal(manifest.gaps.length, 0);
    assert.equal(manifest.entries.length, 6);
    assert.equal(manifest.entries.every(entry => entry.sourceStable && entry.copy.endsWith('.evidence')), true);
    assert.equal(manifest.exclusions.some(entry => entry.path === 'node_modules'), true);
    const verified = await verifyEvidence(run, { restore: true });
    assert.equal(verified.verifiedFiles, 6);
    assert.equal(verified.byteRestoreVerified, true);
    assert.equal(verified.databaseRestoreVerified, false);
    assert.equal(verified.applicationRestoreVerified, false);
    assert.equal(verified.independentClearance, false);
    await absent(marker);
    assert.equal(await readFile(path.join(source, '.env'), 'utf8'), 'SYNTHETIC_SECRET=not-for-console');
});

test('SEC01 evidence cannot overwrite an existing directory or collect inside source', async () => {
    const { source, run } = await fixture();
    await assert.rejects(privateDirectory(run, { create: true }));
    const nested = path.join(source, 'forbidden-output');
    await privateDirectory(nested, { create: true });
    await assert.rejects(collectRepository(source, nested), /outside source/);
    await absent(path.join(nested, 'manifest.json'));
});

test('SEC01 refuses an unprotected output instead of silently changing its permissions', async () => {
    const { base } = await fixture();
    const unprotected = path.join(base, 'unprotected');
    await mkdir(unprotected, { mode: 0o755 });
    if (process.platform !== 'win32') await chmod(unprotected, 0o755);
    await assert.rejects(privateDirectory(unprotected));
});

test('SEC01 symlinks and junctions are recorded as gaps, never traversed', async () => {
    const { base, source, run } = await fixture();
    const outside = path.join(base, 'outside');
    await mkdir(outside);
    await put(outside, 'not-in-scope.txt', 'synthetic');
    await symlink(outside, path.join(source, 'linked'), process.platform === 'win32' ? 'junction' : 'dir');
    const manifest = await collectRepository(source, run);
    assert.equal(manifest.entries.length, 0);
    assert.equal(manifest.gaps[0].reason, 'link-not-followed');
    await assert.rejects(collectRepository(source, path.join(source, 'linked')));
});

test('SEC01 bounded collection discloses incomplete scope', async () => {
    const { source, run } = await fixture();
    await put(source, 'a.txt', 'one');
    await put(source, 'b.txt', 'two');
    const manifest = await collectRepository(source, run, { files: 1, bytes: 100, fileBytes: 50 });
    assert.equal(manifest.entries.length, 1);
    assert.equal(manifest.gaps[0].reason, 'collection-limit-reached');
    const verified = await verifyEvidence(run);
    assert.equal(verified.collectionGaps, 1);
});

test('SEC01 detects tampered preserved bytes', async () => {
    const { source, run } = await fixture();
    await put(source, 'a.txt', 'original');
    const manifest = await collectRepository(source, run);
    await writeFile(path.join(run, ...manifest.entries[0].copy.split('/')), 'modified');
    await assert.rejects(verifyEvidence(run), /integrity mismatch/);
});

test('SEC01 validates every manifest path before attempting restore', async () => {
    const { source, run } = await fixture();
    await put(source, 'a.txt', 'original');
    const manifest = await collectRepository(source, run);
    manifest.entries.push({ ...manifest.entries[0], copy: '../outside' });
    await writeFile(path.join(run, 'manifest.json'), JSON.stringify(manifest));
    await assert.rejects(verifyEvidence(run, { restore: true }));
    assert.equal((await readdir(run)).some(name => name.startsWith('restore-check-')), false);
});

test('SEC01 refuses duplicate/case-colliding entries and unexpected scopes', async () => {
    const { source, run } = await fixture();
    await put(source, 'a.txt', 'original');
    const manifest = await collectRepository(source, run);
    manifest.entries.push({ ...manifest.entries[0] });
    await writeFile(path.join(run, 'manifest.json'), JSON.stringify(manifest));
    await assert.rejects(verifyEvidence(run), /Unsafe evidence manifest entry/);
    manifest.entries.pop();
    manifest.entries[0].scope = 'outside';
    await writeFile(path.join(run, 'manifest.json'), JSON.stringify(manifest));
    await assert.rejects(verifyEvidence(run), /Unsafe evidence manifest entry/);
});

test('SEC01 verification refuses a linked preserved directory', async () => {
    const { base, source, run } = await fixture();
    await put(source, 'a.txt', 'original');
    const manifest = await collectRepository(source, run);
    const linked = path.join(base, 'alias');
    await symlink(run, linked, process.platform === 'win32' ? 'junction' : 'dir');
    await assert.rejects(verifyEvidence(linked));
    assert.equal(await hashFile(path.join(run, ...manifest.entries[0].copy.split('/'))), manifest.entries[0].sha256);
});

test('SEC01 re-verification also detects tampering with private host metadata', async () => {
    const { source, run } = await fixture();
    await put(source, 'a.txt', 'original');
    await collectRepository(source, run);
    const verified = await verifyEvidence(run);
    await put(run, 'windows-metadata.json', '{"synthetic":true}');
    await writeFile(path.join(run, 'summary.json'), JSON.stringify({ manifestSha256: verified.manifestSha256,
        windowsMetadataSha256: await hashFile(path.join(run, 'windows-metadata.json')) }));
    assert.deepEqual((await verifyEvidence(run)).supplementalFilesVerified, ['windows-metadata.json']);
    await put(run, 'windows-metadata.json', '{"synthetic":false}');
    await assert.rejects(verifyEvidence(run), /Supplemental evidence integrity mismatch/);
});

test('SEC01 collector rejects command forwarding without creating a run', () => {
    const result = spawnSync(process.execPath, ['scripts/collect-sec01-owner-evidence.mjs', '--ssh'], {
        env: syntheticProcessEnvironment(), windowsHide: true, encoding: 'utf8',
    });
    assert.notEqual(result.status, 0);
    assert.equal(result.stdout.includes('Private owner-assisted evidence:'), false);
});

test('SEC01 command metadata keeps raw arguments private and reports failures without exposing them', async () => {
    const { run } = await fixture();
    const summary = await collectWindowsCommands(run, { query: (_source, name) => name === 'tasks'
        ? { data: { ok: false }, stderr: 'SYNTHETIC_SECRET_ARGUMENT' }
        : { data: { ok: true, rows: [{ synthetic: 'SYNTHETIC_SECRET_ARGUMENT' }] } } });
    assert.equal(summary.checksCompleted, Object.keys(windowsQueries).length - 1);
    assert.equal(summary.gapCount, 1);
    assert.equal(summary.policyChanged, false);
    assert.equal(summary.independentClearance, false);
    assert.equal(JSON.stringify(summary).includes('SYNTHETIC_SECRET_ARGUMENT'), false);
    assert.equal((await readFile(path.join(run, 'windows-command-metadata.json'), 'utf8')).includes('SYNTHETIC_SECRET_ARGUMENT'), true);
    await assert.rejects(collectWindowsCommands(run, { query: () => ({ data: { ok: true, rows: [] } }) }));
});

test('SEC01 read-only queries never request policy changes, script-file loading, remoting or destructive commands', () => {
    for (const source of Object.values(windowsQueries)) {
        assert.doesNotMatch(source, /Set-|Remove-|Stop-|Start-|Invoke-|ScriptBlock|\.ps1|ComputerName|CimSession|ExecutionPolicy\s+-Scope/i);
    }
});

test('SEC01 Windows collector parses with an explicitly read-only command allowlist', { skip: process.platform !== 'win32' }, () => {
    const command = `$tokens=$null; $errors=$null; $ast=[System.Management.Automation.Language.Parser]::ParseFile($env:HOA_METADATA_SCRIPT,[ref]$tokens,[ref]$errors); if($errors.Count){exit 1}; @($ast.FindAll({param($n) $n -is [System.Management.Automation.Language.CommandAst]},$true) | ForEach-Object {$_.GetCommandName()} | Where-Object {$_} | Sort-Object -Unique) | ConvertTo-Json -Compress`;
    const output = execFileSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-EncodedCommand', Buffer.from(command, 'utf16le').toString('base64')], {
        env: { ...syntheticProcessEnvironment(), HOA_METADATA_SCRIPT: path.resolve('scripts/collect-sec01-windows-metadata.ps1') },
        windowsHide: true, encoding: 'utf8',
    });
    const allowed = new Set(['Split-Path', 'Join-Path', 'Test-Path', 'Get-Item', 'Get-Acl', 'Record-Check', 'Get-CimInstance',
        'Select-Object', 'Get-MpComputerStatus', 'Get-ScheduledTask', 'ForEach-Object', 'Get-NetTCPConnection', 'Get-WinEvent', 'ConvertTo-Json']);
    for (const name of JSON.parse(output.trim())) assert.equal(allowed.has(name), true, `Unexpected collector command: ${name}`);
});
