<#
.SYNOPSIS
  Build an ionCube-encoded release package of the HIMS Laravel project (Windows).

.DESCRIPTION
  This script does NOT encrypt PHP by itself. It calls your installed ionCube Encoder CLI
  to protect proprietary app/ code, then packages a client-ready folder.

  Prerequisites:
    1. Buy/install ionCube Encoder (Pro recommended for domain/IP license locks).
    2. Know the path to the PHP 8.2 encoder EXE, e.g.:
         C:\Program Files\ionCube Encoder 15\ioncube_encoder82.exe
       (Exact path depends on your ionCube install / edition.)
    3. Run from a clean git working tree when possible.

.PARAMETER EncoderPath
  Full path to ioncube_encoder82.exe (or encoder matching PHP 8.2 syntax).

.PARAMETER SourceRoot
  Project root (defaults to repo root: ../../ from this script).

.PARAMETER OutputRoot
  Where to write the encoded package (default: <SourceRoot>\dist-encoded).

.PARAMETER SkipComposer
  Skip composer install --no-dev in the staging folder.

.PARAMETER DryRun
  Print planned actions without running the encoder.

.EXAMPLE
  .\Encode-Hims.ps1 -EncoderPath "C:\Program Files\ionCube Encoder 15\ioncube_encoder82.exe"

.EXAMPLE
  .\Encode-Hims.ps1 -EncoderPath "D:\tools\ioncube\ioncube_encoder82.exe" -DryRun
#>

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$EncoderPath,

    [Parameter(Mandatory = $false)]
    [string]$SourceRoot = "",

    [Parameter(Mandatory = $false)]
    [string]$OutputRoot = "",

    [switch]$SkipComposer,
    [switch]$DryRun
)

$ErrorActionPreference = "Stop"

function Write-Step([string]$Message) {
    Write-Host ""
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Assert-PathExists([string]$Path, [string]$Label) {
    if (-not (Test-Path -LiteralPath $Path)) {
        throw "$Label not found: $Path"
    }
}

function Get-RepoRoot {
    # scripts/encode -> scripts -> repo root
    return (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
}

if ([string]::IsNullOrWhiteSpace($SourceRoot)) {
    $SourceRoot = Get-RepoRoot
}
$SourceRoot = (Resolve-Path -LiteralPath $SourceRoot).Path

if ([string]::IsNullOrWhiteSpace($OutputRoot)) {
    $OutputRoot = Join-Path $SourceRoot "dist-encoded"
}

$configPath = Join-Path $PSScriptRoot "encode-config.json"
Assert-PathExists $configPath "encode-config.json"
Assert-PathExists $EncoderPath "ionCube encoder"
Assert-PathExists (Join-Path $SourceRoot "artisan") "Laravel artisan (is SourceRoot correct?)"
Assert-PathExists (Join-Path $SourceRoot "app") "app/ directory"

$config = Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$packageName = "hims-encoded-$stamp"
$stagingRoot = Join-Path $OutputRoot "_staging-$stamp"
$packageRoot = Join-Path $OutputRoot $packageName

Write-Step "HIMS ionCube encode package"
Write-Host "Source : $SourceRoot"
Write-Host "Staging: $stagingRoot"
Write-Host "Output : $packageRoot"
Write-Host "Encoder: $EncoderPath"
Write-Host "PHP    : $($config.php_target)"

if ($DryRun) {
    Write-Host ""
    Write-Host "DRY RUN — will encode these paths:" -ForegroundColor Yellow
    foreach ($p in $config.encode_paths) {
        Write-Host "  ENCODE  $p"
    }
    Write-Host "Blade templates (*.blade.php) will be copied, not encoded."
    Write-Host "vendor/ will be installed/copied as plain Composer packages."
    Write-Host ".env will NOT be copied (use .env.example on server)."
    exit 0
}

Write-Step "Create staging copy (exclude secrets / junk)"
New-Item -ItemType Directory -Force -Path $stagingRoot | Out-Null

# Robocopy: /E copy subdirs, /XD exclude dirs, /XF exclude files, /NFL /NDL quieter
$excludeDirs = @(
    ".git", ".cursor", ".idea", ".vscode", ".zed",
    "node_modules", "vendor", "vendor_old",
    "tests", "dist-encoded",
    "storage\logs", "storage\framework\cache", "storage\framework\sessions", "storage\framework\views", "storage\pail"
)
$excludeFiles = @(
    ".env", ".env.backup", ".env.production",
    "phpunit.xml", "phpunit.xml.dist",
    "Homestead.json", "Homestead.yaml", "auth.json"
)

$xdArgs = @()
foreach ($d in $excludeDirs) { $xdArgs += @("/XD", (Join-Path $SourceRoot $d)) }
# /XD with absolute paths can be awkward; use relative names from source
$xdArgs = @("/XD") + $excludeDirs

$xfArgs = @("/XF") + $excludeFiles

$robolog = Join-Path $OutputRoot "robocopy-$stamp.log"
New-Item -ItemType Directory -Force -Path $OutputRoot | Out-Null

$roboArgs = @(
    $SourceRoot,
    $stagingRoot,
    "/E",
    "/COPY:DAT",
    "/R:1",
    "/W:1",
    "/NFL", "/NDL", "/NJH", "/NJS",
    "/LOG:$robolog"
) + $xdArgs + $xfArgs

& robocopy @roboArgs | Out-Null
# Robocopy exit codes 0-7 are success/warning; >=8 is failure
if ($LASTEXITCODE -ge 8) {
    throw "Robocopy failed with exit code $LASTEXITCODE. See $robolog"
}

# Ensure storage skeleton exists
@(
    "storage\app\public",
    "storage\framework\cache",
    "storage\framework\sessions",
    "storage\framework\views",
    "storage\logs"
) | ForEach-Object {
    New-Item -ItemType Directory -Force -Path (Join-Path $stagingRoot $_) | Out-Null
}

if (-not (Test-Path (Join-Path $stagingRoot ".env.example"))) {
    Write-Host "WARNING: .env.example missing in staging." -ForegroundColor Yellow
}

Write-Step "Install production Composer dependencies in staging"
if (-not $SkipComposer) {
    Push-Location $stagingRoot
    try {
        if (Get-Command composer -ErrorAction SilentlyContinue) {
            & composer install --no-dev --optimize-autoloader --no-interaction
            if ($LASTEXITCODE -ne 0) {
                throw "composer install failed with exit code $LASTEXITCODE"
            }
        } else {
            Write-Host "composer not in PATH — copying vendor from source instead." -ForegroundColor Yellow
            if (Test-Path (Join-Path $SourceRoot "vendor")) {
                & robocopy (Join-Path $SourceRoot "vendor") (Join-Path $stagingRoot "vendor") /E /COPY:DAT /R:1 /W:1 /NFL /NDL /NJH /NJS | Out-Null
                if ($LASTEXITCODE -ge 8) {
                    throw "Failed to copy vendor/ from source."
                }
            } else {
                throw "No composer and no source vendor/. Run composer install first."
            }
        }
    } finally {
        Pop-Location
    }
} else {
    Write-Host "SkipComposer set — copying vendor/ from source if present."
    if (Test-Path (Join-Path $SourceRoot "vendor")) {
        & robocopy (Join-Path $SourceRoot "vendor") (Join-Path $stagingRoot "vendor") /E /COPY:DAT /R:1 /W:1 /NFL /NDL /NJH /NJS | Out-Null
        if ($LASTEXITCODE -ge 8) {
            throw "Failed to copy vendor/."
        }
    }
}

Write-Step "Run ionCube Encoder on proprietary PHP (app/)"
# Strategy:
#  - Copy whole staging project as-is into package root first
#  - Then encode app/ in-place into package (or encode staging app -> package app)
#
# ionCube pattern:
#   ioncube_encoder82.exe --allow-reflection-all --copy "@/*/" --encode "<app>" "<project>" -o "<out>"

New-Item -ItemType Directory -Force -Path $packageRoot | Out-Null

$encodeArgs = @(
    "--allow-reflection-all",
    "--ignore", "*.blade.php",
    "--copy", "@/*/"
)

foreach ($rel in $config.encode_paths) {
    $absEncode = Join-Path $stagingRoot $rel
    Assert-PathExists $absEncode "Encode path '$rel'"
    $encodeArgs += @("--encode", $absEncode)
}

$encodeArgs += @(
    $stagingRoot,
    "-o", $packageRoot
)

Write-Host "Command:"
Write-Host ("  `"$EncoderPath`" " + ($encodeArgs -join " "))

& $EncoderPath @encodeArgs
if ($LASTEXITCODE -ne 0) {
    throw "ionCube Encoder failed with exit code $LASTEXITCODE"
}

Write-Step "Post-encode safety checks"
$sample = Join-Path $packageRoot "app\Http\Controllers\IpdBillingController.php"
if (Test-Path -LiteralPath $sample) {
    $head = Get-Content -LiteralPath $sample -TotalCount 5 -ErrorAction SilentlyContinue
    $joined = ($head -join "`n")
    if ($joined -match "namespace App\\Http\\Controllers" -and $joined -notmatch "ionCube|HR\+|SG\+") {
        Write-Host "WARNING: Sample controller still looks like plain PHP source." -ForegroundColor Yellow
        Write-Host "Verify EncoderPath targets the correct ionCube binary and license is active." -ForegroundColor Yellow
    } else {
        Write-Host "Sample app file appears encoded/protected." -ForegroundColor Green
    }
} else {
    Write-Host "WARNING: Expected encoded controller missing: $sample" -ForegroundColor Yellow
}

# Never ship .env
$envOut = Join-Path $packageRoot ".env"
if (Test-Path -LiteralPath $envOut) {
    Remove-Item -LiteralPath $envOut -Force
    Write-Host "Removed .env from package (must configure on server)."
}

Write-Step "Write deploy notes into package"
$notes = @"
HIMS encoded release: $packageName
Built: $(Get-Date -Format "yyyy-MM-dd HH:mm:ss")
PHP target for encode: $($config.php_target)

SERVER REQUIREMENTS
- PHP $($config.php_target)+ (match encode target; prefer same minor)
- ionCube Loader enabled for that PHP version
- MySQL/MariaDB, required PHP extensions (same as normal HIMS)

DEPLOY
1. Upload this folder to the Linux server (document root should point to /public).
2. Create .env from .env.example (never commit secrets).
3. php artisan key:generate
4. php artisan migrate --force   (if deploying schema)
5. php artisan storage:link
6. php artisan config:cache && php artisan route:cache && php artisan view:cache
7. Set Hostinger/Linux cron: * * * * * php artisan schedule:run
8. Prefer QUEUE_AUTO_DRAIN=true on shared hosting

LICENSE (Pro/Cerberus)
- Generate ionCube license for client domain/IP if you use licensing features.
- Place license file where your encode settings expect it.

WHAT WAS PROTECTED
- Encoded: $($config.encode_paths -join ", ")
- Not encoded: vendor/, resources/views (Blade), routes/, config/, database/, public/

SMOKE TEST
- Login
- IPD admit / bed charges
- Money receipt + refund
- Estimate bill (manual time entry)
- Final bill preview/generate
- Bed Wise Report + Excel/PDF
"@
Set-Content -LiteralPath (Join-Path $packageRoot "DEPLOY-ENCODED.txt") -Value $notes -Encoding UTF8

Write-Step "Cleanup staging"
Remove-Item -LiteralPath $stagingRoot -Recurse -Force -ErrorAction SilentlyContinue

Write-Host ""
Write-Host "DONE. Encoded package:" -ForegroundColor Green
Write-Host "  $packageRoot"
Write-Host ""
Write-Host "Next: enable ionCube Loader on the client Linux PHP, upload package, configure .env, smoke-test."
