[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Backup,
    [string]$MariaDbBin,
    [Parameter(Mandatory = $true)][int]$ExpectedTables,
    [int]$ExpectedAddedTables = 0,
    [Parameter(Mandatory = $true)][string]$ExpectedVersion,
    [Parameter(Mandatory = $true)][string]$AppRoot,
    [ValidatePattern('^\d{8}_\d{3}_[a-z0-9_]+\.sql$')][string[]]$PatchName = @('20261202_003_manage_fan_garden_growth_settings.sql'),
    [ValidatePattern('^\d{8}_\d{3}_[a-z0-9_]+\.sql$')][string]$AfterPatchName,
    [ValidatePattern('^[a-z0-9-]+\.php$')][string]$VerifierName = 'verify-fan-garden-growth-settings.php'
)

$ErrorActionPreference = 'Stop'
$orderedPatches = @($PatchName) + @($AfterPatchName | Where-Object { $_ })
for ($i = 1; $i -lt $orderedPatches.Count; $i++) {
    if ([string]::CompareOrdinal($orderedPatches[$i - 1], $orderedPatches[$i]) -ge 0) { throw 'Release patches must be in ledger order.' }
}
$backupFile = Get-Item -LiteralPath $Backup
$manifest = Get-Content -LiteralPath ($backupFile.FullName + '.json') -Raw | ConvertFrom-Json
if ($backupFile.Length -ne $manifest.size -or (Get-FileHash $backupFile.FullName).Hash -ne $manifest.sha256) {
    throw 'Backup checksum or byte count does not match its manifest.'
}

$parent = $backupFile.Directory.FullName
$caller = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
$rules = (Get-Acl -LiteralPath $parent).GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])
if ($rules | Where-Object { $_.AccessControlType -eq 'Allow' -and $_.IdentityReference.Value -notin @($caller, 'S-1-5-32-544') }) {
    throw 'The backup directory allows an unexpected principal.'
}
$project = (Resolve-Path -LiteralPath $AppRoot).Path
if (Test-Path -LiteralPath (Join-Path $project 'bootstrap/cache/config.php')) {
    throw 'Clear the local Laravel configuration cache before rehearsing.'
}
$bin = & (Join-Path $PSScriptRoot 'resolve-mariadb.ps1') -Version $ExpectedVersion -MariaDbBin $MariaDbBin
$instance = Join-Path $parent ('restore-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $instance | Out-Null
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$listener.Start()
$port = $listener.LocalEndpoint.Port
$listener.Stop()
$data = Join-Path $instance 'data'
$client = Join-Path $bin 'mariadb.exe'
$clientArgs = @('--no-defaults', '--skip-ssl', '--protocol=TCP', '--host=127.0.0.1', "--port=$port",
    '--user=root', '--default-character-set=utf8mb4', '--batch', '--skip-column-names')
$cfg = [ordered]@{
    MYSQL_PWD = $null
    APP_ENV = 'testing'
    APP_KEY = 'base64:' + [Convert]::ToBase64String([byte[]](1..32))
    APP_PUBLIC_PATH = Join-Path $project 'public'
    DB_URL = ''
    DB_SOCKET = ''
    DB_CONNECTION = 'mysql'
    DB_HOST = '127.0.0.1'
    DB_PORT = "$port"
    DB_DATABASE = 'idolranking_restore'
    DB_USERNAME = 'root'
    DB_PASSWORD = [Guid]::NewGuid().ToString('N')
    CACHE_STORE = 'array'
}
$cfg.DB_URL = "mysql://root:$($cfg.DB_PASSWORD)@127.0.0.1:$port/idolranking_restore"
$previous = @{}
foreach ($name in $cfg.Keys) {
    $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
    [Environment]::SetEnvironmentVariable($name, $cfg[$name], 'Process')
}

function Invoke-RehearsalQuery([string]$Sql) {
    $Sql | & $client @clientArgs
    if ($LASTEXITCODE -ne 0) { throw 'A rehearsal query failed.' }
}

function Import-RehearsalSql([string]$Path) {
    $result = Start-Process -FilePath $client -ArgumentList ($clientArgs + @('--binary-mode', $cfg.DB_DATABASE)) `
        -RedirectStandardInput $Path -RedirectStandardOutput "$instance/import.out" -RedirectStandardError "$instance/import.err" `
        -WindowStyle Hidden -Wait -PassThru
    if ($result.ExitCode -ne 0) { throw "Import failed for $(Split-Path -Leaf $Path). Inspect $instance/import.err." }
}

$server = $null
$verified = $false
Push-Location $project
try {
    & "$bin/mariadb-install-db.exe" "--datadir=$data" "--port=$port" --silent
    if ($LASTEXITCODE -ne 0) { throw 'Could not initialize isolated MariaDB.' }
    $serverArgs = "--no-defaults --basedir=`"$((Split-Path $bin -Parent))`" --datadir=`"$data`" --port=$port --bind-address=127.0.0.1 --skip-name-resolve --log-error=`"$instance/server.log`""
    $server = Start-Process -FilePath "$bin/mariadbd.exe" -ArgumentList $serverArgs -WindowStyle Hidden -PassThru
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        if ($server.HasExited) { throw 'The temporary MariaDB process exited.' }
        $ErrorActionPreference = 'Continue'
        $version = & $client @clientArgs '--execute=SELECT VERSION()' 2>$null
        $ErrorActionPreference = 'Stop'
        if ($LASTEXITCODE -eq 0 -and $version) { break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $version.StartsWith($ExpectedVersion + '-MariaDB')) { throw "Expected isolated MariaDB $ExpectedVersion." }
    Invoke-RehearsalQuery "SET PASSWORD = PASSWORD('$($cfg.DB_PASSWORD)');"
    $env:MYSQL_PWD = $cfg.DB_PASSWORD
    Invoke-RehearsalQuery "CREATE DATABASE $($cfg.DB_DATABASE) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    Import-RehearsalSql $backupFile.FullName
    $tableCount = Invoke-RehearsalQuery "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$($cfg.DB_DATABASE)' AND table_type='BASE TABLE';"
    if ([int]$tableCount -ne $ExpectedTables) { throw "Unexpected restored table count: $tableCount" }
    Write-Host "Restored MariaDB $version with $tableCount base tables."
    $verifier = Join-Path $PSScriptRoot $VerifierName
    $snapshot = Join-Path $instance 'preservation.json'
    & php $verifier before $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Pre-patch verification failed.' }
    $beforeHashes = @()
    foreach ($beforePatch in $PatchName) {
        $patch = Join-Path $PSScriptRoot "../../sql/patches/$beforePatch"
        Import-RehearsalSql $patch
        $patchHash = (Get-FileHash $patch -Algorithm SHA256).Hash.ToLowerInvariant()
        Invoke-RehearsalQuery "INSERT INTO idolranking_restore.schema_patch_history (patch_name, applied_by, notes) VALUES ('$beforePatch', 'codex-rehearsal', 'SHA-256 $patchHash');"
        $beforeHashes += $patchHash
    }
    $afterHash = $null
    if ($AfterPatchName) {
        & php $verifier intermediate $snapshot
        if ($LASTEXITCODE -ne 0) { throw 'Intermediate verification failed.' }
        $afterPatch = Join-Path $PSScriptRoot "../../sql/patches/$AfterPatchName"
        $afterHash = (Get-FileHash $afterPatch -Algorithm SHA256).Hash
        Import-RehearsalSql $afterPatch
        Invoke-RehearsalQuery "INSERT INTO idolranking_restore.schema_patch_history (patch_name, applied_by, notes) VALUES ('$AfterPatchName', 'codex-rehearsal', 'SHA-256 $($afterHash.ToLowerInvariant())');"
    }
    $afterTables = Invoke-RehearsalQuery "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$($cfg.DB_DATABASE)' AND table_type='BASE TABLE';"
    if ([int]$afterTables -ne ($ExpectedTables + $ExpectedAddedTables)) { throw "Unexpected post-patch table count: $afterTables" }
    & php $verifier after $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Post-patch verification failed.' }
    @{
        backupSha256 = $manifest.sha256
        beforeSha256 = $beforeHashes
        afterSha256 = $afterHash
        verifierSha256 = (Get-FileHash $verifier).Hash
        databaseVersion = $version
        baseTables = [int]$tableCount
    } | ConvertTo-Json | Set-Content -LiteralPath ($backupFile.FullName + '.rehearsal.json') -Encoding UTF8
    $verified = $true
}
finally {
    if ($null -ne $server -and -not $server.HasExited) {
        & "$bin/mariadb-admin.exe" --no-defaults --skip-ssl --protocol=TCP --host=127.0.0.1 "--port=$port" --user=root shutdown
        if (-not $server.WaitForExit(5000)) { Stop-Process -Id $server.Id }
    }
    foreach ($name in $previous.Keys) {
        [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process')
    }
    Pop-Location
    if ($verified) {
        $actual = (Resolve-Path -LiteralPath $instance).Path
        if ($actual.StartsWith($parent + '\', [StringComparison]::OrdinalIgnoreCase) -and
            (Split-Path -Leaf $actual) -cmatch '^restore-[a-f0-9]{32}$') {
            Remove-Item -LiteralPath $actual -Recurse -Force
        }
    } else {
        Write-Host "Restricted rehearsal diagnostics: $instance"
    }
}
