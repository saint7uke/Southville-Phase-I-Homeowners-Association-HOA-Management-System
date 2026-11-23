import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { privateDirectory, writeExclusiveJson, hashFile } from './sec01-owner-evidence.mjs';
import { syntheticProcessEnvironment } from './synthetic-process-environment.mjs';

// Explicit individual read-only commands. No script-file loading, dot sourcing,
// policy override, dynamic code loading or user-supplied command is supported.
export const windowsQueries = Object.freeze({
    executionPolicy: "Get-ExecutionPolicy -List | Select-Object @{Name='scope';Expression={[string]$_.Scope}},@{Name='policy';Expression={[string]$_.ExecutionPolicy}}",
    operatingSystem: 'Get-CimInstance Win32_OperatingSystem -OperationTimeoutSec 15 | Select-Object Caption,Version,BuildNumber,LastBootUpTime',
    defenderStatus: 'Get-MpComputerStatus | Select-Object AMServiceEnabled,AntivirusEnabled,RealTimeProtectionEnabled,AntivirusSignatureLastUpdated,QuickScanEndTime,FullScanEndTime',
    startup: 'Get-CimInstance Win32_StartupCommand -OperationTimeoutSec 15 | Select-Object -First 200 Name,Command,Location,User',
    services: 'Get-CimInstance Win32_Service -OperationTimeoutSec 15 | Select-Object -First 1000 Name,State,StartMode,PathName,StartName',
    tasks: "Get-ScheduledTask | Select-Object -First 1000 | ForEach-Object { [pscustomobject]@{name=$_.TaskName;path=$_.TaskPath;state=[string]$_.State;actions=@($_.Actions | Select-Object Execute,Arguments,WorkingDirectory)} }",
    processes: 'Get-CimInstance Win32_Process -OperationTimeoutSec 15 | Select-Object -First 1500 ProcessId,ParentProcessId,Name,ExecutablePath,CommandLine,CreationDate',
    connections: 'Get-NetTCPConnection | Select-Object -First 2000 State,LocalAddress,LocalPort,RemoteAddress,RemotePort,OwningProcess',
    serviceEvents: "Get-WinEvent -FilterHashtable @{LogName='System';Id=7045;StartTime=[datetime]'2026-09-27T00:00:00+08:00'} -MaxEvents 50 | Select-Object Id,RecordId,TimeCreated,ProviderName,LevelDisplayName",
    taskEvents: "Get-WinEvent -FilterHashtable @{LogName='Microsoft-Windows-TaskScheduler/Operational';Id=106,140,141;StartTime=[datetime]'2026-09-27T00:00:00+08:00'} -MaxEvents 50 | Select-Object Id,RecordId,TimeCreated,ProviderName,LevelDisplayName",
    powershellEvents: "Get-WinEvent -FilterHashtable @{LogName='Microsoft-Windows-PowerShell/Operational';Id=4103,4104;StartTime=[datetime]'2026-09-27T00:00:00+08:00'} -MaxEvents 50 | Select-Object Id,RecordId,TimeCreated,ProviderName,LevelDisplayName",
    clearedSecurityLogEvents: "Get-WinEvent -FilterHashtable @{LogName='Security';Id=1102;StartTime=[datetime]'2026-09-27T00:00:00+08:00'} -MaxEvents 50 | Select-Object Id,RecordId,TimeCreated,ProviderName,LevelDisplayName",
});
const caps = { startup: 200, services: 1000, tasks: 1000, processes: 1500, connections: 2000,
    serviceEvents: 50, taskEvents: 50, powershellEvents: 50, clearedSecurityLogEvents: 50 };

function execute(query) {
    const command = `[Console]::OutputEncoding=[Text.UTF8Encoding]::new($false); $ErrorActionPreference='Stop'; try { $rows=@(${query}); @{ok=$true;rows=$rows} | ConvertTo-Json -Depth 8 -Compress } catch { @{ok=$false;errorType=$_.Exception.GetType().Name;noRetainedMatches=($_.FullyQualifiedErrorId -like 'NoMatchingEventsFound*')} | ConvertTo-Json -Compress }`;
    try {
        const stdout = execFileSync('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command', command], {
            env: syntheticProcessEnvironment(), windowsHide: true, encoding: 'utf8', timeout: 25000,
            stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 4 * 1024 ** 2,
        });
        return { data: JSON.parse(stdout.trim()) };
    } catch (error) {
        // Raw diagnostics stay private; never interpolate them into progress.
        return { data: { ok: false, reason: 'command-failed-or-timeout' }, stdout: String(error.stdout || ''), stderr: String(error.stderr || ''),
            code: error.code || null, signal: error.signal || null };
    }
}

export async function collectWindowsCommands(run, { query = execute, progress = () => {} } = {}) {
    await privateDirectory(run);
    const checks = {};
    const gaps = [];
    for (const [name, source] of Object.entries(windowsQueries)) {
        progress(name);
        const result = query(source, name);
        checks[name] = result;
        if (result.data?.ok !== true) gaps.push({ check: name, reason: result.data?.noRetainedMatches
            ? 'no-retained-matching-events-history-unverified' : 'unavailable-failed-or-access-denied' });
        else if (caps[name] && result.data.rows?.length >= caps[name]) gaps.push({ check: name, reason: 'result-cap-reached-completeness-unverified' });
    }
    const raw = JSON.stringify(checks);
    const summary = { method: 'explicit-read-only-command-sessions', checksCompleted: Object.values(checks).filter(result => result.data?.ok === true).length,
        gapCount: gaps.length, gaps, knownLoaderMarkerPresent: /596dcc9fda875309ff85eba09cf5a97d|eth_getBlockByNumber|eth_blockNumber/i.test(raw),
        genericReviewPatternPresent: /-enc(?:odedcommand)?\b|FromBase64String/i.test(raw), patternMatchesAreNotMalwareVerdicts: true,
        policyChanged: false, credentialsRotated: false, productionAccessed: false, hostTrustEstablished: false, independentClearance: false };
    const output = path.join(run, 'windows-command-metadata.json');
    await writeExclusiveJson(output, { collectedAtUtc: new Date().toISOString(), provenance: 'owner-assisted-unrecovered-workstation',
        checks, summary, limitations: ['bounded-live-snapshot', 'event-metadata-only', 'not-a-memory-or-disk-image',
            'missing-history-not-excluded', 'current-host-may-report-unreliable-data', 'no-persistence-cleanup-or-security-setting-change'] });
    summary.metadataSha256 = await hashFile(output);
    await writeExclusiveJson(path.join(run, 'windows-command-summary.json'), summary);
    return summary;
}
