Unicode true
!include MUI2.nsh
!include LogicLib.nsh
Name "Kojan"
OutFile "dist\Kojan-Windows.exe"
InstallDir "$LOCALAPPDATA\Programs\Kojan"
RequestExecutionLevel user
SetCompressor /SOLID lzma
!define MUI_ICON "icon.ico"
!define MUI_UNICON "icon.ico"
!define MUI_FINISHPAGE_RUN "$INSTDIR\Kojan.exe"
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "Swedish"
!define U "Software\Microsoft\Windows\CurrentVersion\Uninstall\Kojan"
Section
  nsExec::Exec 'taskkill /IM Kojan.exe /F'
  Sleep 600
  SetOutPath "$INSTDIR"
  File /r "dist\win-unpacked\*.*"
  WriteUninstaller "$INSTDIR\Avinstallera.exe"
  CreateShortcut "$SMPROGRAMS\Kojan.lnk" "$INSTDIR\Kojan.exe"
  CreateShortcut "$DESKTOP\Kojan.lnk" "$INSTDIR\Kojan.exe"
  WriteRegStr HKCU "${U}" "DisplayName" "Kojan"
  WriteRegStr HKCU "${U}" "DisplayVersion" "1.1.0"
  WriteRegStr HKCU "${U}" "DisplayIcon" "$INSTDIR\Kojan.exe"
  WriteRegStr HKCU "${U}" "UninstallString" '"$INSTDIR\Avinstallera.exe"'
SectionEnd
Section "Uninstall"
  nsExec::Exec 'taskkill /IM Kojan.exe /F'
  Sleep 600
  Delete "$SMPROGRAMS\Kojan.lnk"
  Delete "$DESKTOP\Kojan.lnk"
  DeleteRegKey HKCU "${U}"
  DeleteRegValue HKCU "Software\Microsoft\Windows\CurrentVersion\Run" "se.kojan.desktop"
  RMDir /r "$INSTDIR"
SectionEnd
