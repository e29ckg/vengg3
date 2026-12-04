param(
    [string]$XamppRoot = 'C:\xampp',
    [string]$ProjectRoot = 'C:\xampp\htdocs\vengg3',
    [string]$CertificatePath = '',
    [string]$PrivateKeyPath = '',
    [switch]$Apply,
    [switch]$TrustCertificate
)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
function Apache-Path([string]$path) {
    if ($path -match '["\r\n]') { throw 'Invalid configuration path.' }
    return [IO.Path]::GetFullPath($path).TrimEnd('\','/').Replace('\','/')
}
$xamppPath = Apache-Path $XamppRoot
$projectPath = Apache-Path $ProjectRoot
$certificatePath = if ($CertificatePath) { Apache-Path $CertificatePath } else { "$xamppPath/apache/conf/ssl.crt/server.crt" }
$privateKeyPath = if ($PrivateKeyPath) { Apache-Path $PrivateKeyPath } else { "$xamppPath/apache/conf/ssl.key/server.key" }
if (!(Test-Path -LiteralPath $certificatePath) -or !(Test-Path -LiteralPath $privateKeyPath)) { throw 'Existing localhost certificate/key required.' }
$certificate = [Security.Cryptography.X509Certificates.X509Certificate2]::new($certificatePath)
if ($certificate.GetNameInfo([Security.Cryptography.X509Certificates.X509NameType]::DnsName,$false) -ne 'localhost' -or
    $certificate.NotAfter -le [DateTime]::Now -or $certificate.NotBefore -gt [DateTime]::Now) { throw 'A valid localhost certificate is required.' }
$configuration = @"
# Managed Vengg3 local HTTPS. Local access only; uses the existing certificate.
<Directory "$projectPath">
    AllowOverride All
    Require local
    SetEnv APP_PUBLIC_ORIGIN https://localhost
    SetEnv SESSION_COOKIE_PATH /vengg3/
    SetEnvIf Request_URI "^/vengg3(?:/|`$)" VENGG3_TLS_ORIGIN=https://localhost
    Header always set Strict-Transport-Security "max-age=31536000" "expr=%{HTTPS} == 'on'"
</Directory>
<VirtualHost *:443>
    ServerName localhost
    ServerAlias 127.0.0.1
    DocumentRoot "$xamppPath/htdocs"
    SSLEngine on
    SSLProtocol -all +TLSv1.2 +TLSv1.3
    SSLCertificateFile "$certificatePath"
    SSLCertificateKeyFile "$privateKeyPath"
</VirtualHost>
"@
if (!$Apply) { $configuration; exit 0 }
$main = Join-Path $XamppRoot 'apache\conf\httpd.conf'
$managed = Join-Path $XamppRoot 'apache\conf\extra\vengg3-local-https.conf'
if ((Test-Path -LiteralPath $managed) -and !(Get-Content -LiteralPath $managed -Raw).StartsWith('# Managed Vengg3 local HTTPS.')) { throw 'Existing unmanaged HTTPS configuration will not be overwritten.' }
$backup = Join-Path $XamppRoot ('tmp\vengg3-https-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $backup | Out-Null
Copy-Item -LiteralPath $main -Destination (Join-Path $backup 'httpd.conf')
$hadManaged = Test-Path -LiteralPath $managed
if ($hadManaged) { Copy-Item -LiteralPath $managed -Destination (Join-Path $backup 'vengg3-local-https.conf') }
try {
    [IO.File]::WriteAllText($managed,$configuration,(New-Object Text.UTF8Encoding($false)))
    $mainText = [IO.File]::ReadAllText($main)
    if ($mainText -notmatch '(?m)^Include(?:Optional)?\s+"?conf/extra/vengg3-local-https\.conf"?\s*$') {
        [IO.File]::AppendAllText($main,"`r`nInclude conf/extra/vengg3-local-https.conf`r`n",(New-Object Text.UTF8Encoding($false)))
    }
    & "$xamppPath/apache/bin/httpd.exe" -t
    if ($LASTEXITCODE -ne 0) { throw 'Apache configuration check failed.' }
    if ($TrustCertificate) {
        if ($certificate.Issuer -ne $certificate.Subject) { throw 'Import the issuing CA separately for a non-self-signed certificate.' }
        $storePath = 'Cert:\CurrentUser\Root\' + $certificate.Thumbprint
        if (!(Test-Path $storePath)) { Import-Certificate -FilePath $certificatePath -CertStoreLocation Cert:\CurrentUser\Root | Out-Null }
    }
    Write-Output "HTTPS configuration ready. Reload Apache. Backup: $backup"
    Write-Output "Certificate thumbprint: $($certificate.Thumbprint)"
} catch {
    Copy-Item -LiteralPath (Join-Path $backup 'httpd.conf') -Destination $main -Force
    if ($hadManaged) { Copy-Item -LiteralPath (Join-Path $backup 'vengg3-local-https.conf') -Destination $managed -Force }
    elseif (Test-Path -LiteralPath $managed) { Remove-Item -LiteralPath $managed }
    throw
}
