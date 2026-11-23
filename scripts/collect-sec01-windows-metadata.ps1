param([Parameter(Mandatory=$true)][string]$OutputFile)
$ErrorActionPreference = 'Stop'

# Read-only local diagnostics. No scan, cleanup, quarantine, reboot or network
# request is started. Raw paths/arguments stay only in the restricted output.
$directory = Split-Path -Parent $OutputFile
$base = Join-Path ([Environment]::GetFolderPath('UserProfile')) '.hoa-sec01-owner-evidence'
$resolved = [IO.Path]::GetFullPath($directory)
if ((Split-Path -Parent $resolved) -ne $base -or (Split-Path -Leaf $OutputFile) -ne 'windows-metadata.json' -or (Test-Path -LiteralPath $OutputFile)) { throw 'Unsafe evidence output' }
foreach ($part in @($base, $directory)) {
    if ((Get-Item -LiteralPath $part -Force).Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'Linked output refused' }
    $acl = Get-Acl -LiteralPath $part
    $sid = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    if (!$acl.AreAccessRulesProtected -or $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value -ne $sid) { throw 'Unprotected output refused' }
    foreach ($rule in $acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])) {
        if ($rule.AccessControlType -eq 'Allow' -and $rule.IdentityReference.Value -notin @($sid, 'S-1-5-18')) { throw 'Broad output access refused' }
    }
}
$checks = [ordered]@{}
$gaps = [Collections.Generic.List[object]]::new()
function Record-Check([string]$Name, [scriptblock]$Read) {
    try { $checks[$Name] = & $Read }
    catch {
        if ($_.FullyQualifiedErrorId -like 'NoMatchingEventsFound*') {
            $checks[$Name] = @()
            $gaps.Add(@{check=$Name;reason='no-retained-matching-events-history-unverified'})
        } else { $gaps.Add(@{check=$Name;reason='unavailable-or-access-denied';errorType=$_.Exception.GetType().Name}) }
    }
}
Record-Check 'operatingSystem' { Get-CimInstance Win32_OperatingSystem -OperationTimeoutSec 15 | Select-Object Caption,Version,BuildNumber,LastBootUpTime }
Record-Check 'defenderStatus' { Get-MpComputerStatus | Select-Object AMServiceEnabled,AntivirusEnabled,RealTimeProtectionEnabled,AntivirusSignatureLastUpdated,QuickScanEndTime,FullScanEndTime }
Record-Check 'startup' { @(Get-CimInstance Win32_StartupCommand -OperationTimeoutSec 15 | Select-Object -First 200 Name,Command,Location,User) }
Record-Check 'services' { @(Get-CimInstance Win32_Service -OperationTimeoutSec 15 | Select-Object -First 1000 Name,State,StartMode,PathName,StartName) }
Record-Check 'tasks' {
    @(Get-ScheduledTask | Select-Object -First 1000 | ForEach-Object { [pscustomobject]@{name=$_.TaskName;path=$_.TaskPath;state=[string]$_.State;actions=@($_.Actions | Select-Object Execute,Arguments,WorkingDirectory)} })
}
Record-Check 'processes' { @(Get-CimInstance Win32_Process -OperationTimeoutSec 15 | Select-Object -First 1500 ProcessId,ParentProcessId,Name,ExecutablePath,CommandLine,CreationDate) }
Record-Check 'connections' { @(Get-NetTCPConnection | Select-Object -First 2000 State,LocalAddress,LocalPort,RemoteAddress,RemotePort,OwningProcess) }
foreach ($eventScope in @(
    @{name='serviceInstallation';log='System';ids=@(7045)},
    @{name='securityLogCleared';log='Security';ids=@(1102)},
    @{name='taskChanges';log='Microsoft-Windows-TaskScheduler/Operational';ids=@(106,140,141)},
    @{name='powershell';log='Microsoft-Windows-PowerShell/Operational';ids=@(4103,4104)}
)) {
    $name=$eventScope.name; $log=$eventScope.log; $ids=$eventScope.ids
    Record-Check $name {
        # Metadata only: do not dump event messages containing user input/tokens.
        @(Get-WinEvent -FilterHashtable @{LogName=$log;Id=$ids;StartTime=[datetime]'2026-09-27T00:00:00'} -MaxEvents 50 |
            Select-Object Id,RecordId,TimeCreated,ProviderName,LevelDisplayName)
    }
}
foreach ($cap in @(
    @{name='startup';max=200}, @{name='services';max=1000}, @{name='tasks';max=1000},
    @{name='processes';max=1500}, @{name='connections';max=2000},
    @{name='serviceInstallation';max=50}, @{name='securityLogCleared';max=50}, @{name='taskChanges';max=50}, @{name='powershell';max=50}
)) {
    if (@($checks[$cap.name]).Count -ge $cap.max) { $gaps.Add(@{check=$cap.name;reason='result-cap-reached-completeness-unverified'}) }
}
$known = '596dcc9fda875309ff85eba09cf5a97d|eth_getBlockByNumber|eth_blockNumber'
$review = '(-enc(odedcommand)?\b|FromBase64String)'
$scan = @($checks['startup'], $checks['services'], $checks['tasks'], $checks['processes']) | ConvertTo-Json -Depth 8
$summary = [ordered]@{
    checksCompleted=@($checks.Keys).Count
    gaps=$gaps.Count
    knownLoaderMarkerPresent=[bool]($scan -match $known)
    genericReviewPatternPresent=[bool]($scan -match $review)
    patternMatchesAreNotMalwareVerdicts=$true
    collectorProcessId=$PID
    hostTrustEstablished=$false
    independentClearance=$false
}
$payload = [ordered]@{collectedAtUtc=[DateTime]::UtcNow.ToString('o');provenance='owner-assisted-unrecovered-workstation';summary=$summary;checks=$checks;gaps=@($gaps.ToArray());
    limitations=@('bounded-live-snapshot','counts-may-be-capped','no-memory-or-disk-image','event-metadata-not-full-log-preservation','missing-history-not-excluded','host-may-report-unreliable-data','no-services-tasks-or-security-settings-changed')}
$bytes = [Text.UTF8Encoding]::new($false).GetBytes(($payload | ConvertTo-Json -Depth 12))
$stream = [IO.File]::Open($OutputFile, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write, [IO.FileShare]::None)
try { $stream.Write($bytes, 0, $bytes.Length) } finally { $stream.Dispose() }
$summary | ConvertTo-Json -Compress
