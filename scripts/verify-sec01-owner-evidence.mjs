import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { inside, verifyEvidence, privateDirectory, writeExclusiveJson } from './lib/sec01-owner-evidence.mjs';

try {
    if (process.argv.length !== 3) throw new Error('One private evidence directory required.');
    const run = path.resolve(process.argv[2]);
    const repository = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
    if (inside(repository, run) || run === repository) throw new Error('Evidence inside project refused.');
    await privateDirectory(run);
    const result = await verifyEvidence(run, { restore: true });
    await writeExclusiveJson(path.join(run, `verification-${Date.now()}.json`), result);
    console.log(JSON.stringify(result, null, 2));
    if (!result.sourceStable || result.collectionGaps > 0) process.exitCode = 2;
} catch {
    console.error('Evidence verification refused or failed. No application/database restore or security clearance established.');
    process.exitCode = 1;
}
