[CmdletBinding()]
param([string]$OutputDirectory = '', [switch]$Force)

$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
if (-not $OutputDirectory) { $OutputDirectory = Join-Path $root 'dist' }
$output = [IO.Path]::GetFullPath($OutputDirectory)
$null = New-Item -ItemType Directory -Path $output -Force
$archive = Join-Path $output 'vengg3-standalone-windows.zip'
if ((Test-Path -LiteralPath $archive) -and -not $Force) {
    throw "Archive already exists: $archive (use -Force to replace it)."
}

# Package source required by the Docker builds, never the entire working tree.
$files = & git -C $root -c core.quotepath=false ls-files --cached --others --exclude-standard
if ($LASTEXITCODE -ne 0) { throw 'Git is required to build the installation archive.' }
$rootFiles = @('database.sql', 'docker-compose.standalone.yml', 'Install.cmd', 'Start.cmd', 'Stop.cmd', 'README_WINDOWS_STANDALONE.md', 'README_WINDOWS_XAMPP.md', 'README_WINDOWS_NATIVE.md', 'README_WINDOWS_NATIVE_WEB.md', 'INSTALL_UPDATE.md', 'readme.md')
$backupFiles = @('backup.py','verify-recovery.py','initialize.ps1','register-tasks.ps1','README.md','settings.example.json','client.example.cnf') | ForEach-Object { 'deploy/backup/' + $_ }
$files = @($files | Where-Object {
    $_ -in $rootFiles -or
    $_ -in $backupFiles -or
    $_ -in @('deploy/standalone/manage.ps1','deploy/enable-local-https.ps1') -or
    $_ -match '^backend/(LOGIN_SECURITY|SECURITY_OPERATIONS|SESSION_HTTPS)\.md$' -or
    $_ -match '^backend/(src/|resources/|cron/|bin/|public/(index\.php|\.htaccess|uploads/\.htaccess)$|composer\.(json|lock)$|Dockerfile$|\.dockerignore$)' -or
    $_ -match '^frontend/(src/|public/|index\.html$|package(-lock)?\.json$|vite\.config\.js$|Dockerfile$|nginx\.conf$|\.dockerignore$)'
} | Where-Object {
    $_ -notmatch '(^|/)(\.env[^/]*|[^/]*\.local\.[^/]*|credentials?[^/]*|db-setup-[^/]*|\.initial-admin-password)$'
} | Sort-Object -Unique)
foreach ($required in $rootFiles + $backupFiles + @('deploy/standalone/manage.ps1', 'backend/bin/standalone_admin.php',
    'backend/composer.lock', 'frontend/package-lock.json', 'backend/resources/templates/duty_report_form.docx',
    'backend/resources/templates/shift_change_form.docx')) {
    if ($required -notin $files) { throw "Required installation file missing: $required" }
}

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
# Build a separate file first so a failed build leaves the previous ZIP intact.
$temporaryArchive = Join-Path $output ('.standalone-' + [Guid]::NewGuid().ToString('N') + '.zip')
try {
    $zip = [IO.Compression.ZipFile]::Open($temporaryArchive, [IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($relative in $files) {
            $source = Join-Path $root $relative
            if (-not (Test-Path -LiteralPath $source -PathType Leaf)) { throw "Missing source file: $relative" }
            $null = [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $source,
                "vengg3/$relative", [IO.Compression.CompressionLevel]::Optimal)
        }
    } finally { $zip.Dispose() }
    Move-Item -LiteralPath $temporaryArchive -Destination $archive -Force:$Force
} finally {
    if (Test-Path -LiteralPath $temporaryArchive) { Remove-Item -LiteralPath $temporaryArchive }
}
$hash = (Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash.ToLowerInvariant()
[IO.File]::WriteAllText("$archive.sha256", "$hash  $([IO.Path]::GetFileName($archive))`n", (New-Object Text.UTF8Encoding($false)))
Write-Host "Created: $archive ($($files.Count) files)"
Write-Host "SHA256: $hash"
