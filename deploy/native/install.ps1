[CmdletBinding()]
param(
    [string]$ApacheRoot = 'C:\Apache24',
    [string]$PhpRoot = 'C:\PHP',
    [string]$TargetDirectory = 'C:\Vengg3',
    [string]$ApacheServiceName = 'Apache2.4',
    [ValidateRange(1, 65535)][int]$Port = 80,
    [ValidateSet('create', 'connect')][string]$DatabaseMode = 'create',
    [string]$DatabaseName = 'vengg_db',
    [string]$DatabaseUser = 'vengg_app',
    [ValidateRange(1, 65535)][int]$DatabasePort = 3306,
    [switch]$PreflightOnly,
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Stop'
$packageRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$target = [IO.Path]::GetFullPath($TargetDirectory).TrimEnd('\', '/')
$php = Join-Path $PhpRoot 'php.exe'
$phpIni = Join-Path $PhpRoot 'php.ini'
$apache = Join-Path $ApacheRoot 'bin/httpd.exe'
$apacheConfig = Join-Path $ApacheRoot 'conf/httpd.conf'
$includeFile = Join-Path $ApacheRoot 'conf/extra/vengg3.conf'
$payload = Join-Path $packageRoot 'payload'
$utf8 = New-Object Text.UTF8Encoding($false)
. (Join-Path $PSScriptRoot 'apache-config.ps1')

function Assert-Exit([string]$operation) {
    if ($LASTEXITCODE -ne 0) { throw "$operation failed (exit $LASTEXITCODE)." }
}
function Read-Secret([string]$prompt) {
    $secure = Read-Host $prompt -AsSecureString
    $ptr = [IntPtr]::Zero
    try {
        $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
    } finally {
        if ($ptr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
        $secure.Dispose()
    }
}
function Invoke-Apache([string[]]$Arguments) {
    # Apache writes successful diagnostic messages to stderr in Windows PowerShell.
    $oldPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $result = & $apache -d $ApacheRoot -f $apacheConfig @Arguments 2>&1
        $code = $LASTEXITCODE
    } finally { $ErrorActionPreference = $oldPreference }
    if ($code -ne 0) { throw "Apache command failed: $($result -join ' ')" }
    return $result
}
function Get-HttpStatus([string]$url) {
    try { return [int](Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 10).StatusCode }
    catch {
        if ($_.Exception.Response) { return [int]$_.Exception.Response.StatusCode }
        throw
    }
}

try {
    Write-Host '[1/6] Checking standalone Apache and PHP...'
    foreach ($path in @($php, $phpIni, $apache, $apacheConfig, (Join-Path $payload 'index.html'),
        (Join-Path $payload 'backend/vendor/autoload.php'), (Join-Path $payload '.htaccess'))) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "Missing file: $path. Use the built native ZIP; see README_WINDOWS_NATIVE.md."
        }
    }
    # Never deploy into the package, a drive root, or a directory containing the package.
    $packagePrefix = $packageRoot.TrimEnd('\', '/') + '\'
    $targetPrefix = $target + '\'
    if ($target -eq [IO.Path]::GetPathRoot($target).TrimEnd('\') -or
        $targetPrefix.StartsWith($packagePrefix, [StringComparison]::OrdinalIgnoreCase) -or
        $packagePrefix.StartsWith($targetPrefix, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Choose a dedicated target directory outside the extracted installer.'
    }
    if ($target -match '["\r\n]' -or $PhpRoot -match '["\r\n]') { throw 'Invalid installation path.' }
    $version = & $php -c $phpIni -r 'echo PHP_VERSION;'
    Assert-Exit 'PHP version check'
    if ([version]$version -lt [version]'8.2.0') { throw 'PHP 8.2+ is required.' }
    $modules = & $php -c $phpIni -m
    Assert-Exit 'PHP module check'
    foreach ($extension in @('pdo_mysql', 'curl', 'mbstring', 'fileinfo', 'zip')) {
        if ($modules -notcontains $extension) { throw "Enable $extension in $PhpRoot\php.ini." }
    }
    # Validate the bundled Composer dependencies against the target PHP runtime.
    & $php -c $phpIni (Join-Path $payload 'backend/vendor/composer/platform_check.php')
    Assert-Exit 'PHP dependency platform check'
    $null = Invoke-Apache -Arguments @('-t')
    $apacheModules = Invoke-Apache -Arguments @('-M')
    if (-not ($apacheModules -match 'rewrite_module')) { throw 'Enable mod_rewrite in httpd.conf first.' }
    $hasPhp = [bool]($apacheModules -match 'php_module')
    $managePhp = -not $hasPhp -or ((Test-Path -LiteralPath $includeFile) -and
        ((Get-Content -LiteralPath $includeFile -Raw) -match '(?m)^LoadModule php_module '))
    if ($managePhp -and -not (Test-Path -LiteralPath (Join-Path $PhpRoot 'php8apache2_4.dll'))) {
        throw 'Use a PHP Thread Safe build matching Apache architecture, with php8apache2_4.dll.'
    }
    $null = Get-Service -Name $ApacheServiceName -ErrorAction Stop
    # Verify TCP access even before collecting any passwords or changing files.
    $client = New-Object Net.Sockets.TcpClient
    try {
        $connection = $client.BeginConnect('127.0.0.1', $DatabasePort, $null, $null)
        if (-not $connection.AsyncWaitHandle.WaitOne(3000)) { throw 'MySQL is not listening on localhost.' }
        $client.EndConnect($connection)
    } finally { $client.Dispose() }
    if ($PreflightOnly) { Write-Host 'Preflight passed. No application or Apache files changed.'; exit 0 }
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = New-Object Security.Principal.WindowsPrincipal($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run PowerShell as Administrator to configure and restart the Apache service.'
    }

    Write-Host '[2/6] Installing application files (preserving local configuration and uploads)...'
    $null = New-Item -ItemType Directory -Path $target -Force
    # Do not mirror/delete: existing uploads, templates and credentials must survive updates.
    & robocopy $payload $target /E /R:2 /W:1 /NFL /NDL /NJH /NJS /NP /XF database.local.php /XD (Join-Path $payload 'backend/public/uploads') (Join-Path $payload 'backend/storage') | Out-Null
    if ($LASTEXITCODE -gt 7) { throw "Application copy failed (robocopy $LASTEXITCODE)." }
    foreach ($folder in @('backend/public/uploads/avatars', 'backend/public/uploads/backups',
        'backend/storage/document-templates', 'backend/storage/security', 'backend/src/Config')) {
        $null = New-Item -ItemType Directory -Path (Join-Path $target $folder) -Force
    }
    Copy-Item -LiteralPath (Join-Path $payload 'backend/public/uploads/.htaccess') -Destination (Join-Path $target 'backend/public/uploads/.htaccess') -Force

    Write-Host '[3/6] Configuring MySQL and administrator...'
    $configPath = Join-Path $target 'backend/src/config/database.local.php'
    if (Test-Path -LiteralPath $configPath) {
        & $php -c $phpIni (Join-Path $packageRoot 'deploy/check-db.php') $configPath --admin
        Assert-Exit 'Existing database/admin check (configuration was preserved)'
    } else {
        $settings = @{
            mode = $DatabaseMode; db_host = '127.0.0.1'; db_port = $DatabasePort
            db_name = $DatabaseName; db_user = $DatabaseUser
            db_password = (Read-Secret 'Application database password (minimum 12 characters)')
            app_admin_password = (Read-Secret 'New admin password (12-72 UTF-8 bytes; existing admin is preserved)')
        }
        $confirmation = Read-Secret 'Confirm admin password'
        if ($settings.app_admin_password -cne $confirmation) { throw 'Administrator passwords do not match. Run the installer again.' }
        $confirmation = $null
        if ($DatabaseMode -eq 'create') {
            $settings.admin_user = Read-Host 'MySQL administrator username (e.g. root)'
            $settings.admin_password = Read-Secret 'MySQL administrator password'
        }
        $previousEncoding = $OutputEncoding
        try {
            $OutputEncoding = $utf8
            $settings | ConvertTo-Json -Compress | & $php -c $phpIni (Join-Path $PSScriptRoot 'setup.php') $target
            Assert-Exit 'Database setup'
        } finally { $OutputEncoding = $previousEncoding; $settings = $null }
    }

    Write-Host '[4/6] Generating Apache configuration...'
    $generatedConfig = New-NativeApacheConfiguration -TargetDirectory $target -PhpRoot $PhpRoot -ManagePhp $managePhp
    $oldConfig = [IO.File]::ReadAllBytes($apacheConfig)
    $oldInclude = if (Test-Path -LiteralPath $includeFile) { [IO.File]::ReadAllBytes($includeFile) } else { $null }
    $backupSuffix = '.vengg3-' + (Get-Date -Format 'yyyyMMddHHmmssfff') + '.bak'
    Copy-Item -LiteralPath $apacheConfig -Destination ($apacheConfig + $backupSuffix)
    if ($null -ne $oldInclude) { Copy-Item -LiteralPath $includeFile -Destination ($includeFile + $backupSuffix) }
    $null = New-Item -ItemType Directory -Path (Split-Path $includeFile) -Force
    try {
        [IO.File]::WriteAllText($includeFile, $generatedConfig, $utf8)
        $includePath = $includeFile.Replace('\', '/')
        $line = "Include `"$includePath`""
        $currentConfig = [IO.File]::ReadAllText($apacheConfig)
        if (-not ($currentConfig -split "`n" | Where-Object { $_.Trim() -ceq $line })) {
            # Append bytes without rewriting the encoding of the user's httpd.conf.
            [IO.File]::AppendAllText($apacheConfig, "`r`n$line`r`n", $utf8)
        }
        $null = Invoke-Apache -Arguments @('-t')
    } catch {
        [IO.File]::WriteAllBytes($apacheConfig, $oldConfig)
        if ($null -ne $oldInclude) { [IO.File]::WriteAllBytes($includeFile, $oldInclude) }
        else { Remove-Item -LiteralPath $includeFile }
        throw
    }
    Write-Host '[5/6] Restarting Apache service...'
    if ((Get-Service -Name $ApacheServiceName).Status -eq 'Stopped') {
        Start-Service -Name $ApacheServiceName
    } else {
        $null = Invoke-Apache -Arguments @('-k', 'restart', '-n', $ApacheServiceName)
    }

    Write-Host '[6/6] Verifying frontend, API and private-file protection...'
    $url = "http://localhost:$Port/vengg3/"
    $ready = $false
    for ($attempt = 0; $attempt -lt 15; $attempt++) {
        try {
            $page = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 5
            $api = Invoke-RestMethod -Uri "${url}api?route=test" -TimeoutSec 5
            $assetPath = [regex]::Match($page.Content, 'src="(/vengg3/assets/[^"]+\.js)"').Groups[1].Value
            if ($page.StatusCode -eq 200 -and $api.status -eq 'success' -and $assetPath -and
                (Get-HttpStatus "http://localhost:$Port$assetPath") -eq 200) { $ready = $true; break }
        } catch { }
        Start-Sleep -Seconds 2
    }
    if (-not $ready) { throw "HTTP check failed at $url. Check Apache Listen port and PHP handler." }
    foreach ($privatePath in @('backend/src/config/database.local.php', 'backend/composer.json', 'database.sql')) {
        if ((Get-HttpStatus "$url$privatePath") -ne 403) { throw "Private-file protection failed: $privatePath" }
    }
    Write-Host "Installation complete: $url (first administrator username: admin)"
    if (-not $NoBrowser) { Start-Process $url }
} catch {
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
