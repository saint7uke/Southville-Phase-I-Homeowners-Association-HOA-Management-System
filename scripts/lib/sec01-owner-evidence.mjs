import { createHash } from 'node:crypto';
import { createReadStream } from 'node:fs';
import { copyFile, lstat, mkdir, open, readdir, readFile, realpath, stat, writeFile } from 'node:fs/promises';
import { constants } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import os from 'node:os';
import { syntheticProcessEnvironment } from './synthetic-process-environment.mjs';

// Evidence only: never load the application, repository hooks, dependencies or
// preserved scripts. Every preserved filename ends in .evidence.
export const limits = Object.freeze({ files: 30000, bytes: 2 * 1024 ** 3, fileBytes: 256 * 1024 ** 2 });
const excluded = new Set(['node_modules', 'vendor', 'playwright-report', 'test-results', '.phpunit.cache', '.idea', '.fleet', '.nova', '.zed']);
const aclScript = `
$ErrorActionPreference = 'Stop'
$p = $env:HOA_EVIDENCE_DIRECTORY
$sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User
if ($env:HOA_EVIDENCE_SET_ACL -eq '1') {
  $acl = [System.Security.AccessControl.DirectorySecurity]::new()
  $acl.SetOwner($sid)
  $acl.SetAccessRuleProtection($true, $false)
  foreach ($principal in @($sid, [System.Security.Principal.SecurityIdentifier]::new('S-1-5-18'))) {
    $rule = [System.Security.AccessControl.FileSystemAccessRule]::new($principal, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')
    $acl.AddAccessRule($rule)
  }
  Set-Acl -LiteralPath $p -AclObject $acl
}
$acl = Get-Acl -LiteralPath $p
$allowed = @($sid.Value, 'S-1-5-18')
if (!$acl.AreAccessRulesProtected -or $acl.GetOwner([System.Security.Principal.SecurityIdentifier]).Value -ne $sid.Value) { throw 'Unsafe evidence ACL' }
foreach ($rule in $acl.GetAccessRules($true, $true, [System.Security.Principal.SecurityIdentifier])) {
  if ($rule.AccessControlType -eq 'Allow' -and $rule.IdentityReference.Value -notin $allowed) { throw 'Broad evidence access' }
}
'private-acl-verified'
`;

export function inside(parent, child) {
    const relative = path.relative(path.resolve(parent), path.resolve(child));
    return relative !== '' && relative !== '..' && !relative.startsWith(`..${path.sep}`) && !path.isAbsolute(relative);
}

export function safeRelative(value) {
    if (typeof value !== 'string' || !value || value.includes('\\') || /[:\x00-\x1f]/.test(value)
        || value.split('/').some(part => !part || part === '.' || part === '..' || /[. ]$/.test(part)
            || /^(con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i.test(part)) || path.posix.isAbsolute(value)) {
        throw new Error('Unsafe evidence-relative path.');
    }
    return value;
}

export async function noLinks(filename) {
    const resolved = path.resolve(filename);
    let current = path.parse(resolved).root;
    for (const part of resolved.slice(current.length).split(path.sep).filter(Boolean)) {
        current = path.join(current, part);
        if ((await lstat(current)).isSymbolicLink()) throw new Error('Linked evidence/source ancestor refused.');
    }
    if (path.normalize(await realpath(resolved)).toLowerCase() !== path.normalize(resolved).toLowerCase()) {
        throw new Error('Aliased evidence/source path refused.');
    }
}

export async function privateDirectory(directory, { create = false } = {}) {
    if (process.platform === 'win32' && path.resolve(directory).startsWith('\\\\')) throw new Error('Network evidence paths refused.');
    if (create) await mkdir(directory, { mode: 0o700 }); // Exclusive new directory, never reuse.
    await noLinks(directory);
    if (!(await stat(directory)).isDirectory()) throw new Error('Evidence directory required.');
    if (process.platform === 'win32') {
        const output = execFileSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-EncodedCommand', Buffer.from(aclScript, 'utf16le').toString('base64')], {
            env: { ...syntheticProcessEnvironment(), HOA_EVIDENCE_DIRECTORY: directory, HOA_EVIDENCE_SET_ACL: create ? '1' : '0' },
            windowsHide: true, encoding: 'utf8', timeout: 20000, stdio: ['ignore', 'pipe', 'pipe'],
        });
        if (output.trim() !== 'private-acl-verified') throw new Error('Evidence privacy verification failed.');
    } else {
        const metadata = await stat(directory);
        if ((metadata.mode & 0o077) !== 0 || metadata.uid !== process.getuid()) throw new Error('Evidence permissions must be owner-private.');
    }
}

export async function hashFile(filename) {
    const hash = createHash('sha256');
    for await (const bytes of createReadStream(filename)) hash.update(bytes);
    return hash.digest('hex');
}

export function classify(relative) {
    safeRelative(relative);
    const [top] = relative.split('/');
    if (top === '.git') return 'git-metadata';
    if (/^node_modules\.audit-quarantine-[a-z0-9_-]+$/i.test(top)) return 'quarantine';
    if (excluded.has(top) || /^public\/storage(?:\/|$)/.test(relative)
        || /^storage\/framework(?:\/|$)/.test(relative) || /^storage\/pail(?:\/|$)/.test(relative)
        || /^automation\/hoa-loop\/runs(?:\/|$)/.test(relative)) return null;
    if (relative === 'storage' || /^storage\/app(?:\/|$)/.test(relative)) return 'local-runtime-data';
    if (/^storage\/logs(?:\/|$)/.test(relative) || /\.log$/i.test(relative)) return 'local-logs';
    if (/^public\/build(?:\/|$)/.test(relative)) return 'built-assets';
    if (/(^|\/)(\.env(?:\..*)?|auth\.json|\.npmrc|\.pypirc|id_(rsa|ed25519)(?:\.pub)?)$/i.test(relative)
        || /\.(pem|pfx|p12|key|sqlite(?:-wal|-shm)?)$/i.test(relative)) return 'sensitive-config';
    return 'worktree';
}

async function copyExclusive(source, destination) {
    await mkdir(path.dirname(destination), { recursive: true, mode: 0o700 });
    await noLinks(path.dirname(destination));
    await copyFile(source, destination, constants.COPYFILE_EXCL);
}

export async function collectRepository(repository, run, customLimits = limits) {
    await noLinks(repository);
    await privateDirectory(run);
    if (inside(repository, run) || inside(run, repository) || path.resolve(run) === path.resolve(repository)) throw new Error('Evidence must be outside source.');
    const inventory = { version: 1, provenance: 'owner-assisted-unrecovered-workstation', independentClearance: false,
        collectedAt: new Date().toISOString(), repository, limits: customLimits, entries: [], gaps: [], exclusions: [], bytes: 0,
        limitations: ['not-a-disk-image', 'local-files-only', 'live-database-consistency-not-established', 'no-production-backup',
            'no-credential-rotation', 'no-network-access', 'no-quarantined-code-execution', 'file-access-may-affect-access-timestamps'] };
    const seen = new Set();
    let stopped = false;
    async function walk(relative = '') {
        if (stopped) return;
        const directory = path.join(repository, ...relative.split('/').filter(Boolean));
        await noLinks(directory);
        let children;
        try { children = await readdir(directory, { withFileTypes: true }); }
        catch (error) { inventory.gaps.push({ path: relative, reason: 'directory-unreadable', code: error.code }); return; }
        for (const child of children.sort((a, b) => a.name.localeCompare(b.name))) {
            if (stopped) break;
            const name = relative ? `${relative}/${child.name}` : child.name;
            let scope;
            try { scope = classify(name); } catch { inventory.gaps.push({ path: name, reason: 'unsafe-name' }); continue; }
            const source = path.join(repository, ...name.split('/'));
            try {
                const before = await lstat(source);
                if (before.isSymbolicLink()) { inventory.gaps.push({ path: name, reason: 'link-not-followed' }); continue; }
                if (!scope) { inventory.exclusions.push({ path: name, reason: 'generated-runtime-or-linked-public-alias' }); continue; }
                if (before.isDirectory()) { await walk(name); continue; }
                if (!before.isFile()) { inventory.gaps.push({ path: name, reason: 'not-regular-file' }); continue; }
                if (inventory.entries.length >= customLimits.files || inventory.bytes + before.size > customLimits.bytes) {
                    inventory.gaps.push({ path: name, reason: 'collection-limit-reached' }); stopped = true; break;
                }
                if (before.size > customLimits.fileBytes) { inventory.gaps.push({ path: name, reason: 'file-size-limit' }); continue; }
                const copy = `copies/${scope}/${name}.evidence`;
                if (seen.has(copy.toLowerCase())) throw new Error('Case-colliding evidence path.');
                seen.add(copy.toLowerCase());
                await noLinks(source);
                const originalHash = await hashFile(source);
                const destination = path.join(run, ...copy.split('/'));
                await copyExclusive(source, destination);
                const preservedHash = await hashFile(destination);
                const after = await lstat(source);
                const finalHash = await hashFile(source);
                const stable = originalHash === preservedHash && originalHash === finalHash && before.size === after.size
                    && before.mtimeMs === after.mtimeMs && before.ino === after.ino;
                inventory.entries.push({ path: name, scope, copy, bytes: before.size, sha256: preservedHash,
                    sourceSha256Before: originalHash, sourceSha256After: finalHash, sourceStable: stable,
                    sourceModifiedAt: before.mtime.toISOString(), sourceMode: before.mode });
                inventory.bytes += before.size;
                if (!stable) inventory.gaps.push({ path: name, reason: 'source-changed-during-copy' });
            } catch (error) { inventory.gaps.push({ path: name, reason: 'copy-or-hash-failed', code: error.code || 'GUARD' }); }
        }
    }
    await walk();
    await writeFile(path.join(run, 'manifest.json'), JSON.stringify(inventory, null, 2), { flag: 'wx', mode: 0o600 });
    return inventory;
}

export async function verifyEvidence(run, { restore = false } = {}) {
    await privateDirectory(run);
    await noLinks(path.join(run, 'manifest.json'));
    if ((await stat(path.join(run, 'manifest.json'))).size > 64 * 1024 ** 2) throw new Error('Evidence manifest size limit exceeded.');
    const manifest = JSON.parse(await readFile(path.join(run, 'manifest.json'), 'utf8'));
    if (manifest.version !== 1 || manifest.independentClearance !== false || !Array.isArray(manifest.entries)
        || manifest.entries.length > limits.files) throw new Error('Unsupported evidence manifest.');
    const seen = new Set();
    let totalBytes = 0;
    // Validate the entire manifest before copying even the first file.
    for (const entry of manifest.entries) {
        safeRelative(entry.path); safeRelative(entry.copy);
        if (classify(entry.path) !== entry.scope || entry.copy !== `copies/${entry.scope}/${entry.path}.evidence`
            || !/^[a-f0-9]{64}$/.test(entry.sha256) || seen.has(entry.copy.toLowerCase())
            || !Number.isSafeInteger(entry.bytes) || entry.bytes < 0 || entry.bytes > limits.fileBytes) throw new Error('Unsafe evidence manifest entry.');
        seen.add(entry.copy.toLowerCase());
        totalBytes += entry.bytes;
        if (totalBytes > limits.bytes) throw new Error('Evidence manifest byte limit exceeded.');
    }
    let restored;
    if (restore) {
        restored = path.join(run, `restore-check-${Date.now()}-${process.pid}`);
        await privateDirectory(restored, { create: true });
    }
    let bytes = 0;
    for (const entry of manifest.entries) {
        const filename = path.join(run, ...entry.copy.split('/'));
        await noLinks(filename);
        if (!(await lstat(filename)).isFile() || (await stat(filename)).size !== entry.bytes || await hashFile(filename) !== entry.sha256) {
            throw new Error('Preserved evidence integrity mismatch.');
        }
        bytes += entry.bytes;
        if (bytes > limits.bytes) throw new Error('Evidence verification limit exceeded.');
        if (restored) {
            const target = path.join(restored, ...entry.copy.split('/'));
            await copyExclusive(filename, target);
            if (await hashFile(target) !== entry.sha256) throw new Error('Evidence byte-restore mismatch.');
        }
    }
    const supplemental = [];
    const summaryFile = path.join(run, 'summary.json');
    let summaryExists = false;
    try { await lstat(summaryFile); summaryExists = true; } catch (error) { if (error.code !== 'ENOENT') throw error; }
    if (summaryExists) {
        await noLinks(summaryFile);
        if ((await stat(summaryFile)).size > 64 * 1024) throw new Error('Evidence summary size limit exceeded.');
        const summary = JSON.parse(await readFile(summaryFile, 'utf8'));
        if (summary.manifestSha256 !== await hashFile(path.join(run, 'manifest.json'))) throw new Error('Summary/manifest integrity mismatch.');
        for (const [field, name] of [['historySha256', 'history.json'], ['windowsMetadataSha256', 'windows-metadata.json']]) {
            if (!Object.hasOwn(summary, field)) continue;
            if (!/^[a-f0-9]{64}$/.test(summary[field])) throw new Error('Invalid supplemental checksum.');
            const supplementalFile = path.join(run, name);
            await noLinks(supplementalFile);
            if (await hashFile(supplementalFile) !== summary[field]) throw new Error('Supplemental evidence integrity mismatch.');
            supplemental.push(name);
        }
    }
    return { verifiedFiles: manifest.entries.length, verifiedBytes: bytes, supplementalFilesVerified: supplemental,
        sourceStable: manifest.entries.every(entry => entry.sourceStable === true),
        collectionGaps: manifest.gaps.length, byteRestoreVerified: restore, applicationRestoreVerified: false,
        databaseRestoreVerified: false, independentClearance: false, manifestSha256: await hashFile(path.join(run, 'manifest.json')) };
}

export async function newOwnerRun() {
    const base = path.join(os.homedir(), '.hoa-sec01-owner-evidence');
    try { await privateDirectory(base); }
    catch (error) {
        try { await lstat(base); } catch (missing) {
            if (missing.code === 'ENOENT') await privateDirectory(base, { create: true }); else throw missing;
        }
        await privateDirectory(base); // Existing broad/symlinked directories are never silently repaired.
    }
    const run = path.join(base, `${new Date().toISOString().replace(/[:.]/g, '-')}-${process.pid}`);
    await privateDirectory(run, { create: true });
    return run;
}

export async function writeExclusiveJson(filename, value) {
    const handle = await open(filename, 'wx', 0o600);
    try { await handle.writeFile(JSON.stringify(value, null, 2)); } finally { await handle.close(); }
}
