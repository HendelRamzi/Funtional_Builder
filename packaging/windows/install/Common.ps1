Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$script:WebService = 'FunctionalBuilderWeb'
$script:DatabaseService = 'FunctionalBuilderMySQL'
$script:System = [Environment]::GetFolderPath('System')
$script:Data = Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'Functional Builder'
$script:StateFile = Join-Path $Data 'installation.json'
$script:SecretFile = Join-Path $Data 'maintenance.json'
$script:AppDirectory = if ($ApplicationDirectory) { [IO.Path]::GetFullPath($ApplicationDirectory) } else { Split-Path -Parent $PSScriptRoot }
$script:Application = Join-Path $AppDirectory 'application'
$script:MySqlBin = Join-Path $AppDirectory 'runtime\mysql\bin'
$script:ApacheBin = Join-Path $AppDirectory 'runtime\apache\bin\httpd.exe'
$script:PhpDir = Join-Path $AppDirectory 'runtime\php'

function Write-Text([string]$Path, [string]$Value) {
    $temporary = "$Path.$([Guid]::NewGuid().ToString('N')).tmp"
    [IO.File]::WriteAllText($temporary, $Value, [Text.UTF8Encoding]::new($false))
    try {
        if ([IO.File]::Exists($Path)) { [IO.File]::Replace($temporary, $Path, [NullString]::Value) }
        else { [IO.File]::Move($temporary, $Path) }
    }
    finally {
        if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) }
    }
}

function Read-Json([string]$Path) {
    if (Test-Path -LiteralPath $Path -PathType Leaf) {
        Get-Content -LiteralPath $Path -Raw -Encoding UTF8 | ConvertFrom-Json
    }
}

function Assert-RealPath([string]$Path) {
    $pathToCheck = [IO.Path]::GetFullPath($Path)
    while ($pathToCheck) {
        if (Test-Path -LiteralPath $pathToCheck) {
            $item = Get-Item -LiteralPath $pathToCheck -Force
            if ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) {
                throw "Reparse points are not supported: $pathToCheck"
            }
        }
        $pathToCheck = Split-Path -Path $pathToCheck -Parent
    }
}

function Assert-RealTree([string]$Root) {
    Assert-RealPath $Root
    if (-not (Test-Path -LiteralPath $Root)) { return }
    foreach ($item in Get-ChildItem -LiteralPath $Root -Force) {
        if ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) {
            throw "Unexpected reparse point: $($item.FullName)"
        }
        if ($item.PSIsContainer) { Assert-RealTree $item.FullName }
    }
}

# ProcessStartInfo.Arguments on Windows PowerShell 5.1 takes a Win32 command line.
function Quote-Argument([AllowEmptyString()][string]$Value) {
    '"' + (($Value -replace '(\\*)"', '$1$1\"') -replace '(\\+)$', '$1$1') + '"'
}

function Invoke-Program {
    param(
        [Parameter(Mandatory)][string]$Program,
        [string[]]$Arguments = @(),
        [hashtable]$Environment = @{},
        [AllowEmptyString()][string]$InputText = '',
        [string]$InputFile,
        [string]$OutputFile,
        [switch]$HideFailureDetails
    )

    $info = [Diagnostics.ProcessStartInfo]::new()
    $info.FileName = $Program
    $info.Arguments = ($Arguments | ForEach-Object { Quote-Argument $_ }) -join ' '
    $info.WorkingDirectory = $AppDirectory
    $info.UseShellExecute = $false
    $info.CreateNoWindow = $true
    $info.RedirectStandardInput = $true
    $info.RedirectStandardOutput = $true
    $info.RedirectStandardError = $true
    $info.StandardOutputEncoding = [Text.UTF8Encoding]::new($false)
    $info.StandardErrorEncoding = [Text.UTF8Encoding]::new($false)
    foreach ($key in $Environment.Keys) { $info.EnvironmentVariables[$key] = $Environment[$key] }

    $process = [Diagnostics.Process]::Start($info)
    $file = $null
    try {
        $errorOutput = $process.StandardError.ReadToEndAsync()
        if ($OutputFile) {
            $file = [IO.File]::Open($OutputFile, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write)
            $output = $process.StandardOutput.BaseStream.CopyToAsync($file)
        } else {
            $output = $process.StandardOutput.ReadToEndAsync()
        }

        try {
            if ($InputFile) {
                $source = [IO.File]::OpenRead($InputFile)
                try { $source.CopyTo($process.StandardInput.BaseStream) } finally { $source.Dispose() }
            } elseif ($InputText.Length) {
                $dataBytes = [Text.Encoding]::UTF8.GetBytes($InputText)
                $process.StandardInput.BaseStream.Write($dataBytes, 0, $dataBytes.Length)
            }
        }
        finally { $process.StandardInput.Close() }

        if (-not $process.WaitForExit(600000)) {
            $process.Kill()
            throw "Timed out: $([IO.Path]::GetFileName($Program))"
        }
        $diagnostic = $errorOutput.GetAwaiter().GetResult()
        $result = $output.GetAwaiter().GetResult()
        if ($process.ExitCode -ne 0) {
            $message = "$([IO.Path]::GetFileName($Program)) exited with code $($process.ExitCode)."
            if (-not $HideFailureDetails) { $message += " $diagnostic $result" }
            throw $message
        }
        [pscustomobject]@{ Out = $result; Error = $diagnostic }
    }
    finally {
        if ($file) { $file.Dispose() }
        $process.Dispose()
    }
}

function Invoke-ServiceControl([string[]]$Arguments) {
    Invoke-Program (Join-Path $System 'sc.exe') -Arguments $Arguments | Out-Null
}

function Get-ServiceSid([string]$Name) {
    $account = [Security.Principal.NTAccount]::new('NT SERVICE', $Name)
    $sid = $account.Translate([Security.Principal.SecurityIdentifier]).Value
    "*$sid"
}

function Grant-Path([string]$Path, [string[]]$Rules, [switch]$Protect) {
    $arguments = @($Path)
    if ($Protect) { $arguments += '/inheritance:r' }
    $arguments += '/grant:r'
    $arguments += $Rules
    Invoke-Program (Join-Path $System 'icacls.exe') -Arguments $arguments | Out-Null
}

function Get-OwnedService([string]$Name, [string]$Executable) {
    $service = Get-CimInstance Win32_Service -Filter "Name='$Name'"
    if (-not $service) { return }
    $expectedImage = '^\s*"?'+[regex]::Escape($Executable)+'"?(?:\s|$)'
    if ($service.PathName -notmatch $expectedImage) {
        throw "The service $Name belongs to another installation."
    }
    $service
}

function Stop-OwnedService([string]$Name, [string]$Executable) {
    if (Get-OwnedService $Name $Executable) {
        Stop-Service -Name $Name
        (Get-Service -Name $Name).WaitForStatus('Stopped', [TimeSpan]::FromSeconds(60))
    }
}

function New-RandomToken([int]$Length = 32) {
    $bytes = New-Object byte[] $Length
    $random = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $random.GetBytes($bytes) } finally { $random.Dispose() }
    [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
}

function Reveal-Secret([Security.SecureString]$Secret) {
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Secret)
    try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }
}

function New-MySqlCredential([string]$User, [string]$Password, [int]$Port) {
    if ($User -match '[\x00-\x1f]' -or $Password -match '[\x00-\x1f]') {
        throw 'Control characters are not supported in MySQL connection settings.'
    }
    [pscustomobject]@{ User = $User; Password = $Password; Port = $Port }
}

function Invoke-MySql {
    param(
        [Parameter(Mandatory)]$Credential,
        [string]$Database,
        [AllowEmptyString()][string]$Sql = '',
        [string]$Import,
        [string]$Dump,
        [switch]$ExpiredPassword
    )

    $optionFile = Join-Path (Join-Path $Data 'private') ("mysql-$([Guid]::NewGuid().ToString('N')).cnf")
    $user = $Credential.User.Replace('\', '\\').Replace('"', '\"')
    $password = $Credential.Password.Replace('\', '\\').Replace('"', '\"')
    $port = [int]$Credential.Port
    Write-Text $optionFile "[client]`nprotocol=tcp`nhost=127.0.0.1`nport=$port`nuser=`"$user`"`npassword=`"$password`"`ndefault-character-set=utf8mb4`n"
    try {
        $common = @("--defaults-file=$optionFile", '--no-login-paths')
        if ($Dump) {
            Invoke-Program (Join-Path $MySqlBin 'mysqldump.exe') -Arguments ($common + @(
                '--single-transaction', '--skip-lock-tables', '--no-tablespaces', '--set-gtid-purged=OFF', $Database
            )) -OutputFile $Dump -HideFailureDetails | Out-Null
        } else {
            $arguments = $common + @('--connect-timeout=5', '--batch', '--skip-column-names', '--raw', '--binary-mode', '--local-infile=0', '--commands=OFF')
            if ($ExpiredPassword) { $arguments += '--connect-expired-password' }
            if ($Database) { $arguments += "--database=$Database" }
            (Invoke-Program (Join-Path $MySqlBin 'mysql.exe') -Arguments $arguments -InputText $Sql -InputFile $Import -HideFailureDetails).Out.Trim()
        }
    }
    finally { Remove-Item -LiteralPath $optionFile -Force }
}

function Invoke-Artisan([string[]]$Arguments, $Credential) {
    $environment = @{
        FUNCTIONAL_BUILDER_DATA = $Data
        DB_USERNAME = $Credential.User
        DB_PASSWORD = $Credential.Password
    }
    try {
        Invoke-Program (Join-Path $PhpDir 'php.exe') -Arguments (@('-c', (Join-Path $Data 'config\php.ini'),
            (Join-Path $Application 'artisan')) + $Arguments) -Environment $environment -HideFailureDetails | Out-Null
    } catch {
        throw "Laravel command '$($Arguments[0])' failed. $($_.Exception.Message) See ProgramData\Functional Builder\storage\logs."
    }
}

function Backup-Application($State, $Secrets) {
    $backupRoot = Join-Path $Data 'backups'
    Assert-RealPath $backupRoot
    $backup = Join-Path $backupRoot ((Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + (New-RandomToken 4))
    New-Item -ItemType Directory -Path $backup -Force | Out-Null
    Invoke-MySql -Credential $Secrets.migration -Database $State.database -Dump (Join-Path $backup 'database.sql')
    $files = Join-Path $Data 'storage\app'
    Assert-RealTree $files
    if (Test-Path -LiteralPath $files) { Copy-Item -LiteralPath $files -Destination (Join-Path $backup 'files') -Recurse }
    # The key is needed to restore data encrypted by Laravel.
    Copy-Item -LiteralPath (Join-Path $Data 'config\.env') -Destination (Join-Path $backup 'application.env')
    Write-Host "Backup: $backup"
}
