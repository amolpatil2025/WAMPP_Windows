taskkill /IM nginx.exe /F
taskkill /IM php-cgi.exe /F >nul 2>&1
cd C:\nginx
start nginx
cd php
#php-cgi.exe -b 127.0.0.1:9123
start /B "" "C:\nginx\php\php-cgi.exe" -b 127.0.0.1:9123 -c "C:\nginx\php\php.ini" >nul 2>&1
start /B "" "C:\nginx\php8.0\php-cgi.exe" -b 127.0.0.1:9124 -c "C:\nginx\php8.0\php.ini" >nul 2>&1
cd .. >nul 2>&1
