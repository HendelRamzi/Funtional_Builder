param(
    [ValidateSet('Install','PrepareUpgrade','Backup','Uninstall')][string]$Operation = 'Install',
    [switch]$Purge,
    [string]$ApplicationDirectory,
    [string]$DiagnosticPath
)
. "$PSScriptRoot\Common.ps1"
$admin = '*S-1-5-32-544:(OI)(CI)F'
$systemAccess = '*S-1-5-18:(OI)(CI)F'
$databaseExe = Join-Path $MySqlBin 'mysqld.exe'
$phpConfig = Join-Path $Data 'config\php.ini'
$httpConfig = Join-Path $Data 'config\httpd.conf'

function Assert-InstallationOwner {
    Assert-RealPath $Data
    if (Test-Path -LiteralPath $Data) {
        $marker = Join-Path $Data 'owned'
        Assert-RealPath $marker
        $owner = (Get-Acl -LiteralPath $Data).GetOwner([Security.Principal.SecurityIdentifier]).Value
        if ($owner -notin @('S-1-5-32-544','S-1-5-18') -or -not (Test-Path -LiteralPath $marker -PathType Leaf)) {
            throw 'The existing ProgramData directory is not an administrator-owned Functional Builder installation.'
        }
    }
}

function Initialize-Data {
    Assert-InstallationOwner
    $created = -not (Test-Path -LiteralPath $Data)
    if ($created) { New-Item -ItemType Directory -Path $Data | Out-Null }
    Grant-Path $Data @($admin,$systemAccess) -Protect
    if ($created) {
        Invoke-Program (Join-Path $System 'icacls.exe') -Arguments @($Data,'/setowner','*S-1-5-32-544') | Out-Null
        Write-Text (Join-Path $Data 'owned') 'FunctionalBuilder.WindowsLocal.v1'
    }
    foreach ($directory in @('private','backups','config','mysql','storage\app\private','storage\app\public',
        'storage\logs','storage\framework\cache\data','storage\framework\sessions','storage\framework\views','storage\framework\tmp')) {
        $path = Join-Path $Data $directory
        Assert-RealPath $path
        if (-not (Test-Path -LiteralPath $path)) { New-Item -ItemType Directory -Path $path -Force | Out-Null }
    }
    foreach ($directory in @('private','backups','config','storage','mysql')) {
        Grant-Path (Join-Path $Data $directory) @($admin,$systemAccess) -Protect
    }
}

function Read-Port([string]$Label, [int]$Default, [switch]$NewListener) {
    $value = Read-Host "$Label [$Default]"
    if (-not $value) { $value = [string]$Default }
    $port = 0
    if (-not [int]::TryParse($value,[ref]$port) -or $port -lt 1024 -or $port -gt 65535) { throw 'Use a port between 1024 and 65535.' }
    if ($NewListener -and (Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue)) {
        throw "Port $port is already in use."
    }
    $port
}

function Set-RuntimePaths($State) {
    if ($State.mode -eq 'reuse') {
        $script:ApacheBin = Join-Path $AppDirectory 'reuse\apache\bin\httpd.exe'
        $script:PhpDir = Join-Path $AppDirectory 'reuse\php'
    }
}

function Copy-ExistingRuntimes([string]$ApacheSource, [string]$PhpSource) {
    Assert-RealPath $ApacheSource
    Assert-RealPath $PhpSource
    if (-not (Test-Path -LiteralPath (Join-Path $ApacheSource 'bin\httpd.exe')) -or
        -not (Test-Path -LiteralPath (Join-Path $PhpSource 'php8apache2_4.dll'))) {
        throw 'Select an Apache 2.4 directory and an x64 Thread Safe PHP directory.'
    }
    $target = Join-Path $AppDirectory 'reuse'
    Assert-RealTree $target
    if (Test-Path -LiteralPath $target) { Remove-Item -LiteralPath $target -Recurse -Force }
    New-Item -ItemType Directory -Path (Join-Path $target 'apache'),(Join-Path $target 'php') -Force | Out-Null
    foreach ($part in @('bin','modules')) {
        $source = Join-Path $ApacheSource $part
        Assert-RealTree $source
        Copy-Item -LiteralPath $source -Destination (Join-Path $target 'apache') -Recurse
    }
    $files = Get-ChildItem -LiteralPath $PhpSource -File | Where-Object { $_.Extension -in @('.dll','.exe') }
    if ($files | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint }) { throw 'Unexpected link in PHP binaries.' }
    $files | Copy-Item -Destination (Join-Path $target 'php')
    Assert-RealTree (Join-Path $PhpSource 'ext')
    Copy-Item -LiteralPath (Join-Path $PhpSource 'ext') -Destination (Join-Path $target 'php') -Recurse
    Grant-Path $target @($admin,$systemAccess) -Protect
}

function To-ConfigPath([string]$Path) { $Path.Replace('\','/') }

function Write-RuntimeConfiguration([int]$Port) {
    $php = To-ConfigPath $PhpDir
    $apache = To-ConfigPath (Split-Path (Split-Path $ApacheBin -Parent) -Parent)
    $public = To-ConfigPath (Join-Path $Application 'public')
    $local = To-ConfigPath $Data
    Write-Text $phpConfig @"
[PHP]
extension_dir="$php/ext"
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=exif
extension=openssl
extension=pdo_mysql
extension=zip
display_errors=Off
log_errors=On
error_log="$local/storage/logs/php.log"
expose_php=Off
allow_url_include=Off
session.use_strict_mode=1
session.cookie_httponly=1
session.cookie_samesite=Lax
upload_tmp_dir="$local/storage/framework/tmp"
sys_temp_dir="$local/storage/framework/tmp"
upload_max_filesize=32M
post_max_size=40M
memory_limit=384M
max_execution_time=120
date.timezone=UTC
"@
    Write-Text $httpConfig @"
ServerRoot "$apache"
Listen 127.0.0.1:$Port
ServerName 127.0.0.1:$Port
ServerTokens Prod
ServerSignature Off
TraceEnable Off
PidFile "$local/storage/framework/apache.pid"
ErrorLog "$local/storage/logs/apache-error.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule headers_module modules/mod_headers.so
LoadModule mime_module modules/mod_mime.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadFile "$php/php8ts.dll"
LoadModule php_module "$php/php8apache2_4.dll"
PHPIniDir "$local/config"
TypesConfig "$local/config/mime.types"
DocumentRoot "$public"
DirectoryIndex index.php
SetEnv FUNCTIONAL_BUILDER_DATA "$local"
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory "$public">
    Options None
    AllowOverride None
    <RequireAll>
        Require local
        Require expr "%{HTTP_HOST} == '127.0.0.1:$Port'"
    </RequireAll>
    <FilesMatch "(^\.|.*\.(?i:php|phar|phtml)(\..*)?$)">
        Require all denied
    </FilesMatch>
    <FilesMatch "^index\.php$">
        <RequireAll>
            Require local
            Require expr "%{HTTP_HOST} == '127.0.0.1:$Port'"
        </RequireAll>
        SetHandler application/x-httpd-php
    </FilesMatch>
    Header always set X-Content-Type-Options nosniff
    Header always set X-Frame-Options DENY
    Header always set Referrer-Policy no-referrer
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [END]
</Directory>
"@
    Write-Text (Join-Path $Data 'config\mime.types') @'
text/css css
text/javascript js mjs
application/json json
image/svg+xml svg
image/png png
image/jpeg jpg jpeg
image/webp webp
image/x-icon ico
font/woff2 woff2
'@
    $env:PATH = "$PhpDir;$env:PATH"
    $probe = Invoke-Program (Join-Path $PhpDir 'php.exe') -Arguments @('-c',$phpConfig,'-r',
        'exit(PHP_VERSION_ID >= 80300 && PHP_MAJOR_VERSION === 8 && PHP_INT_SIZE === 8 && PHP_ZTS && !array_diff(["curl","dom","fileinfo","gd","intl","mbstring","openssl","pdo_mysql","xmlreader","zip"],get_loaded_extensions()) ? 0 : 1);')
    if ($probe.Error) { throw "PHP runtime error: $($probe.Error)" }
    Invoke-Program $ApacheBin -Arguments @('-t','-f',$httpConfig) | Out-Null
}

function Configure-RegisteredService([string]$Name,[string]$Executable) {
    $service = Get-OwnedService $Name $Executable
    if (-not $service) { throw "Registration failed: $Name" }
    if ($service.State -ne 'Running') {
        Invoke-ServiceControl @('config',$Name,'obj=',"NT SERVICE\$Name",'start=','demand')
        Invoke-ServiceControl @('sidtype',$Name,'unrestricted')
    } elseif ($service.StartName -ine "NT SERVICE\$Name") {
        throw "Stop $Name before changing its service account."
    }

    $sid = Get-ServiceSid $Name
    Grant-Path $Data @("${sid}:RX")
    if ($Name -eq $DatabaseService) {
        Grant-Path (Join-Path $Data 'config') @("${sid}:RX")
        Grant-Path (Join-Path $Data 'config\mysql.ini') @("${sid}:R")
        Grant-Path (Join-Path $Data 'mysql') @("${sid}:(OI)(CI)M")
    } else {
        Grant-Path (Join-Path $Data 'config') @("${sid}:(OI)(CI)RX")
        Grant-Path (Join-Path $Data 'storage') @("${sid}:(OI)(CI)M")
        $reuseRuntime = Join-Path $AppDirectory 'reuse'
        if ($PhpDir -eq (Join-Path $reuseRuntime 'php')) {
            Grant-Path $reuseRuntime @("${sid}:(OI)(CI)RX")
        }
        $windows = [Environment]::GetFolderPath('Windows')
        $serviceKey = "HKLM:\SYSTEM\CurrentControlSet\Services\$Name"
        New-ItemProperty -Path $serviceKey -Name Environment -PropertyType MultiString -Value @("PATH=$PhpDir;$System;$windows") -Force | Out-Null
    }
}

function Start-RegisteredService([string]$Name) {
    if ((Get-Service -Name $Name).Status -ne 'Running') {
        Start-Service -Name $Name
        (Get-Service -Name $Name).WaitForStatus('Running',[TimeSpan]::FromSeconds(60))
    }
    Invoke-ServiceControl @('config',$Name,'start=','delayed-auto')
}

function Start-PrivateMySql([int]$Port) {
    $mysqlConfig = Join-Path $Data 'config\mysql.ini'
    $mysqlBase = To-ConfigPath (Split-Path $MySqlBin -Parent)
    $mysqlData = To-ConfigPath (Join-Path $Data 'mysql')
    Write-Text $mysqlConfig @"
[mysqld]
basedir="$mysqlBase"
datadir="$mysqlData"
bind-address=127.0.0.1
port=$Port
mysqlx=OFF
local-infile=OFF
secure-file-priv=NULL
log-error="$mysqlData/mysql-error.log"
"@
    $rootFile = Join-Path $Data 'private\root.json'
    $root = Read-Json $rootFile
    $pending = Join-Path $Data 'private\root-pending.json'
    if (-not $root) {
        if (Get-ChildItem -LiteralPath (Join-Path $Data 'mysql') -Force | Select-Object -First 1) {
            throw 'The private MySQL data directory is populated, but its installer credentials are missing.'
        }
        $initial = Invoke-Program $databaseExe -Arguments @("--defaults-file=$mysqlConfig",'--initialize','--console') -HideFailureDetails
        $firstPassword = [regex]::Match(($initial.Error + $initial.Out), 'temporary password is generated for root@localhost: ([^\r\n]+)').Groups[1].Value.Trim()
        if (-not $firstPassword) { throw 'MySQL did not return its temporary administrator password.' }
        $root = New-MySqlCredential 'root' (New-RandomToken) $Port
        Write-Text $pending ((New-MySqlCredential 'root' $firstPassword $Port) | ConvertTo-Json)
        Write-Text $rootFile ($root | ConvertTo-Json)
    }

    if (-not (Get-OwnedService $DatabaseService $databaseExe)) {
        Invoke-Program $databaseExe -Arguments @('--install-manual',$DatabaseService,"--defaults-file=$mysqlConfig") | Out-Null
    }
    Configure-RegisteredService $DatabaseService $databaseExe
    Start-RegisteredService $DatabaseService

    if (Test-Path -LiteralPath $pending) {
        # Keep both candidates so a restart between password rotation and file cleanup is recoverable.
        $temporaryRoot = Read-Json $pending
        try { Invoke-MySql -Credential $root -Sql 'SELECT 1;' | Out-Null }
        catch {
            Invoke-MySql -Credential $temporaryRoot -Sql "ALTER USER 'root'@'localhost' IDENTIFIED BY '$($root.Password)';" -ExpiredPassword | Out-Null
        }
        Remove-Item -LiteralPath $pending
    }
    $root
}

function Initialize-Database($Operator,[string]$Name,[bool]$Existing) {
    $version = Invoke-MySql -Credential $Operator -Sql 'SELECT VERSION(), @@version_comment;'
    if ($version -match 'MariaDB|Percona' -or $version -notmatch '^(?<major>\d+)\.(?<minor>\d+)\.(?<patch>\d+)') {
        throw 'Oracle MySQL 8.0.16 or later in the MySQL 8 series is required.'
    }
    if ([int]$Matches.major -ne 8 -or ([int]$Matches.minor -eq 0 -and [int]$Matches.patch -lt 16)) {
        throw 'Upgrade MySQL to a compatible 8.x release.'
    }
    $found = Invoke-MySql -Credential $Operator -Sql "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$Name';"
    if ($Existing -and $found -ne '1') { throw 'The database selected for reuse does not exist.' }
    if (-not $Existing -and $found -ne '0') { throw 'That database already exists. Choose a new name or explicitly select reuse.' }
    if ($Existing) {
        $tables = Invoke-MySql -Credential $Operator -Sql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$Name' AND table_name IN ('migrations','users','functional_documents');"
        if ($tables -ne '3') { throw 'The selected schema is not recognized as a Functional Builder database.' }
    }

    $applicationCredential = New-MySqlCredential ('fb_web_' + (New-RandomToken 5)) (New-RandomToken) $Operator.Port
    $migrationCredential = New-MySqlCredential ('fb_maint_' + (New-RandomToken 5)) (New-RandomToken) $Operator.Port
    if ((Invoke-MySql -Credential $Operator -Sql 'SELECT @@partial_revokes;') -eq '0') {
        $grantName = $Name.Replace('_', '\_')
    } else {
        $grantName = $Name
    }
    $schema = '{0}{1}{0}' -f ([char]96), $Name
    $grantSchema = '{0}{1}{0}' -f ([char]96), $grantName
    if (-not $Existing) {
        Invoke-MySql -Credential $Operator -Sql "CREATE DATABASE $schema CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" | Out-Null
    }
    foreach ($hostName in @('localhost','127.0.0.1')) {
        $webLogin = "'$($applicationCredential.User)'@'$hostName'"
        $maintenanceLogin = "'$($migrationCredential.User)'@'$hostName'"
        Invoke-MySql -Credential $Operator -Sql @"
CREATE USER $webLogin IDENTIFIED BY '$($applicationCredential.Password)';
GRANT SELECT, INSERT, UPDATE, DELETE ON $grantSchema.* TO $webLogin;
CREATE USER $maintenanceLogin IDENTIFIED BY '$($migrationCredential.Password)';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES, CREATE VIEW, SHOW VIEW, TRIGGER ON $grantSchema.* TO $maintenanceLogin;
"@ | Out-Null
    }

    [pscustomobject]@{ application = $applicationCredential; migration = $migrationCredential }
}

function Write-ApplicationEnvironment($State,$Secrets) {
    $path = Join-Path $Data 'config\.env'
    if (Test-Path -LiteralPath $path) { return }
    if ($State.phase -eq 'ready') { throw 'Restore the application configuration and encryption key from backup.' }
    $bytes = New-Object byte[] 32
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $generator.GetBytes($bytes) } finally { $generator.Dispose() }
    $key = [Convert]::ToBase64String($bytes)
    Write-Text $path @"
APP_NAME="Functional Builder"
APP_ENV=production
APP_KEY=base64:$key
APP_DEBUG=false
APP_URL=http://127.0.0.1:$($State.webPort)
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
APP_MAINTENANCE_DRIVER=file
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=$($State.dbPort)
DB_DATABASE=$($State.database)
DB_USERNAME=$($Secrets.application.User)
DB_PASSWORD=$($Secrets.application.Password)
CACHE_STORE=file
SESSION_DRIVER=file
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=strict
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
LOG_LEVEL=warning
"@
}

function Complete-Installation($State,$Secrets) {
    Set-RuntimePaths $State
    Assert-RealTree (Join-Path $Data 'storage')
    Write-RuntimeConfiguration $State.webPort
    Write-ApplicationEnvironment $State $Secrets

    if ($State.phase -eq 'importing') {
        throw 'A prior SQL import did not finish. The partial database has been kept. Use a new empty schema to restart the import.'
    }
    if ($State.phase -eq 'new') {
        if ($State.reuseDatabase) {
            Backup-Application $State $Secrets
        } else {
            $dumpPath = (Read-Host 'Fichier .sql local à importer (Entrée pour une base vide)').Trim().Trim('"')
            if ($dumpPath) {
                $dumpPath = [IO.Path]::GetFullPath($dumpPath)
                if (-not (Test-Path -LiteralPath $dumpPath -PathType Leaf) -or [IO.Path]::GetExtension($dumpPath) -ine '.sql') {
                    throw 'Select an existing .sql file.'
                }
                $State.phase = 'importing'
                Write-Text $StateFile ($State | ConvertTo-Json)
                Invoke-MySql -Credential $Secrets.migration -Database $State.database -Import $dumpPath | Out-Null
            }
        }
        $State.phase = 'migrating'
        Write-Text $StateFile ($State | ConvertTo-Json)
    }

    Invoke-Artisan @('migrate','--force','--no-interaction') $Secrets.migration
    $hasUser = Invoke-MySql -Credential $Secrets.migration -Database $State.database -Sql 'SELECT EXISTS(SELECT 1 FROM users LIMIT 1);'
    if ($hasUser -eq '0') {
        do {
            $email = Read-Host 'Adresse e-mail du premier administrateur'
            $password = Reveal-Secret (Read-Host 'Mot de passe (12 à 72 caractères)' -AsSecureString)
        } until ($email -match '^[^\s@]+@[^\s@]+\.[^\s@]+$' -and $password.Length -ge 12 -and [Text.Encoding]::UTF8.GetByteCount($password) -le 72)

        $payload = @{ email = $email; password = $password } | ConvertTo-Json -Compress
        $environment = @{ FUNCTIONAL_BUILDER_DATA = $Data; DB_USERNAME = $Secrets.migration.User; DB_PASSWORD = $Secrets.migration.Password }
        try {
            Invoke-Program (Join-Path $PhpDir 'php.exe') -Arguments @('-c',$phpConfig,(Join-Path $PSScriptRoot 'provision-admin.php')) -InputText $payload -Environment $environment -HideFailureDetails | Out-Null
        } catch {
            throw "Could not create the first administrator. $($_.Exception.Message) See ProgramData\Functional Builder\storage\logs."
        } finally { Remove-Variable password,payload -ErrorAction SilentlyContinue }
    }

    if (-not (Get-OwnedService $WebService $ApacheBin)) {
        Invoke-Program $ApacheBin -Arguments @('-k','install','-n',$WebService,'-f',$httpConfig) | Out-Null
    }
    Configure-RegisteredService $WebService $ApacheBin
    Start-RegisteredService $WebService

    $online = $false
    for ($attempt = 0; $attempt -lt 15; $attempt++) {
        try {
            $response = Invoke-WebRequest "http://127.0.0.1:$($State.webPort)/admin/login" -UseBasicParsing -TimeoutSec 3
            if ($response.StatusCode -eq 200) { $online = $true; break }
        } catch { Start-Sleep -Seconds 1 }
    }
    if (-not $online) { throw 'The local application did not respond. See the Apache/PHP logs under ProgramData.' }
    Write-Text (Join-Path $AppDirectory 'launcher\desktop.json') (@{ port = $State.webPort } | ConvertTo-Json)
    $State.phase = 'ready'
    Write-Text $StateFile ($State | ConvertTo-Json)
}

function Install-Application {
    Initialize-Data
    $state = Read-Json $StateFile
    $secrets = Read-Json $SecretFile
    if (-not $state) {
        if (Get-Service -Name $WebService -ErrorAction SilentlyContinue) { throw 'The Apache service name is already in use.' }
        Write-Host '1. Installation locale complète (Apache, PHP et MySQL inclus)'
        Write-Host '2. Réutiliser Apache/PHP et une instance MySQL locale existants'
        $selected = Read-Host "Mode d’installation [1]"
        if ($selected -notin @('', '1','2')) { throw 'Choose 1 or 2.' }
        $mode = if ($selected -eq '2') { 'reuse' } else { 'complete' }
        $webPort = Read-Port 'Port web de Functional Builder' 18764 -NewListener
        $database = 'functional_builder'
        $reuseDatabase = $false

        if ($mode -eq 'reuse') {
            $apacheSource = (Read-Host 'Dossier Apache existant (contient bin\httpd.exe)').Trim('"')
            $phpSource = (Read-Host 'Dossier PHP x64 Thread Safe existant').Trim('"')
            Copy-ExistingRuntimes $apacheSource $phpSource
            $dbPort = Read-Port 'Port TCP MySQL existant sur 127.0.0.1' 3306
            $operatorName = Read-Host 'Compte MySQL autorisé à créer des comptes et à déléguer des permissions'
            $operator = New-MySqlCredential $operatorName (Reveal-Secret (Read-Host 'Mot de passe MySQL' -AsSecureString)) $dbPort
            $databaseInput = Read-Host "Nom de la base [$database]"
            if ($databaseInput) { $database = $databaseInput }
            if ($database -cnotmatch '^[a-z][a-z0-9_]{0,47}$' -or $database -in @('mysql','sys','performance_schema','information_schema')) {
                throw 'Choose a lowercase application schema name.'
            }
            $reuseDatabase = (Read-Host 'Saisis REUSE pour migrer cette base existante. Sinon, une nouvelle base sera créée') -ceq 'REUSE'
        } else {
            $priorRoot = Read-Json (Join-Path $Data 'private\root.json')
            $dbPort = if ($priorRoot) { [int]$priorRoot.Port } else { Read-Port 'Port de MySQL privé' 18765 -NewListener }
            if ($dbPort -eq $webPort) { throw 'Apache and MySQL require different ports.' }
            $operator = Start-PrivateMySql $dbPort
        }

        $state = [pscustomobject]@{ mode = $mode; webPort = $webPort; dbPort = $dbPort; database = $database;
            reuseDatabase = $reuseDatabase; phase = 'new' }
        Set-RuntimePaths $state
        Write-RuntimeConfiguration $webPort
        $secrets = Initialize-Database $operator $database $reuseDatabase
        Write-Text $SecretFile ($secrets | ConvertTo-Json -Depth 4)
        Write-Text $StateFile ($state | ConvertTo-Json)
    } elseif (-not $secrets) {
        throw 'Installer credentials are missing. Restore the protected configuration from backup.'
    } elseif ($state.mode -eq 'complete') {
        Start-PrivateMySql $state.dbPort | Out-Null
    }
    Complete-Installation $state $secrets
}

function Remove-Application($State) {
    Set-RuntimePaths $State
    if (Get-OwnedService $WebService $ApacheBin) {
        Stop-OwnedService $WebService $ApacheBin
        Invoke-ServiceControl @('delete',$WebService)
    }
    if ($State.mode -eq 'complete' -and (Get-OwnedService $DatabaseService $databaseExe)) {
        Stop-OwnedService $DatabaseService $databaseExe
        Invoke-ServiceControl @('delete',$DatabaseService)
    }
    # Reused binaries must remain available for a reinstall that keeps its configuration.
    $runtime = Join-Path $AppDirectory 'reuse'
    Assert-RealTree $runtime
    if ($Purge) {
        Assert-RealTree $Data
        # The external/shared server and all its schemas remain outside the scope of uninstall.
        Remove-Item -LiteralPath $Data -Recurse -Force
        if (Test-Path -LiteralPath $runtime) { Remove-Item -LiteralPath $runtime -Recurse -Force }
    }
}

try {
    Assert-RealPath $AppDirectory
    Assert-InstallationOwner
    if ($Operation -eq 'Install') {
        Install-Application
    } else {
        $state = Read-Json $StateFile
        if ($state) {
            Set-RuntimePaths $state
            switch ($Operation) {
                'PrepareUpgrade' {
                    $web = Get-OwnedService $WebService $ApacheBin
                    $webWasRunning = $web -and $web.State -eq 'Running'
                    if ($webWasRunning) { Stop-OwnedService $WebService $ApacheBin }
                    try {
                        if ($state.phase -eq 'ready') {
                            if ($state.mode -eq 'complete') { Start-PrivateMySql $state.dbPort | Out-Null }
                            Backup-Application $state (Read-Json $SecretFile)
                        }
                    } catch {
                        if ($webWasRunning) { Start-Service -Name $WebService }
                        throw
                    }
                    if ($state.mode -eq 'complete') { Stop-OwnedService $DatabaseService $databaseExe }
                }
                'Backup' {
                    $wasRunning = (Get-Service -Name $WebService -ErrorAction SilentlyContinue) -and
                        (Get-Service -Name $WebService).Status -eq 'Running'
                    if ($wasRunning) { Stop-OwnedService $WebService $ApacheBin }
                    try {
                        if ($state.mode -eq 'complete') { Start-PrivateMySql $state.dbPort | Out-Null }
                        Backup-Application $state (Read-Json $SecretFile)
                    } finally {
                        if ($wasRunning) { Start-Service -Name $WebService }
                    }
                }
                'Uninstall' { Remove-Application $state }
            }
        } elseif ($Operation -in @('PrepareUpgrade','Uninstall') -and (Get-OwnedService $DatabaseService $databaseExe)) {
            Stop-OwnedService $DatabaseService $databaseExe
            if ($Operation -eq 'Uninstall') { Invoke-ServiceControl @('delete',$DatabaseService) }
        }
    }
    exit 0
} catch {
    $message = $_.Exception.Message
    Write-Host $message -ForegroundColor Red
    if ($DiagnosticPath) {
        Write-Text $DiagnosticPath ($message -replace '[\r\n]+', ' ')
    }
    if ($Operation -eq 'Install') { Read-Host 'Appuie sur Entrée pour revenir au setup' | Out-Null }
    exit 1
}
