; Inno Setup 6 — installer aplikasi desktop "Kantin Admin".
; Dikompilasi otomatis oleh packaging\build-windows.ps1 (butuh Inno Setup 6: https://jrsoftware.org/isdl.php).
; Masukan: dist\KantinAdmin\ (hasil PyInstaller). Keluaran: dist\installer\KantinAdmin-Setup-<versi>.exe

#define AppName "Kantin Admin"
#ifndef AppVersion
  #define AppVersion "1.0.0"
#endif
#define AppPublisher "Sistem Informasi Kantin Multi-Tenant"
#define AppExe "KantinAdmin.exe"

[Setup]
AppId={{6E0B8C9A-5D1F-4F2B-9C1E-7A2B5C3D4E61}
AppName={#AppName}
AppVersion={#AppVersion}
AppPublisher={#AppPublisher}
DefaultDirName={autopf}\Kantin Admin
DefaultGroupName=Kantin Admin
DisableProgramGroupPage=yes
OutputDir=..\dist\installer
OutputBaseFilename=KantinAdmin-Setup-{#AppVersion}
SetupIconFile=kantin.ico
UninstallDisplayIcon={app}\{#AppExe}
Compression=lzma2
SolidCompression=yes
WizardStyle=modern
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
PrivilegesRequired=admin
MinVersion=10.0

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "Buat ikon di Desktop"; GroupDescription: "Ikon tambahan:"
Name: "autostart"; Description: "Jalankan otomatis saat Windows dinyalakan (disarankan untuk komputer staf tenant)"; GroupDescription: "Lainnya:"; Flags: unchecked

[Files]
Source: "..\dist\KantinAdmin\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\Kantin Admin"; Filename: "{app}\{#AppExe}"
Name: "{group}\Hapus Kantin Admin"; Filename: "{uninstallexe}"
Name: "{autodesktop}\Kantin Admin"; Filename: "{app}\{#AppExe}"; Tasks: desktopicon
Name: "{autostartup}\Kantin Admin"; Filename: "{app}\{#AppExe}"; Tasks: autostart

[Run]
Filename: "{app}\{#AppExe}"; Description: "Jalankan Kantin Admin sekarang"; Flags: nowait postinstall skipifsilent

[UninstallDelete]
Type: files; Name: "{app}\config.ini"

[Code]
var
  ServerPage: TInputQueryWizardPage;

procedure InitializeWizard;
begin
  ServerPage := CreateInputQueryPage(wpSelectDir,
    'Alamat server kantin',
    'Ke mana aplikasi ini terhubung?',
    'Isi alamat API backend. Contoh: http://192.168.1.10:8000/api/v1 (server di jaringan kantin) ' +
    'atau https://kantin.kampus.ac.id/api/v1. Alamat ini bisa diubah nanti lewat "Pengaturan server" di halaman login.');
  ServerPage.Add('Alamat API:', False);
  ServerPage.Values[0] := GetPreviousData('ApiUrl', 'http://localhost:8000/api/v1');
end;

procedure RegisterPreviousData(PreviousDataKey: Integer);
begin
  SetPreviousData(PreviousDataKey, 'ApiUrl', ServerPage.Values[0]);
end;

function NextButtonClick(CurPageID: Integer): Boolean;
var
  Url: String;
begin
  Result := True;
  if CurPageID = ServerPage.ID then
  begin
    Url := Trim(ServerPage.Values[0]);
    if (Pos('http://', Lowercase(Url)) <> 1) and (Pos('https://', Lowercase(Url)) <> 1) then
    begin
      MsgBox('Alamat harus diawali http:// atau https://', mbError, MB_OK);
      Result := False;
    end;
  end;
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  Content: String;
begin
  if CurStep = ssPostInstall then
  begin
    Content := '; Dibuat oleh installer Kantin Admin. Ubah lewat "Pengaturan server" di halaman login.' + #13#10 +
               '[server]' + #13#10 +
               'api_url = ' + Trim(ServerPage.Values[0]) + #13#10 +
               'timeout = 10' + #13#10;
    SaveStringToFile(ExpandConstant('{app}\config.ini'), Content, False);
  end;
end;
