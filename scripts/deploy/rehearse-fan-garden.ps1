[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Backup,
    [Parameter(Mandatory = $true)][string]$MariaDbBin,
    [Parameter(Mandatory = $true)][int]$ExpectedTables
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
$project = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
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
    Invoke-RehearsalQuery @'
USE idolranking_restore;
SELECT 'Member/idol/vote/Heart/ledger counts', (SELECT COUNT(*) FROM members), (SELECT COUNT(*) FROM idols),
    (SELECT COUNT(*) FROM idol_votes), (SELECT COUNT(*) FROM heart_histories), (SELECT COUNT(*) FROM schema_patch_history);
SET @owner = (SELECT idx FROM members WHERE member_level=10 AND is_dummy=0 AND status='active' AND deleted_at IS NULL ORDER BY idx LIMIT 1);
SET @idol = (SELECT idx FROM idols WHERE status='active' ORDER BY idx LIMIT 1);
INSERT INTO fan_gardens (member_idx,revision) VALUES (@owner,3);
SET @garden = LAST_INSERT_ID();
INSERT INTO fan_garden_items (item_code,category_code,item_type,image_path,display_width,display_height)
VALUES ('rehearsal-pot','pots','placeable','images/fan-garden/default-pot.webp',68,57);
SET @item = LAST_INSERT_ID();
INSERT INTO fan_garden_inventory (member_idx,item_idx,acquisition_type) VALUES (@owner,@item,'rehearsal');
SET @inventory = LAST_INSERT_ID();
INSERT INTO fan_garden_flowers (garden_idx,idol_idx,name,species_code,color_code,rarity_code,affection,growth_stage,replant_vote_baseline)
VALUES (@garden,@idol,'Rehearsal flower','rose','red','common',75,2,250);
SET @flower = LAST_INSERT_ID();
INSERT INTO fan_garden_placements (garden_idx,flower_idx,position_x,position_y,z_index) VALUES (@garden,@flower,450,330,0);
INSERT INTO fan_garden_placements (garden_idx,inventory_idx,position_x,position_y,z_index) VALUES (@garden,@inventory,520,330,1);
INSERT INTO fan_garden_item_transactions (member_idx,item_idx,inventory_idx,transaction_type,operation_key)
VALUES (@owner,@item,@inventory,'acquire','rehearsal-acquire');
INSERT INTO idol_votes (member_idx,idol_idx,heart_amount,request_key) VALUES (@owner,@idol,10250,'rehearsal-vote');
'@

    $before = Join-Path $project 'sql/patches/20261201_004_unify_fan_garden_item_master.sql'
    $after = Join-Path $project 'sql/patches/20261201_005_separate_fan_garden_pots.sql'
    $verifier = Join-Path $PSScriptRoot 'verify-fan-garden-release.php'
    $snapshot = Join-Path $instance 'preservation.json'
    & php $verifier before $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Pre-patch verification failed.' }
    Import-RehearsalSql $before
    & php $verifier intermediate $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Intermediate-code verification failed.' }
    Import-RehearsalSql $after
    & php $verifier after $snapshot
    if ($LASTEXITCODE -ne 0) { throw 'Final-code verification failed.' }
    @{
        backupSha256 = $manifest.sha256
        beforeSha256 = (Get-FileHash $before).Hash
        afterSha256 = (Get-FileHash $after).Hash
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
