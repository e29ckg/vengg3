[CmdletBinding()]
param(
    [ValidateSet('Install', 'Start', 'Stop', 'Status')]
    [string]$Action = 'Install',
    [ValidateRange(1, 65535)]
    [int]$Port = 8080,
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$envFile = Join-Path $root '.env.standalone'
$composeArgs = @('compose', '--project-name', 'vengg3-standalone', '--project-directory', $root,
    '--env-file', $envFile, '-f', (Join-Path $root 'docker-compose.standalone.yml'))

function Invoke-Compose {
    param([string[]]$Arguments)
    & docker @composeArgs @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Docker Compose failed (exit $LASTEXITCODE)." }
}

function New-Secret {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    return ([BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
}

function Read-AdminPassword {
    $first = Read-Host 'New admin password (12-72 UTF-8 bytes)' -AsSecureString
    $second = Read-Host 'Confirm admin password' -AsSecureString
    $firstPtr = [IntPtr]::Zero
    $secondPtr = [IntPtr]::Zero
    try {
        $firstPtr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($first)
        $secondPtr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($second)
        $plain = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($firstPtr)
        $confirm = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($secondPtr)
        $length = [Text.Encoding]::UTF8.GetByteCount($plain)
        if ($plain -cne $confirm) { throw 'Passwords do not match. Run Install again.' }
        if ($length -lt 12 -or $length -gt 72 -or $plain.Contains("`n") -or $plain.Contains("`r")) {
            throw 'Password must be 12-72 UTF-8 bytes without line breaks. Run Install again.'
        }
        return $plain
    } finally {
        if ($firstPtr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($firstPtr) }
        if ($secondPtr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($secondPtr) }
        $first.Dispose()
        $second.Dispose()
    }
}

try {
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        throw 'Install Docker Desktop with Linux containers, start it, then run Install again. See README_WINDOWS_STANDALONE.md.'
    }
    & docker compose version
    if ($LASTEXITCODE -ne 0) { throw 'Docker Compose v2 is required.' }
    $osType = & docker info --format '{{.OSType}}'
    if ($LASTEXITCODE -ne 0 -or "$osType".Trim() -ne 'linux') {
        throw 'Start Docker Desktop and switch to Linux containers, then retry.'
    }
    if (-not (Test-Path -LiteralPath $envFile)) {
        if ($Action -ne 'Install') { throw 'Run Install first; .env.standalone was not found.' }
        # CreateNew prevents accidentally replacing credentials of an existing installation.
        $contents = "DB_ROOT_PASSWORD=$(New-Secret)`nDB_PASS=$(New-Secret)`nHTTP_PORT=$Port`n"
        $stream = [IO.File]::Open($envFile, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write)
        try {
            $bytes = [Text.Encoding]::UTF8.GetBytes($contents)
            $stream.Write($bytes, 0, $bytes.Length)
        } finally { $stream.Dispose() }
    }
    $portLine = Get-Content -LiteralPath $envFile | Where-Object { $_ -match '^HTTP_PORT=\d+$' } | Select-Object -First 1
    if (-not $portLine) { throw 'HTTP_PORT is missing or invalid in .env.standalone.' }
    $activePort = [int]($portLine -replace '^HTTP_PORT=', '')
    if ($activePort -lt 1 -or $activePort -gt 65535) { throw 'Invalid HTTP_PORT.' }
    $url = "http://localhost:$activePort"

    if ($Action -eq 'Stop') {
        Invoke-Compose -Arguments @('stop')
        Write-Host 'Stopped. Database and uploaded files are preserved.'
        exit 0
    }
    if ($Action -eq 'Status') {
        Invoke-Compose -Arguments @('ps', '-a')
        exit 0
    }
    if ($Action -eq 'Install') {
        Write-Host '[1/4] Building application images (internet required)...'
        Invoke-Compose -Arguments @('build', '--pull')
    }
    Write-Host '[2/4] Starting services and waiting for MySQL...'
    Invoke-Compose -Arguments @('up', '-d', '--wait', '--wait-timeout', '300')

    if ($Action -eq 'Install') {
        Write-Host '[3/4] Checking administrator account...'
        & docker @composeArgs exec -T backend php bin/standalone_admin.php --check
        $adminStatus = $LASTEXITCODE
        if ($adminStatus -eq 3) {
            $password = Read-AdminPassword
            $oldEncoding = $OutputEncoding
            try {
                $OutputEncoding = New-Object Text.UTF8Encoding($false)
                $password | & docker @composeArgs exec -T backend php bin/standalone_admin.php --password-stdin
                if ($LASTEXITCODE -ne 0) { throw 'Administrator creation failed. Run Install again.' }
            } finally { $OutputEncoding = $oldEncoding; $password = $null }
        } elseif ($adminStatus -ne 0) {
            throw 'Could not check administrator. Check Docker logs and run Install again.'
        } else { Write-Host 'Existing administrator preserved.' }
    }

    Write-Host '[4/4] Checking website and API...'
    $ready = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        try {
            $page = Invoke-WebRequest -Uri "$url/" -UseBasicParsing -TimeoutSec 5
            $api = Invoke-RestMethod -Uri "$url/api/?route=test" -TimeoutSec 5
            if ($page.StatusCode -eq 200 -and $api.status -eq 'success') { $ready = $true; break }
        } catch { }
        Start-Sleep -Seconds 2
    }
    if (-not $ready) { throw 'Website/API check failed. Run Status and inspect Docker Desktop logs.' }
    Write-Host "Ready: $url (first administrator username: admin)"
    if (-not $NoBrowser) { Start-Process $url }
} catch {
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
