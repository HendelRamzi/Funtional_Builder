param([Parameter(Mandatory)][string]$Directory)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if ($env:OS -ne 'Windows_NT') { throw 'Windows is required to prepare the installer.' }

$Directory = (New-Item -ItemType Directory -Path $Directory).FullName
$downloads = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'ci-downloads.json') -Raw | ConvertFrom-Json
$files = @{
    apache = 'apache.zip'
    php = 'php.zip'
    mysql = 'mysql.msi'
    composer = 'composer.phar'
    inno = 'inno.exe'
    visualCpp = 'vc_redist.x64.exe'
    webView = 'MicrosoftEdgeWebView2RuntimeInstallerX64.exe'
}
$prerequisites = @{
    visualCpp = 'https://aka.ms/vs/17/release/vc_redist.x64.exe'
    webView = 'https://go.microsoft.com/fwlink/?linkid=2124701'
}

function Download-Input([string]$Name, [string[]]$Urls, [string]$Target, [string]$Sha256) {
    $PSNativeCommandUseErrorActionPreference = $false
    $failures = [Collections.Generic.List[string]]::new()
    foreach ($url in $Urls) {
        & curl.exe --fail --silent --show-error --location --proto '=https' --proto-redir '=https' `
            --connect-timeout 20 --max-time 300 --output $Target $url
        if ($LASTEXITCODE -eq 0) {
            if ($Sha256 -and (Get-FileHash -LiteralPath $Target -Algorithm SHA256).Hash -ine $Sha256) {
                $failures.Add("$url (SHA-256 mismatch)")
                continue
            }
            return
        }
        $failures.Add("$url (curl exit code $LASTEXITCODE)")
    }
    throw "Unable to download ${Name}: $($failures -join ' | ')"
}

$failedInputs = foreach ($key in @('apache', 'php', 'mysql', 'composer', 'inno', 'visualCpp', 'webView')) {
    $target = Join-Path $Directory $files[$key]
    Write-Host "Downloading and verifying $key"
    try {
        if ($prerequisites.ContainsKey($key)) {
            Download-Input $key @($prerequisites[$key]) $target ''
            $signature = Get-AuthenticodeSignature -LiteralPath $target
            if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch '(^|, )O=Microsoft Corporation(,|$)') {
                throw "$key must have a valid Microsoft Authenticode signature."
            }
        } else {
            $entry = $downloads.$key
            if ($entry.sha256 -notmatch '^[a-fA-F0-9]{64}$') { throw "Missing pinned SHA-256 for $key." }
            Download-Input $key $entry.urls $target $entry.sha256
        }
    } catch {
        $_.Exception.Message
    }
}
if ($failedInputs) { throw ($failedInputs -join ' || ') }

$innoDirectory = Join-Path $Directory 'inno'
$inno = Start-Process -FilePath (Join-Path $Directory $files.inno) -Wait -PassThru -ArgumentList @(
    '/VERYSILENT', '/SUPPRESSMSGBOXES', '/NORESTART', "/DIR=`"$innoDirectory`""
)
if ($inno.ExitCode -ne 0 -or -not (Test-Path -LiteralPath (Join-Path $innoDirectory 'ISCC.exe'))) {
    throw "Inno Setup installation failed with exit code $($inno.ExitCode)."
}

$mysqlMsi = Join-Path $Directory $files.mysql
$mysqlExtracted = (New-Item -ItemType Directory -Path (Join-Path $Directory 'mysql-extracted')).FullName
$mysqlLog = Join-Path $Directory 'mysql-extract.log'
$msi = Start-Process -FilePath "$env:SystemRoot\System32\msiexec.exe" -Wait -PassThru -ArgumentList @(
    '/a', "`"$mysqlMsi`"", ('TARGETDIR="' + $mysqlExtracted + '"'), '/qn', '/norestart', '/l*v', "`"$mysqlLog`""
)
if ($msi.ExitCode -ne 0) {
    Get-Content -LiteralPath $mysqlLog -Tail 35 -ErrorAction SilentlyContinue
    throw "MySQL administrative extraction failed with exit code $($msi.ExitCode)."
}
$servers = @(Get-ChildItem -LiteralPath $mysqlExtracted -Recurse -Filter 'mysqld.exe' -File)
if ($servers.Count -ne 1 -or $servers[0].Directory.Name -ine 'bin') {
    throw 'The verified MySQL installer did not contain the expected server layout.'
}
$mysqlRoot = $servers[0].Directory.Parent.FullName
$files.mysql = 'mysql.zip'
[IO.Compression.ZipFile]::CreateFromDirectory(
    $mysqlRoot, (Join-Path $Directory $files.mysql), [IO.Compression.CompressionLevel]::NoCompression, $false
)

$manifest = [ordered]@{}
foreach ($key in @('apache', 'php', 'mysql', 'composer', 'visualCpp', 'webView')) {
    $manifest[$key] = @{
        file = $files[$key]
        sha256 = (Get-FileHash -LiteralPath (Join-Path $Directory $files[$key]) -Algorithm SHA256).Hash
    }
}
$manifest | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $Directory 'runtime-inputs.json') -Encoding utf8
