param(
    [Parameter(Mandatory)][string]$RuntimeManifest,
    [string]$OutputDirectory = (Join-Path $PSScriptRoot 'dist'),
    [string]$InnoCompiler = (Join-Path ${env:ProgramFiles(x86)} 'Inno Setup 6\ISCC.exe'),
    [ValidatePattern('^\d+\.\d+\.\d+(\.\d+)?$')][string]$Version = '1.0.0',
    [string]$InnoSigningCommand
)
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if ($env:OS -ne 'Windows_NT') { throw 'Build the installer on Windows x64.' }

function Run([string]$Command,[string[]]$Arguments) {
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Command returned $LASTEXITCODE." }
}

function Expand-VersionedRuntime([string]$Archive,[string]$Destination) {
    $target = [IO.Path]::GetFullPath($Destination).TrimEnd('\') + '\'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [IO.Compression.ZipFile]::OpenRead($Archive)
    try {
        foreach ($entry in $zip.Entries) {
            $entryPath = [IO.Path]::GetFullPath((Join-Path $Destination $entry.FullName))
            if (-not $entryPath.StartsWith($target,[StringComparison]::OrdinalIgnoreCase) -or $entry.FullName.Contains(':')) {
                throw "Unsafe archive entry in $Archive"
            }
        }
        Expand-Archive -LiteralPath $Archive -DestinationPath $Destination
    } finally { $zip.Dispose() }
}

function Identify-Root([string]$Extracted,[string]$RequiredFile) {
    if (Test-Path -LiteralPath (Join-Path $Extracted $RequiredFile) -PathType Leaf) { return $Extracted }
    $matches = @(Get-ChildItem -LiteralPath $Extracted -Directory | Where-Object {
        Test-Path -LiteralPath (Join-Path $_.FullName $RequiredFile) -PathType Leaf
    })
    if ($matches.Count -ne 1) { throw "Cannot find $RequiredFile in the verified archive." }
    $matches[0].FullName
}

$source = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$manifest = (Resolve-Path -LiteralPath $RuntimeManifest).Path
$inputs = Get-Content -LiteralPath $manifest -Raw | ConvertFrom-Json
$verified = @{}
foreach ($key in @('apache','php','mysql','composer','visualCpp','webView')) {
    $entry = $inputs.$key
    if ($entry.sha256 -notmatch '^[A-Fa-f0-9]{64}$') { throw "A verified SHA-256 is required for $key." }
    $item = if ([IO.Path]::IsPathRooted($entry.file)) { $entry.file } else { Join-Path (Split-Path $manifest -Parent) $entry.file }
    $item = (Resolve-Path -LiteralPath $item).Path
    if ((Get-FileHash -LiteralPath $item -Algorithm SHA256).Hash -ine $entry.sha256) { throw "SHA-256 mismatch for $key." }
    $verified[$key] = $item
}
foreach ($key in @('visualCpp','webView')) {
    $signature = Get-AuthenticodeSignature -LiteralPath $verified[$key]
    if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch '(^|, )O=Microsoft Corporation(,|$)') {
        throw "$key must have a valid Microsoft Authenticode signature."
    }
}

$working = Join-Path ([IO.Path]::GetTempPath()) ('functional-builder-build-' + [Guid]::NewGuid().ToString('N'))
$payload = Join-Path $working 'payload'
$output = [IO.Path]::GetFullPath($OutputDirectory)
try {
    foreach ($directory in @('application','launcher','install','prerequisites','runtime')) {
        New-Item -ItemType Directory -Path (Join-Path $payload $directory) -Force | Out-Null
    }
    $app = Join-Path $payload 'application'
    foreach ($directory in @('app','config','database','lang','resources','routes')) {
        Copy-Item -LiteralPath (Join-Path $source $directory) -Destination $app -Recurse
    }
    New-Item -ItemType Directory -Path (Join-Path $app 'bootstrap\cache'), (Join-Path $app 'public'), (Join-Path $app 'storage\logs'),
        (Join-Path $app 'storage\framework\views'), (Join-Path $app 'storage\framework\cache'),(Join-Path $app 'storage\framework\sessions') -Force | Out-Null
    foreach ($file in @('artisan','composer.json','composer.lock','package.json','package-lock.json','vite.config.js','bootstrap/app.php','bootstrap/providers.php','public/index.php','public/robots.txt','public/favicon.ico')) {
        Copy-Item -LiteralPath (Join-Path $source $file) -Destination (Join-Path $app $file)
    }

    $catalogue = @{ apache = 'bin\httpd.exe'; php = 'php8apache2_4.dll'; mysql = 'bin\mysqld.exe' }
    foreach ($key in $catalogue.Keys) {
        $extract = Join-Path $working $key
        New-Item -ItemType Directory -Path $extract | Out-Null
        Expand-VersionedRuntime $verified[$key] $extract
        $runtimeSource = Identify-Root $extract $catalogue[$key]
        Copy-Item -LiteralPath $runtimeSource -Destination (Join-Path $payload "runtime\$key") -Recurse
    }

    $phpDirectory = Join-Path $payload 'runtime\php'
    $php = Join-Path $phpDirectory 'php.exe'
    $buildIni = Join-Path $working 'php.ini'
    $extDirectory = (Join-Path $phpDirectory 'ext').Replace('\','/')
    @("extension_dir=`"$extDirectory`"", 'extension=curl', 'extension=fileinfo', 'extension=gd', 'extension=intl',
        'extension=mbstring', 'extension=exif', 'extension=openssl', 'extension=pdo_mysql', 'extension=zip') | Set-Content -LiteralPath $buildIni -Encoding ASCII

    $mysqlClient = Join-Path $payload 'runtime\mysql\bin\mysql.exe'
    $help = & $mysqlClient --no-defaults --help
    if ($LASTEXITCODE -ne 0 -or ($help -join [Environment]::NewLine) -notmatch '--commands') {
        throw 'Bundle a MySQL 8.4 client that supports --commands=OFF (8.4.6 or later).'
    }

    Push-Location $app
    $previousOfflineBuild = $env:FUNCTIONAL_BUILDER_OFFLINE_BUILD
    try {
        Run $php @('-c',$buildIni,$verified.composer,'install','--no-dev','--no-interaction','--no-scripts','--no-plugins','--optimize-autoloader','--prefer-dist')
        Run $php @('-c',$buildIni,$verified.composer,'check-platform-reqs','--no-dev','--no-interaction')
        Run $php @('-c',$buildIni,'artisan','package:discover','--no-interaction')
        Run $php @('-c',$buildIni,'artisan','filament:assets','--no-interaction')
        Run 'npm.cmd' @('ci','--ignore-scripts','--no-audit','--no-fund')
        $env:FUNCTIONAL_BUILDER_OFFLINE_BUILD = '1'
        Run 'npm.cmd' @('run','build')
    } finally {
        $env:FUNCTIONAL_BUILDER_OFFLINE_BUILD = $previousOfflineBuild
        Pop-Location
    }

    foreach ($temporary in @('node_modules','storage')) {
        Remove-Item -LiteralPath (Join-Path $app $temporary) -Recurse -Force
    }
    if (-not (Test-Path -LiteralPath (Join-Path $app 'public\build\manifest.json'))) { throw 'Vite build is missing.' }

    Run 'dotnet.exe' @('publish',(Join-Path $PSScriptRoot 'launcher\FunctionalBuilder.csproj'),'-c','Release',
        '--self-contained','true','-r','win-x64','-o',(Join-Path $payload 'launcher'))
    Copy-Item -Path (Join-Path $PSScriptRoot 'install\*') -Destination (Join-Path $payload 'install')
    Copy-Item -LiteralPath $verified.visualCpp -Destination (Join-Path $payload 'prerequisites\vc_redist.x64.exe')
    Copy-Item -LiteralPath $verified.webView -Destination (Join-Path $payload 'prerequisites\MicrosoftEdgeWebView2RuntimeInstallerX64.exe')
    New-Item -ItemType Directory -Path $output -Force | Out-Null
    $arguments = @("/DPayloadDir=$payload","/DOutputFolder=$output","/DBuildVersion=$Version")
    if ($InnoSigningCommand) { $arguments += @('/DUseSigning=1',"/SFunctionalBuilderSign=$InnoSigningCommand") }
    $arguments += Join-Path $PSScriptRoot 'FunctionalBuilder.iss'
    $compilerLog = & $InnoCompiler @arguments 2>&1
    $compilerExit = $LASTEXITCODE
    $compilerLog | ForEach-Object { Write-Host $_ }
    if ($compilerExit -ne 0) {
        $tail = ($compilerLog | Select-Object -Last 12) -join [Environment]::NewLine
        throw "Inno Setup returned ${compilerExit}: ${tail}"
    }

    $setup = Join-Path $output 'FunctionalBuilder-Setup.exe'
    if ($InnoSigningCommand -and (Get-AuthenticodeSignature -LiteralPath $setup).Status -ne 'Valid') {
        throw 'Authenticode verification of the signed setup failed.'
    }
    (Get-FileHash -LiteralPath $setup -Algorithm SHA256).Hash + '  FunctionalBuilder-Setup.exe' |
        Set-Content -LiteralPath (Join-Path $output 'FunctionalBuilder-Setup.sha256') -Encoding ASCII
    Write-Host "Setup package: $setup"
}
finally {
    if (Test-Path -LiteralPath $working) { Remove-Item -LiteralPath $working -Recurse -Force }
}
