@echo off
chcp 65001 >nul
title Fix Windows SMB Network Sharing Error (0x80070035 / 0xC05D0003)

:: Check for Administrator privileges and self-elevate if needed
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo [i] Requesting Administrator permissions...
    powershell -NoProfile -Command "Start-Process '%~f0' -Verb RunAs"
    exit /b
)

echo ========================================================
echo       Fixing Windows SMB Network Sharing Error
echo ========================================================
echo.

echo [1/3] Disabling SMB Client RequireSecuritySignature...
powershell -NoProfile -Command "Set-SmbClientConfiguration -RequireSecuritySignature $false -Confirm:$false"

echo [2/3] Enabling Insecure Guest Logons...
powershell -NoProfile -Command "Set-SmbClientConfiguration -EnableInsecureGuestLogons $true -Confirm:$false"
reg add "HKLM\SYSTEM\CurrentControlSet\Services\LanmanWorkstation\Parameters" /v AllowInsecureGuestAuth /t REG_DWORD /d 1 /f >nul 2>&1
reg add "HKLM\SYSTEM\CurrentControlSet\Services\LanmanWorkstation\Parameters" /v RequireSecuritySignature /t REG_DWORD /d 0 /f >nul 2>&1

echo [3/3] Opening shared folder \\192.168.1.134 (PC-IT)...
start "" "\\192.168.1.134"

echo.
echo ========================================================
echo   [OK] Configuration complete! 
echo ========================================================
echo.
pause
