#ifndef PayloadDir
  #error Specify PayloadDir
#endif
#ifndef OutputFolder
  #error Specify OutputFolder
#endif
#ifndef BuildVersion
  #define BuildVersion "1.0.0"
#endif

[Setup]
AppId={{09ABFFE8-8EC4-4056-81B8-D32FE02B8ED6}
AppName=Functional Builder (Local)
AppVersion={#BuildVersion}
SetupLogging=yes
DefaultDirName={autopf}\Functional Builder
DefaultGroupName=Functional Builder
DisableDirPage=yes
DisableProgramGroupPage=yes
UsePreviousAppDir=no
PrivilegesRequired=admin
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0.17763
OutputDir={#OutputFolder}
OutputBaseFilename=FunctionalBuilder-Setup
SetupIconFile=launcher\FunctionalBuilder.ico
Compression=lzma2
SolidCompression=yes
CloseApplications=yes
RestartApplications=no
UninstallDisplayIcon={app}\launcher\FunctionalBuilder.exe
#ifdef UseSigning
SignTool=FunctionalBuilderSign
SignedUninstaller=yes
#endif

[Languages]
Name: "fr"; MessagesFile: "compiler:Languages\French.isl"

[Files]
Source: "{#PayloadDir}\install\Configure.ps1"; Flags: dontcopy
Source: "{#PayloadDir}\install\Common.ps1"; Flags: dontcopy
Source: "{#PayloadDir}\prerequisites\vc_redist.x64.exe"; Flags: dontcopy
Source: "{#PayloadDir}\prerequisites\MicrosoftEdgeWebView2RuntimeInstallerX64.exe"; Flags: dontcopy
Source: "{#PayloadDir}\application\*"; DestDir: "{app}\application"; Flags: ignoreversion recursesubdirs createallsubdirs
Source: "{#PayloadDir}\runtime\*"; DestDir: "{app}\runtime"; Flags: ignoreversion recursesubdirs createallsubdirs
Source: "{#PayloadDir}\launcher\*"; DestDir: "{app}\launcher"; Flags: ignoreversion recursesubdirs createallsubdirs
Source: "{#PayloadDir}\install\*"; DestDir: "{app}\install"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\Functional Builder"; Filename: "{app}\launcher\FunctionalBuilder.exe"
Name: "{group}\Désinstaller Functional Builder"; Filename: "{uninstallexe}"

[Run]
Filename: "{app}\launcher\FunctionalBuilder.exe"; Description: "Ouvrir Functional Builder"; Flags: postinstall nowait skipifsilent runasoriginaluser

[UninstallDelete]
Type: files; Name: "{app}\launcher\desktop.json"

[Code]
var
  PurgeLocalData: Boolean;
  ConfigurationError: String;

function ExecuteConfiguration(const Operation: String): Boolean;
var
  ExitCode: Integer;
  Script: String;
  Arguments: String;
  WorkingFolder: String;
  DiagnosticFile: String;
  DiagnosticText: AnsiString;
begin
  ConfigurationError := '';
  WorkingFolder := ExpandConstant('{app}');
  Script := ExpandConstant('{app}\install\Configure.ps1');
  DiagnosticFile := ExpandConstant('{tmp}\configuration-error.txt');
  DeleteFile(DiagnosticFile);
  if Operation = 'PrepareUpgrade' then begin
    ExtractTemporaryFile('Configure.ps1');
    ExtractTemporaryFile('Common.ps1');
    WorkingFolder := ExpandConstant('{tmp}');
    Script := ExpandConstant('{tmp}\Configure.ps1');
  end;
  Arguments := '-NoLogo -NoProfile -ExecutionPolicy Bypass -File "' + Script + '" -Operation ' + Operation +
    ' -ApplicationDirectory "' + ExpandConstant('{app}') + '" -DiagnosticPath "' + DiagnosticFile + '"';
  if Operation = 'PrepareUpgrade' then
    Arguments := '-NonInteractive ' + Arguments;
  if (Operation = 'Uninstall') and PurgeLocalData then
    Arguments := Arguments + ' -Purge';
  Result := Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'), Arguments,
    WorkingFolder, SW_SHOWNORMAL, ewWaitUntilTerminated, ExitCode);
  if not Result then
    ConfigurationError := SysErrorMessage(ExitCode)
  else if ExitCode <> 0 then begin
    Result := False;
    if LoadStringFromFile(DiagnosticFile, DiagnosticText) then
      ConfigurationError := UTF8Decode(DiagnosticText)
    else
      ConfigurationError := 'PowerShell a quitté avec le code ' + IntToStr(ExitCode) + '.';
  end;
  if not Result then
    Log(Operation + ': ' + ConfigurationError);
end;

function InstallPrerequisite(const FileName, Arguments: String; var RestartNeeded: Boolean): Boolean;
var
  ExitCode: Integer;
begin
  ExtractTemporaryFile(FileName);
  Result := Exec(ExpandConstant('{tmp}\') + FileName, Arguments, ExpandConstant('{tmp}'),
    SW_HIDE, ewWaitUntilTerminated, ExitCode) and
    ((ExitCode = 0) or (ExitCode = 3010) or (ExitCode = 1638));
  if Result and (ExitCode = 3010) then
    RestartNeeded := True;
end;

function HasWebView2(): Boolean;
var
  Version: String;
  Key: String;
begin
  Key := 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}';
  Result := RegQueryStringValue(HKLM32, Key, 'pv', Version) and
    (Version <> '') and (Version <> '0.0.0.0');
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := '';
  if WizardSilent then begin
    Result := 'Ce programme demande une configuration interactive.';
    Exit;
  end;
  if not InstallPrerequisite('vc_redist.x64.exe', '/install /quiet /norestart', NeedsRestart) then begin
    Result := 'L’installation du runtime Microsoft Visual C++ a échoué.';
    Exit;
  end;
  if not HasWebView2() then begin
    if not InstallPrerequisite('MicrosoftEdgeWebView2RuntimeInstallerX64.exe', '/silent /install', NeedsRestart) then begin
      Result := 'L’installation du runtime Microsoft WebView2 a échoué.';
      Exit;
    end;
  end;
  if NeedsRestart then begin
    Result := 'Redémarrez Windows, puis relancez le programme d’installation.';
    Exit;
  end;
  if FileExists(ExpandConstant('{app}\install\Configure.ps1')) then
    if not ExecuteConfiguration('PrepareUpgrade') then
      Result := 'La préparation ou la sauvegarde de la version précédente a échoué.' + #13#10 + ConfigurationError;
end;

procedure CurStepChanged(CurStep: TSetupStep);
begin
  if (CurStep = ssPostInstall) and not ExecuteConfiguration('Install') then
    RaiseException('La configuration locale a échoué. Les données existantes sont conservées.' + #13#10 + ConfigurationError);
end;

function InitializeUninstall(): Boolean;
begin
  PurgeLocalData := False;
  if not UninstallSilent then
    if MsgBox('Effacer aussi les données locales de Functional Builder, y compris les sauvegardes stockées dans ProgramData ?' + #13#10 +
       'Une base MySQL partagée est toujours conservée.',
       mbConfirmation, MB_YESNO or MB_DEFBUTTON2) = IDYES then
      PurgeLocalData := MsgBox('Confirmer la suppression définitive des données locales et de leurs sauvegardes ?',
        mbConfirmation, MB_YESNO or MB_DEFBUTTON2) = IDYES;

  Result := ExecuteConfiguration('Uninstall');
  if not Result then
    MsgBox('Les services n’ont pas pu être retirés. Vérifiez leur état avant de relancer la désinstallation.', mbError, MB_OK);
end;
