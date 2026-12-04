param([Parameter(Mandatory=$true)][string]$Archive)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [IO.Compression.ZipFile]::OpenRead([IO.Path]::GetFullPath($Archive))
try {
    $names = @($zip.Entries | ForEach-Object { $_.FullName.Replace('\','/') })
    foreach ($required in @('INSTALL_UPDATE.md','README_WINDOWS_STANDALONE.md','README_WINDOWS_XAMPP.md',
        'backend/LOGIN_SECURITY.md','backend/SECURITY_OPERATIONS.md','backend/SESSION_HTTPS.md',
        'backend/public/uploads/.htaccess','deploy/enable-local-https.ps1',
        'deploy/backup/backup.py','deploy/backup/verify-recovery.py','deploy/backup/initialize.ps1',
        'deploy/backup/register-tasks.ps1','deploy/backup/README.md',
        'deploy/backup/settings.example.json','deploy/backup/client.example.cnf')) {
        if ("vengg3/$required" -notin $names) { throw "Package documentation or protection missing: $required" }
    }
    $private = @($names | Where-Object { $_ -match '(^|/)(\.env[^/]*|database\.local\.php|credentials\.json|\.initial-admin-password|settings-private\.json|encryption-key\.private\.txt|BACKUP-RECOVERY-KEY[^/]*)(/|$)|/storage/(backups|security|install)/|/backup/(runtime|tests|__pycache__)/|\.local\.cnf$' })
    if ($private.Count -gt 0) { throw 'Package contains private runtime files.' }
} finally { $zip.Dispose() }
Write-Output 'PASS: standalone package includes installation/security docs and excludes private runtime files.'
