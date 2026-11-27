@echo off
chcp 65001 >nul
title Fix Shared Printer Error 0x00000709

:: Check for Administrator privileges and self-elevate if needed
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo [i] Requesting Administrator permissions...
    powershell -NoProfile -Command "Start-Process '%~f0' -Verb RunAs"
    exit /b
)

echo ========================================================
echo       Fixing Windows Printer Sharing Error (0x00000709)
echo ========================================================
echo.

echo [1/4] Configuring RPC connection over Named Pipes...
reg add "HKLM\SOFTWARE\Policies\Microsoft\Windows NT\Printers\RPC" /v RpcUseNamedPipeProtocol /t REG_DWORD /d 1 /f >nul
reg add "HKLM\SOFTWARE\Policies\Microsoft\Windows NT\Printers\RPC" /v RpcOverNamedPipes /t REG_DWORD /d 1 /f >nul

echo [2/4] Disabling RPC Authentication Privacy enforcement...
reg add "HKLM\System\CurrentControlSet\Control\Print" /v RpcAuthnLevelPrivacyEnabled /t REG_DWORD /d 0 /f >nul

echo [3/4] Allowing Point and Print Driver installation...
reg add "HKLM\SOFTWARE\Policies\Microsoft\Windows NT\Printers\PointAndPrint" /v RestrictDriverInstallationToAdministrators /t REG_DWORD /d 0 /f >nul

echo [4/4] Restarting Print Spooler service...
net stop spooler >nul 2>&1
net start spooler >nul 2>&1

echo.
echo ========================================================
echo   [OK] Fix completed successfully!
echo.
echo   You can now connect to your shared printer:
echo   - Open: \\192.168.1.134 or \\PC-IT
echo   - Right-click the printer and select "Connect"
echo ========================================================
echo.
start "" "\\192.168.1.134"
pause
