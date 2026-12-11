param(
    [Parameter(Mandatory = $true)][ValidatePattern('^\d+\.\d+\.\d+$')][string]$Version,
    [string]$ToolsRoot,
    [string]$MariaDbBin
)

$ErrorActionPreference = 'Stop'
if (-not $ToolsRoot) {
    $ToolsRoot = if ($env:IDOLRANKING_TOOLS_DIR) { $env:IDOLRANKING_TOOLS_DIR }
        else { Join-Path (Split-Path $PSScriptRoot -Qualifier) 'tools\mariadb' }
}
$candidates = @()
if ($MariaDbBin) { $candidates += $MariaDbBin }
$candidates += (Join-Path $ToolsRoot "$Version\mariadb-$Version-winx64\bin")
$candidates += (Join-Path $ToolsRoot "$Version\bin")
foreach ($candidate in $candidates) {
    $server = Join-Path $candidate 'mariadbd.exe'
    if (-not (Test-Path -LiteralPath $server -PathType Leaf)) { continue }
    if (@('mariadb.exe', 'mariadb-admin.exe', 'mariadb-install-db.exe') | Where-Object { -not (Test-Path -LiteralPath (Join-Path $candidate $_) -PathType Leaf) }) { continue }
    $ErrorActionPreference = 'Continue'
    $reported = & $server --version 2>$null
    $ErrorActionPreference = 'Stop'
    if ($LASTEXITCODE -eq 0 -and $reported -match "\b$([regex]::Escape($Version))-MariaDB\b") {
        return (Resolve-Path -LiteralPath $candidate).Path
    }
}
$destination = Join-Path $ToolsRoot $Version
if (-not (Test-Path -LiteralPath $destination)) { New-Item -ItemType Directory -Path $destination -Force | Out-Null }
$archive = Join-Path $destination "mariadb-$Version-winx64.zip"
$uri = "https://archive.mariadb.org/mariadb-$Version/winx64-packages/mariadb-$Version-winx64.zip"
try {
    if (-not (Test-Path -LiteralPath $archive)) { Invoke-WebRequest -Uri $uri -OutFile $archive -ErrorAction Stop }
    Expand-Archive -LiteralPath $archive -DestinationPath $destination -Force
    $candidate = Join-Path $destination "mariadb-$Version-winx64\bin"
    $server = Join-Path $candidate 'mariadbd.exe'
    $ErrorActionPreference = 'Continue'
    $reported = & $server --version 2>$null
    $ErrorActionPreference = 'Stop'
    if ($LASTEXITCODE -ne 0 -or $reported -notmatch "\b$([regex]::Escape($Version))-MariaDB\b" -or
        (@('mariadb.exe', 'mariadb-admin.exe', 'mariadb-install-db.exe') | Where-Object { -not (Test-Path -LiteralPath (Join-Path $candidate $_) -PathType Leaf) })) {
        throw 'The acquired archive does not contain the expected MariaDB executables.'
    }
    return (Resolve-Path -LiteralPath $candidate).Path
} catch {
    throw "Could not acquire and validate official MariaDB $Version at $destination. $($_.Exception.Message)"
}
