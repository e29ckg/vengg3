[CmdletBinding()]
param([string]$OutputDirectory = '', [switch]$Force)

$ErrorActionPreference = 'Stop'
if ($PSVersionTable.PSEdition -ne 'Core') {
    $pwsh = Get-Command pwsh.exe -ErrorAction SilentlyContinue
    if (-not $pwsh) { throw 'Build with PowerShell 7 (pwsh). The target installer still supports Windows PowerShell 5.1.' }
    & $pwsh.Source -NoProfile -File $PSCommandPath @PSBoundParameters
    exit $LASTEXITCODE
}
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
if (-not $OutputDirectory) { $OutputDirectory = Join-Path $root 'dist' }
$output = [IO.Path]::GetFullPath($OutputDirectory)
$null = New-Item -ItemType Directory -Path $output -Force
$archive = Join-Path $output 'vengg3-native-windows.zip'
if ((Test-Path -LiteralPath $archive) -and -not $Force) { throw 'ZIP already exists. Use -Force to replace it.' }
$npm = (Get-Command npm.cmd -ErrorAction Stop).Source
$composer = (Get-Command composer.bat -ErrorAction Stop).Source
$nodeVersion = (& node --version).TrimStart('v')
if ($LASTEXITCODE -ne 0 -or [version]$nodeVersion -lt [version]'22.13.0') { throw 'Node.js 22.13+ is required on the build machine.' }
$files = & git -C $root -c core.quotepath=false ls-files --cached --others --exclude-standard
if ($LASTEXITCODE -ne 0) { throw 'Git is required on the build machine.' }
$sources = @($files | Where-Object {
    $_ -match '^backend/(src/|resources/|cron/|bin/|public/(index\.php|\.htaccess|uploads/\.htaccess)$|composer\.(json|lock)$)' -or
    $_ -match '^frontend/(src/|public/|index\.html$|package(-lock)?\.json$|vite\.config\.js$)'
} | Where-Object {
    $_ -notmatch '(^|/)(\.env[^/]*|[^/]*\.local\.[^/]*|credentials?[^/]*|db-setup-[^/]*)$'
} | Sort-Object -Unique)
$stage = Join-Path $output ('.native-build-' + [Guid]::NewGuid().ToString('N'))
$buildRoot = Join-Path $stage 'source'
$package = Join-Path $stage 'vengg3-native'
$payload = Join-Path $package 'payload'
$temporaryZip = Join-Path $output ('.native-' + [Guid]::NewGuid().ToString('N') + '.zip')
try {
    foreach ($relative in $sources) {
        $destination = Join-Path $buildRoot $relative
        $null = New-Item -ItemType Directory -Path (Split-Path $destination) -Force
        Copy-Item -LiteralPath (Join-Path $root $relative) -Destination $destination
    }
    Write-Host '[1/3] Building frontend...'
    Push-Location (Join-Path $buildRoot 'frontend')
    try {
        & $npm ci
        if ($LASTEXITCODE -ne 0) { throw 'npm ci failed.' }
        $oldApi = $env:VITE_API_BASE_URL
        try {
            $env:VITE_API_BASE_URL = '/vengg3/api/'
            & $npm run build -- --base=/vengg3/
            if ($LASTEXITCODE -ne 0) { throw 'Frontend build failed.' }
        } finally { $env:VITE_API_BASE_URL = $oldApi }
    } finally { Pop-Location }
    Write-Host '[2/3] Installing production PHP dependencies...'
    $backendDirectory = Join-Path $buildRoot 'backend'
    & $composer install "--working-dir=$backendDirectory" --no-dev --no-interaction --prefer-dist --no-progress
    if ($LASTEXITCODE -ne 0) { throw 'Composer install failed.' }
    $null = New-Item -ItemType Directory -Path $payload -Force
    $backendDestination = Join-Path $payload 'backend'
    $stagePrefix = [IO.Path]::GetFullPath($stage).TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
    foreach ($movePath in @($backendDirectory, $backendDestination)) {
        if (-not ([IO.Path]::GetFullPath($movePath)).StartsWith($stagePrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw 'Backend move is outside the isolated build stage.'
        }
    }
    Move-Item -LiteralPath $backendDirectory -Destination $backendDestination
    Get-ChildItem -LiteralPath (Join-Path $buildRoot 'frontend/dist') -Force | ForEach-Object {
        Copy-Item -LiteralPath $_.FullName -Destination $payload -Recurse
    }
    foreach ($file in @('.htaccess', 'database.sql', 'install-native.php')) {
        Copy-Item -LiteralPath (Join-Path $root $file) -Destination (Join-Path $payload $file)
    }
    foreach ($file in @('deploy/setup-database.php', 'deploy/native/web-checks.php')) {
        $destination = Join-Path $payload $file
        $null = New-Item -ItemType Directory -Path (Split-Path $destination) -Force
        Copy-Item -LiteralPath (Join-Path $root $file) -Destination $destination
    }
    foreach ($file in @('README_WINDOWS_NATIVE.md', 'README_WINDOWS_NATIVE_WEB.md', 'README_WINDOWS_XAMPP.md',
        'README_WINDOWS_STANDALONE.md', 'INSTALL_UPDATE.md', 'readme.md',
        'backend/LOGIN_SECURITY.md', 'backend/SECURITY_OPERATIONS.md', 'backend/SESSION_HTTPS.md',
        'deploy/backup/backup.py', 'deploy/backup/verify-recovery.py', 'deploy/backup/initialize.ps1',
        'deploy/backup/register-tasks.ps1', 'deploy/backup/README.md',
        'deploy/backup/settings.example.json', 'deploy/backup/client.example.cnf',
        'deploy/enable-local-https.ps1', 'deploy/native/install.ps1',
        'deploy/native/apache-config.ps1', 'deploy/native/setup.php', 'deploy/setup-database.php',
        'deploy/check-db.php', 'deploy/register-telegram-task.ps1')) {
        $destination = Join-Path $package $file
        $null = New-Item -ItemType Directory -Path (Split-Path $destination) -Force
        Copy-Item -LiteralPath (Join-Path $root $file) -Destination $destination
    }
    foreach ($required in @('index.html', '.htaccess', 'install-native.php', 'deploy/native/web-checks.php',
        'deploy/setup-database.php', 'backend/vendor/autoload.php', 'backend/public/uploads/.htaccess',
        'backend/resources/templates/duty_report_form.docx', 'backend/resources/templates/shift_change_form.docx')) {
        if (-not (Test-Path -LiteralPath (Join-Path $payload $required))) { throw "Missing package file: $required" }
    }
    Write-Host '[3/3] Creating native installation ZIP...'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [IO.Compression.ZipFile]::CreateFromDirectory($package, $temporaryZip, [IO.Compression.CompressionLevel]::Optimal, $true)
    Move-Item -LiteralPath $temporaryZip -Destination $archive -Force:$Force
    $hash = (Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash.ToLowerInvariant()
    [IO.File]::WriteAllText("$archive.sha256", "$hash  $([IO.Path]::GetFileName($archive))`n", (New-Object Text.UTF8Encoding($false)))
    Write-Host "Created: $archive"
    Write-Host "SHA256: $hash"
} finally {
    # Only recursively remove the unique stage under the requested output directory.
    $outputPrefix = $output.TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
    if (-not ([IO.Path]::GetFullPath($stage)).StartsWith($outputPrefix, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Build stage is outside output directory.'
    }
    if (Test-Path -LiteralPath $stage) { Remove-Item -LiteralPath $stage -Recurse -Force }
    if (Test-Path -LiteralPath $temporaryZip) { Remove-Item -LiteralPath $temporaryZip }
}
