param(
    [Parameter(Mandatory)][string]$Payload,
    [switch]$Install
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$configure = Join-Path $Payload 'install\Configure.ps1'
$data = Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'Functional Builder'
$diagnostic = Join-Path (Split-Path $Payload -Parent) 'service-test-error.txt'

if ($Install) {
    $global:FunctionalBuilderTestAnswers = [Collections.Generic.Queue[string]]::new()
    foreach ($answer in @('1', '18764', '18765', '', 'installer-test@example.com')) {
        $global:FunctionalBuilderTestAnswers.Enqueue($answer)
    }
    function Read-Host([string]$Prompt, [switch]$AsSecureString) {
        if ($AsSecureString) {
            return (ConvertTo-SecureString ([Guid]::NewGuid().ToString('N')) -AsPlainText -Force)
        }
        if ($global:FunctionalBuilderTestAnswers.Count) { return $global:FunctionalBuilderTestAnswers.Dequeue() }
        ''
    }

    & $configure -Operation Install -DiagnosticPath $diagnostic
    exit $LASTEXITCODE
}

if ((Test-Path -LiteralPath $data) -or
    (Get-Service -Name 'FunctionalBuilderWeb', 'FunctionalBuilderMySQL' -ErrorAction SilentlyContinue)) {
    throw 'The service test needs a disposable Windows runner without an existing installation.'
}

$windowsPowerShell = Join-Path ([Environment]::GetFolderPath('System')) 'WindowsPowerShell\v1.0\powershell.exe'
# Match the read access normally inherited from Program Files.
& icacls.exe $Payload /grant '*S-1-5-32-545:(OI)(CI)RX' | Out-Host
if ($LASTEXITCODE -ne 0) { throw 'Unable to prepare the staged Windows payload ACL.' }

try {
    & $windowsPowerShell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File $PSCommandPath -Payload $Payload -Install | Out-Host
    if ($LASTEXITCODE -ne 0) {
        $logs = Join-Path $data 'storage\logs'
        foreach ($name in @('laravel.log', 'php.log', 'apache-error.log')) {
            $log = Join-Path $logs $name
            if (Test-Path -LiteralPath $log) {
                $latestError = Get-Content -LiteralPath $log | Where-Object { $_ -match 'ERROR:|SQLSTATE|Fatal error|\[.*:error\]' } | Select-Object -Last 1
                if ($latestError) {
                    Write-Host ('::error::Synthetic installation ' + $name + ' ' + (($latestError -split ' \{"exception"', 2)[0] -replace '[\r\n]+', ' '))
                }
            }
        }
        if (Test-Path -LiteralPath $diagnostic) { throw (Get-Content -LiteralPath $diagnostic -Raw) }
        throw 'Windows local service configuration failed.'
    }

    foreach ($name in @('FunctionalBuilderWeb', 'FunctionalBuilderMySQL')) {
        $service = Get-CimInstance Win32_Service -Filter "Name='$name'"
        if ($service.State -ne 'Running' -or $service.StartName -ine "NT SERVICE\$name") {
            throw "$name is not running under its dedicated Windows account."
        }
    }

    $response = Invoke-WebRequest 'http://127.0.0.1:18764/admin/login' -UseBasicParsing -TimeoutSec 10
    if ($response.StatusCode -ne 200) { throw 'The local sign-in page did not respond.' }

    & $windowsPowerShell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File $configure -Operation PrepareUpgrade -DiagnosticPath $diagnostic | Out-Host
    if ($LASTEXITCODE -ne 0) { throw (Get-Content -LiteralPath $diagnostic -Raw) }
    $backup = Get-ChildItem -LiteralPath (Join-Path $data 'backups') -Filter 'database.sql' -Recurse -File | Select-Object -First 1
    if (-not $backup -or -not (Select-String -LiteralPath $backup.FullName -Pattern 'CREATE TABLE `users`' -Quiet)) {
        throw 'Upgrade preparation did not produce a usable database backup.'
    }
} finally {
    $desktopConfig = Join-Path $Payload 'launcher\desktop.json'
    if (Test-Path -LiteralPath $desktopConfig) { Remove-Item -LiteralPath $desktopConfig }
    # This runner and the database contain only synthetic test data.
    foreach ($name in @('FunctionalBuilderWeb', 'FunctionalBuilderMySQL')) {
        if (Get-Service -Name $name -ErrorAction SilentlyContinue) {
            Stop-Service -Name $name -ErrorAction SilentlyContinue
            & sc.exe delete $name | Out-Host
        }
    }
}
