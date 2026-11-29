@echo off
REM Restart the active web server after the panel response has been sent.
set MODE=%~1
if "%MODE%"=="" set MODE=apache
timeout /t 2 /nobreak >nul
if /I "%MODE%"=="nginx" (
  "%~dp0..\nginx_server\nginx.exe" -p "%~dp0..\nginx_server" -c conf/nginx.conf -s quit >nul 2>&1
  timeout /t 1 /nobreak >nul
  wscript //B //Nologo "%~dp0start-nginx-silent.vbs"
) else (
  taskkill /F /IM httpd.exe >nul 2>&1
  timeout /t 1 /nobreak >nul
  wscript //B //Nologo "%~dp0start-httpd-silent.vbs"
)
