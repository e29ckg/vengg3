@echo off
setlocal
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy\native\install.ps1" %*
set "result=%errorlevel%"
pause
exit /b %result%
