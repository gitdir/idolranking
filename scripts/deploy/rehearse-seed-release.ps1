[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Backup,
    [Parameter(Mandatory = $true)][string]$MariaDbBin,
    [Parameter(Mandatory = $true)][int]$ExpectedTables,
    [Parameter(Mandatory = $true)][string]$AppRoot
)

$ErrorActionPreference = 'Stop'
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
$bin = (Resolve-Path $MariaDbBin).Path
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
    if ($version -notmatch '^11\.8\.9-MariaDB') { throw 'Expected isolated MariaDB 11.8.9.' }
    Invoke-RehearsalQuery "SET PASSWORD = PASSWORD('$($cfg.DB_PASSWORD)');"
    $env:MYSQL_PWD = $cfg.DB_PASSWORD
    Invoke-RehearsalQuery "CREATE DATABASE $($cfg.DB_DATABASE) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    Import-RehearsalSql $backupFile.FullName
    $tableCount = Invoke-RehearsalQuery "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$($cfg.DB_DATABASE)' AND table_type='BASE TABLE';"
    if ([int]$tableCount -ne $ExpectedTables) { throw "Unexpected restored table count: $tableCount" }
    Write-Host "Restored MariaDB $version with $tableCount base tables."
    $patch = Join-Path $PSScriptRoot '../../sql/patches/20261202_002_manage_fan_garden_seeds.sql'
    $verifier = Join-Path $PSScriptRoot 'verify-fan-garden-seeds.php'
    $snapshot = Join-Path $instance 'preservation.json'
    $existingFlowers = Invoke-RehearsalQuery 'SELECT COUNT(*) FROM idolranking_restore.fan_garden_flowers;'
    if ([int]$existingFlowers -eq 0) {
        Invoke-RehearsalQuery @'
USE idolranking_restore;
SET @owner = (SELECT m.idx FROM members m WHERE m.member_level=10 AND m.is_dummy=0 AND m.status='active'
    AND m.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM fan_gardens g WHERE g.member_idx=m.idx)
    ORDER BY m.idx LIMIT 1);
INSERT INTO fan_gardens (member_idx, revision) VALUES (@owner, 3);
SET @garden = LAST_INSERT_ID();
SET @idol = (SELECT idx FROM idols WHERE status='active' ORDER BY idx LIMIT 1);
SET @item = (SELECT idx FROM fan_garden_items WHERE item_type='flower' ORDER BY idx LIMIT 1);
INSERT INTO fan_garden_flowers (garden_idx, idol_idx, item_idx, name, species_code, color_code,
    rarity_code, affection, growth_stage, replant_vote_baseline)
VALUES (@garden, @idol, @item, 'Seed rehearsal', 'rose', 'red', '', 75, 1, 250);
INSERT INTO fan_garden_placements (garden_idx, flower_idx, position_x, position_y, flip_x, rotation_angle, z_index)
VALUES (@garden, LAST_INSERT_ID(), 450, 330, 1, 90, 2);
'@
    }
    & php $verifier before $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Pre-patch verification failed.' }
    Import-RehearsalSql $patch
    $patchHash = (Get-FileHash $patch -Algorithm SHA256).Hash.ToLowerInvariant()
    Invoke-RehearsalQuery "INSERT INTO idolranking_restore.schema_patch_history (patch_name, applied_by, notes) VALUES ('20261202_002_manage_fan_garden_seeds.sql', 'codex-rehearsal', 'SHA-256 $patchHash');"
    $afterTables = Invoke-RehearsalQuery "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$($cfg.DB_DATABASE)' AND table_type='BASE TABLE';"
    if ([int]$afterTables -ne $ExpectedTables + 1) { throw "Unexpected post-patch table count: $afterTables" }
    & php $verifier after $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Post-patch verification failed.' }
    @{
        backupSha256 = $manifest.sha256
        beforeSha256 = (Get-FileHash $patch -Algorithm SHA256).Hash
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
