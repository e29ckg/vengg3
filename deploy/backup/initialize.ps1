param(
    [Parameter(Mandatory=$true)][string]$RuntimeRoot,
    [Parameter(Mandatory=$true)][string]$RecoveryDirectory,
    [string]$Pythonw = 'C:\Python311\pythonw.exe',
    [string]$WebRoot = 'C:\xampp\htdocs'
)
$ErrorActionPreference='Stop'
$root=[IO.Path]::GetFullPath($RuntimeRoot).TrimEnd('\')
$recovery=[IO.Path]::GetFullPath($RecoveryDirectory).TrimEnd('\')
$checkout=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..')).TrimEnd('\')
$web=[IO.Path]::GetFullPath($WebRoot).TrimEnd('\')
foreach($path in @($root,$recovery)){
    if($path -eq $checkout -or $path.StartsWith($checkout+'\',[StringComparison]::OrdinalIgnoreCase)){
        throw 'Keep runtime and recovery keys outside the repository.'
    }
    if($path -eq $web -or $path.StartsWith($web+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Keep private files outside the web root.'}
    if(Test-Path -LiteralPath $path){throw 'Choose new runtime and recovery directories; existing files were not changed.'}
}
if($root -eq $recovery -or $recovery.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase)){
    throw 'Store the recovery copy outside the runtime directory.'
}
if(!(Test-Path -LiteralPath $Pythonw)){throw 'Specify an installed Python 3.11+ pythonw.exe path.'}
$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
foreach($path in @($root,$recovery)){
    New-Item -ItemType Directory -Path $path | Out-Null
    & icacls.exe $path /inheritance:r /grant:r "*$($sid):(OI)(CI)F" '*S-1-5-18:(OI)(CI)F' | Out-Null
    if($LASTEXITCODE -ne 0){throw 'Could not restrict directory access; initialization stopped.'}
    $directory=[IO.DirectoryInfo]::new($path)
    $security=if($PSVersionTable.PSVersion.Major -lt 6){$directory.GetAccessControl()}else{[IO.FileSystemAclExtensions]::GetAccessControl($directory)}
    $unexpected=@($security.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier]) | Where-Object {$_.IdentityReference.Value -notin @($sid,'S-1-5-18')})
    if($unexpected.Count){throw 'Filesystem did not retain the required private ACL; no keys were written.'}
}
$keyBytes=New-Object byte[] 42
$rng=[Security.Cryptography.RandomNumberGenerator]::Create()
try{$rng.GetBytes($keyBytes)}finally{$rng.Dispose()}
$key=[Convert]::ToBase64String($keyBytes).TrimEnd('=').Replace('+','-').Replace('/','_')
$keyPath=Join-Path $root 'encryption-key.private.txt'
[IO.File]::WriteAllText($keyPath,$key,(New-Object Text.UTF8Encoding($false)))
[IO.File]::WriteAllText((Join-Path $recovery 'BACKUP-RECOVERY-KEY-PRIVATE.txt'),$key,(New-Object Text.UTF8Encoding($false)))
foreach($file in @('backup.py','verify-recovery.py','register-tasks.ps1','README.md')){
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination (Join-Path $root $file)
}
$settings=Get-Content -LiteralPath (Join-Path $PSScriptRoot 'settings.example.json') -Raw | ConvertFrom-Json
$settings.runtime_root=$root
$settings.web_roots=@($web)
$settings.encryption_key_file=$keyPath
$settings.pythonw=$Pythonw
foreach($name in @($settings.projects.PSObject.Properties.Name)){
    $settings.projects.$name.defaults_file=Join-Path $root ($name+'.local.cnf')
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'client.example.cnf') -Destination $settings.projects.$name.defaults_file
}
$settings | ConvertTo-Json -Depth 20 | Set-Content -LiteralPath (Join-Path $root 'settings-private.json') -Encoding utf8
Write-Output "Initialized private runtime: $root"
Write-Output "Recovery key copy: $recovery"
Write-Output 'Configure NAS/source/tool paths and private database option files before registering tasks. Store the recovery copy on separate safe media.'
