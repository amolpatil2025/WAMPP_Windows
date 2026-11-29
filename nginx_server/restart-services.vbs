Option Explicit

Dim WshShell
Set WshShell = CreateObject("WScript.Shell")

' Give the PHP response time to reach the browser.
WScript.Sleep 1500

' Stop Nginx and PHP FastCGI silently.
WshShell.Run "cmd.exe /c taskkill /IM nginx.exe /F >nul 2>&1", 0, True
WshShell.Run "cmd.exe /c taskkill /IM php-cgi.exe /F >nul 2>&1", 0, True

WScript.Sleep 1000

' Start the local environment silently.
WshShell.Run "cmd.exe /c ""C:\nginx\run.bat""", 0, False

Set WshShell = Nothing