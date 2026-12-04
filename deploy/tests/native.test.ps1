[CmdletBinding()]
param([string]$Archive = '')
$ErrorActionPreference = 'Stop'
$repo = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
. (Join-Path $repo 'deploy/native/apache-config.ps1')
function Assert-True($condition, [string]$message) { if (-not $condition) { throw $message } }
$config = New-NativeApacheConfiguration -TargetDirectory 'C:\Apps With Spaces\Vengg3' -PhpRoot 'C:\PHP' -ManagePhp $true
Assert-True ($config.Contains('Alias /vengg3 "C:/Apps With Spaces/Vengg3"')) 'Apache alias path was not quoted.'
Assert-True ($config.Contains('LoadModule php_module "C:/PHP/php8apache2_4.dll"')) 'Missing PHP module loader.'
Assert-True ($config.Contains('Require local') -and $config.Contains('AllowOverride All')) 'Missing access controls.'
Assert-True ($config.Contains('SetHandler application/x-httpd-php')) 'Missing PHP execution handler.'
Assert-True ($config.Contains('<Files "install-native.php">')) 'Web installer PHP handler is missing.'
$existingPhpConfig = New-NativeApacheConfiguration -TargetDirectory 'C:\Vengg3' -PhpRoot 'C:\PHP' -ManagePhp $false
Assert-True (-not $existingPhpConfig.Contains('LoadModule')) 'Existing PHP module would load twice.'
$rejected = $false
try { $null = New-NativeApacheConfiguration -TargetDirectory "C:\bad`"path" -PhpRoot 'C:\PHP' -ManagePhp $true }
catch { $rejected = $true }
Assert-True $rejected 'Apache directive injection was accepted.'
if ($Archive) {
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [IO.Compression.ZipFile]::OpenRead([IO.Path]::GetFullPath($Archive))
    try {
        $names = @($zip.Entries | ForEach-Object { $_.FullName.Replace('\', '/') })
        Assert-True ('vengg3-native/Install-Native.cmd' -notin $names) 'ZIP includes the removed CMD installer.'
        foreach ($required in @('README_WINDOWS_NATIVE.md', 'README_WINDOWS_NATIVE_WEB.md', 'INSTALL_UPDATE.md',
            'backend/SESSION_HTTPS.md', 'backend/SECURITY_OPERATIONS.md', 'backend/LOGIN_SECURITY.md',
            'deploy/backup/backup.py', 'deploy/backup/verify-recovery.py', 'deploy/backup/initialize.ps1',
            'deploy/backup/register-tasks.ps1', 'deploy/backup/README.md',
            'deploy/backup/settings.example.json', 'deploy/backup/client.example.cnf',
            'deploy/enable-local-https.ps1', 'deploy/native/apache-config.ps1',
            'payload/index.html', 'payload/.htaccess', 'payload/install-native.php',
            'payload/deploy/native/web-checks.php', 'payload/deploy/setup-database.php', 'payload/backend/vendor/autoload.php',
            'payload/backend/public/uploads/.htaccess', 'payload/backend/resources/templates/duty_report_form.docx')) {
            Assert-True ("vengg3-native/$required" -in $names) "ZIP missing: $required"
        }
        $privateFiles = @($names | Where-Object {
            $_ -notmatch '/vendor/' -and $_ -match '(^|/)(\.env[^/]*|database\.local\.php|credentials\.json|node_modules)(/|$)'
        })
        Assert-True ($privateFiles.Count -eq 0) 'ZIP includes private/development files.'
        $entry = $zip.GetEntry('vengg3-native/payload/index.html')
        $reader = New-Object IO.StreamReader($entry.Open())
        try { $html = $reader.ReadToEnd() } finally { $reader.Dispose() }
        Assert-True ($html -match '/vengg3/assets/') 'Frontend was built with the wrong base URL.'
    } finally { $zip.Dispose() }
}
Write-Host 'PASS: native Apache configuration, PHP handler, access control and path validation.'
if ($Archive) { Write-Host 'PASS: native ZIP dependencies, privacy exclusions and frontend base URL.' }
