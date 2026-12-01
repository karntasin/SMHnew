@echo off
chcp 65001 >nul
title Install EPSON L3210 Shared Printer via Local Port

:: Check for Administrator privileges and self-elevate if needed
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo [i] Requesting Administrator permissions...
    powershell -NoProfile -Command "Start-Process '%~f0' -Verb RunAs"
    exit /b
)

echo ========================================================
echo       Installing EPSON L3210 Shared Printer
echo       Target: \\192.168.1.134\EPSON L3210 prang
echo ========================================================
echo.

echo [1/4] Registering Local Port in Windows Registry...
reg add "HKLM\SOFTWARE\Microsoft\Windows NT\CurrentVersion\Ports" /v "\\192.168.1.134\EPSON L3210 prang" /t REG_SZ /d "" /f >nul
reg add "HKLM\SOFTWARE\Microsoft\Windows NT\CurrentVersion\Ports" /v "\\PC-IT\EPSON L3210 prang" /t REG_SZ /d "" /f >nul

echo [2/4] Restarting Print Spooler to load new port...
net stop spooler >nul 2>&1
net start spooler >nul 2>&1

echo [3/4] Adding Printer with EPSON L3210 Series Driver...
powershell -NoProfile -Command ^
  "$port = '\\192.168.1.134\EPSON L3210 prang';" ^
  "$printerName = 'EPSON L3210 (PC-IT)';" ^
  "$driverName = 'EPSON L3210 Series';" ^
  "Remove-Printer -Name $printerName -ErrorAction SilentlyContinue;" ^
  "try {" ^
  "    Add-Printer -Name $printerName -DriverName $driverName -PortName $port -ErrorAction Stop;" ^
  "    Write-Host '==> Success! Printer added successfully.' -ForegroundColor Green;" ^
  "} catch {" ^
  "    Write-Host '==> Error: ' $_.Exception.Message -ForegroundColor Red;" ^
  "}"

echo.
echo [4/4] Opening Printers & Scanners to verify...
start control printers

echo.
echo ========================================================
echo   [OK] Process completed!
echo ========================================================
echo.
pause
