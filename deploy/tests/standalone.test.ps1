# Runs without Docker; verifies installer decisions using a disposable package.
$ErrorActionPreference = 'Stop'
$repo = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('vengg3-installer-test-' + [Guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path (Join-Path $fixture 'deploy/standalone') -Force
Copy-Item -LiteralPath (Join-Path $repo 'deploy/standalone/manage.ps1') -Destination (Join-Path $fixture 'deploy/standalone/manage.ps1')
$global:installerTestCalls = New-Object 'System.Collections.Generic.List[string]'
$global:installerTestAdminExists = $false
$global:installerTestPasswordReceived = $null

function Assert-True($condition, [string]$message) {
    if (-not $condition) { throw $message }
}
function global:docker {
    $global:installerTestCalls.Add(($args -join ' '))
    $global:LASTEXITCODE = 0
    if ($args[0] -eq 'info') { 'linux'; return }
    if ($args -contains '--check') {
        if (-not $global:installerTestAdminExists) { $global:LASTEXITCODE = 3 }
    }
    if ($args -contains '--password-stdin') {
        $global:installerTestPasswordReceived = ($input | Out-String).TrimEnd("`r", "`n")
        $global:installerTestAdminExists = $true
    }
}
function global:Read-Host {
    param($Prompt, [switch]$AsSecureString)
    ConvertTo-SecureString 'Test-only-password-123' -AsPlainText -Force
}
function global:Invoke-WebRequest { param($Uri, [switch]$UseBasicParsing, $TimeoutSec); @{ StatusCode = 200 } }
function global:Invoke-RestMethod { param($Uri, $TimeoutSec); @{ status = 'success' } }

try {
    $manager = Join-Path $fixture 'deploy/standalone/manage.ps1'
    & $manager -Action Install -Port 8090 -NoBrowser
    Assert-True ($LASTEXITCODE -eq 0) 'First installation failed.'
    $config = Get-Content -LiteralPath (Join-Path $fixture '.env.standalone') -Raw
    Assert-True ($config -match 'DB_ROOT_PASSWORD=[a-f0-9]{64}') 'Root password was not generated.'
    Assert-True ($config -match 'DB_PASS=[a-f0-9]{64}') 'App password was not generated.'
    Assert-True ($config -match 'HTTP_PORT=8090') 'Selected port was not saved.'
    Assert-True ($global:installerTestPasswordReceived -ceq 'Test-only-password-123') 'Password was not delivered over stdin.'
    Assert-True (-not (($global:installerTestCalls -join "`n").Contains('Test-only-password-123'))) 'Password leaked to arguments.'
    Assert-True (-not $config.Contains('Test-only-password-123')) 'Admin password leaked to configuration.'

    $global:installerTestCalls.Clear()
    & $manager -Action Install -Port 9090 -NoBrowser
    Assert-True ($LASTEXITCODE -eq 0) 'Repeated installation failed.'
    Assert-True ((Get-Content -LiteralPath (Join-Path $fixture '.env.standalone') -Raw) -ceq $config) 'Existing credentials/port were replaced.'
    Assert-True (-not (($global:installerTestCalls -join "`n").Contains('--password-stdin'))) 'Existing admin was reset.'

    $global:installerTestCalls.Clear()
    & $manager -Action Start -NoBrowser
    Assert-True ($LASTEXITCODE -eq 0) 'Start failed.'
    Assert-True (-not (($global:installerTestCalls -join "`n") -match '--check|--password-stdin|build --pull')) 'Start rebuilt or changed admin.'
    & $manager -Action Stop
    Assert-True ($LASTEXITCODE -eq 0) 'Stop failed.'
    Assert-True ($global:installerTestCalls[-1].EndsWith(' stop')) 'Stop did not stop services.'
    Assert-True (-not (($global:installerTestCalls -join "`n").Contains('down'))) 'Stop removed containers/data.'
    Write-Host 'PASS: first install, stdin password, repeat install, start, stop.'
} finally {
    # Only remove the unique, absolute fixture directory created above.
    $tempRoot = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
    if (-not $fixture.StartsWith($tempRoot, [StringComparison]::OrdinalIgnoreCase)) { throw 'Fixture outside temp directory.' }
    Remove-Item -LiteralPath $fixture -Recurse -Force
    Remove-Item Function:/docker, Function:/Read-Host, Function:/Invoke-WebRequest, Function:/Invoke-RestMethod
}
