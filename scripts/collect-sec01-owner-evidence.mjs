import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { readFile } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { collectRepository, newOwnerRun, verifyEvidence, writeExclusiveJson, hashFile, noLinks, safeRelative } from './lib/sec01-owner-evidence.mjs';
import { syntheticProcessEnvironment } from './lib/synthetic-process-environment.mjs';

if (process.argv.length !== 2 || process.platform !== 'win32') throw new Error('Run without arguments on the affected Windows workstation.');
const repository = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
let run;
try {
    run = await newOwnerRun();
    console.log(`Private owner-assisted evidence: ${run}`);
    console.log('Preserving local bytes only; no application, Git hooks, quarantined code or production access.');
    const manifest = await collectRepository(repository, run);
    console.log(`Preserved ${manifest.entries.length} local files; verifying hashes and a byte-only restore.`);
    const verification = await verifyEvidence(run, { restore: true });
    let history;
    try {
        // Read HEAD/ref bytes directly: even a partial Git clone must not start
        // an automatic object fetch or invoke repository-configured programs.
        const headFile = path.join(repository, '.git/HEAD');
        await noLinks(headFile);
        const head = (await readFile(headFile, 'utf8')).trim();
        let object = head;
        if (head.startsWith('ref: ')) {
            const ref = safeRelative(head.slice(5));
            if (!ref.startsWith('refs/')) throw new Error('Invalid local reference.');
            const refFile = path.join(repository, '.git', ...ref.split('/'));
            await noLinks(refFile);
            object = (await readFile(refFile, 'utf8')).trim();
        }
        if (!/^[a-f0-9]{40}$/.test(object)) throw new Error('Invalid local object identity.');
        history = { head: object, documentedIncidentRevisions: ['6b8aaa1', 'c0d8d40', '4fe268d', '5a0347d'],
            incidentObjectsReexamined: false, rawGitObjectFilesPreserved: manifest.entries.some(entry => entry.path.startsWith('.git/objects/'))
                && !manifest.gaps.some(gap => gap.path.startsWith('.git/')), attributionEstablished: false,
            limitation: 'Documented incident revisions are references to prior findings, not newly authenticated history.' };
    } catch { history = { unavailable: true, attributionEstablished: false }; }
    await writeExclusiveJson(path.join(run, 'history.json'), history);
    verification.historySha256 = await hashFile(path.join(run, 'history.json'));
    console.log('Collecting bounded Windows metadata; no scans, cleanup or security-setting changes.');
    let windows;
    try {
        execFileSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-File',
            path.join(repository, 'scripts/collect-sec01-windows-metadata.ps1'), '-OutputFile', path.join(run, 'windows-metadata.json')], {
            env: syntheticProcessEnvironment(), windowsHide: true, encoding: 'utf8', timeout: 120000,
            stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 1024 * 1024,
        });
        const metadataFile = path.join(run, 'windows-metadata.json');
        await noLinks(metadataFile);
        windows = JSON.parse(await readFile(metadataFile, 'utf8')).summary;
        verification.windowsMetadataSha256 = await hashFile(path.join(run, 'windows-metadata.json'));
    } catch { windows = { unavailable: true, independentClearance: false }; }
    const summary = { ...verification, windows, historyAvailable: !history.unavailable, scopes: Object.fromEntries([...new Set(manifest.entries.map(entry => entry.scope))]
        .map(scope => [scope, manifest.entries.filter(entry => entry.scope === scope).length])),
    releaseBlocked: true, productionAccessed: false, credentialsRotated: false, realMessagesSent: false };
    await writeExclusiveJson(path.join(run, 'summary.json'), summary);
    console.log(JSON.stringify(summary, null, 2));
    if (!verification.sourceStable || verification.collectionGaps > 0 || windows.unavailable || windows.gaps > 0 || history.unavailable) process.exitCode = 2;
    if (windows.knownLoaderMarkerPresent) process.exitCode = 3;
} catch {
    // Do not print command lines, raw errors, credentials, paths inside evidence
    // or remove partial copies. They may be useful for the next investigation.
    console.error('Collection incomplete. Private partial evidence was retained; no clearance implied.');
    if (run) await writeExclusiveJson(path.join(run, 'incomplete.json'), { incomplete: true, independentClearance: false, recordedAt: new Date().toISOString() }).catch(() => {});
    process.exitCode = 1;
}
