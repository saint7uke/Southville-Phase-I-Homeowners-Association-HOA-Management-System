import { newOwnerRun } from './lib/sec01-owner-evidence.mjs';
import { collectWindowsCommands } from './lib/sec01-windows-commands.mjs';

try {
    if (process.argv.length !== 2 || process.platform !== 'win32') throw new Error('Windows, no arguments required.');
    const run = await newOwnerRun();
    console.log(`Private Windows diagnostic evidence: ${run}`);
    const summary = await collectWindowsCommands(run, { progress: name => console.log(`Read-only check: ${name}`) });
    console.log(JSON.stringify(summary, null, 2));
    if (summary.gapCount) process.exitCode = 2;
    if (summary.knownLoaderMarkerPresent) process.exitCode = 3;
} catch {
    console.error('Read-only command collection incomplete. No policy change or clearance implied.');
    process.exitCode = 1;
}
