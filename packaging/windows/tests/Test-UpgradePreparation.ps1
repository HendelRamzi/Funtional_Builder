# Run on a disposable Windows runner with no Functional Builder installation.
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$data = Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'Functional Builder'
if ((Test-Path -LiteralPath $data) -or
    (Get-Service -Name 'FunctionalBuilderWeb', 'FunctionalBuilderMySQL' -ErrorAction SilentlyContinue)) {
    throw 'This test needs a Windows runner without an existing Functional Builder installation.'
}

$root = Join-Path $env:RUNNER_TEMP ('fb-test-' + [Guid]::NewGuid().ToString('N').Substring(0, 8))
$application = Join-Path $root 'old application'
$staged = Join-Path $root 'new setup scripts'
$diagnostic = Join-Path $root 'diagnostic.txt'
$windowsPowerShell = Join-Path ([Environment]::GetFolderPath('System')) 'WindowsPowerShell\v1.0\powershell.exe'

function Invoke-Preparation {
    & $windowsPowerShell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File (Join-Path $staged 'Configure.ps1') `
        -Operation PrepareUpgrade -ApplicationDirectory $application -DiagnosticPath $diagnostic | Out-Host
    $LASTEXITCODE
}

try {
    New-Item -ItemType Directory -Path (Join-Path $application 'install'), $staged | Out-Null
    Set-Content -LiteralPath (Join-Path $application 'install\Configure.ps1') -Value 'throw "Old script must not be executed"'
    Copy-Item -Path (Join-Path $PSScriptRoot '..\install\*.ps1') -Destination $staged

    if ((Invoke-Preparation) -ne 0 -or (Test-Path -LiteralPath $data)) {
        throw 'Preparation failed with leftover program files and no data.'
    }

    New-Item -ItemType Directory -Path $data | Out-Null
    if ((Invoke-Preparation) -eq 0 -or -not (Test-Path -LiteralPath $diagnostic -PathType Leaf)) {
        throw 'Preparation must reject unrecognized data and report why.'
    }

    & icacls.exe $data /setowner '*S-1-5-32-544' | Out-Host
    if ($LASTEXITCODE -ne 0) { throw 'Unable to set up the protected test data directory.' }
    Set-Content -LiteralPath (Join-Path $data 'owned') -Value 'FunctionalBuilder.WindowsLocal.v1'
    $retainedFile = Join-Path $data 'retained.txt'
    Set-Content -LiteralPath $retainedFile -Value 'existing data'
    if ((Invoke-Preparation) -ne 0 -or (Get-Content -LiteralPath $retainedFile) -ne 'existing data') {
        throw 'Preparation must allow a partial installation and preserve its data.'
    }
} finally {
    if (Test-Path -LiteralPath $root) { Remove-Item -LiteralPath $root -Recurse -Force }
    if (Test-Path -LiteralPath $data) { Remove-Item -LiteralPath $data -Recurse -Force }
}
