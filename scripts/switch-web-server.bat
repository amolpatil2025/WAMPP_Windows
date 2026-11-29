@echo off
REM Stop whichever server holds port 80, then start Apache or Nginx.
set MODE=%~1
if "%MODE%"=="" set MODE=apache
timeout /t 2 /nobreak >nul
taskkill /F /IM httpd.exe >nul 2>&1
"%~dp0..\nginx_server\nginx.exe" -p "%~dp0..\nginx_server" -c conf/nginx.conf -s quit >nul 2>&1
powershell -NoProfile -ExecutionPolicy Bypass -Command "$root=(Resolve-Path '%~dp0..\nginx_server').Path.ToLower(); Get-CimInstance Win32_Process -Filter \"Name='nginx.exe'\" | Where-Object { $_.ExecutablePath -and $_.ExecutablePath.ToLower().StartsWith($root) } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }" >nul 2>&1
timeout /t 1 /nobreak >nul
if /I "%MODE%"=="nginx" (
  wscript //B //Nologo "%~dp0start-nginx-silent.vbs"
) else (
  wscript //B //Nologo "%~dp0start-httpd-silent.vbs"
)
