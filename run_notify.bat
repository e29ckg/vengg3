@echo off
setlocal
if not defined XAMPP_ROOT set "XAMPP_ROOT=C:\xampp"
set "PHP_EXE=%XAMPP_ROOT%\php\php.exe"
set "NOTIFY_SCRIPT=%~dp0backend\cron\daily_notify.php"

if not exist "%PHP_EXE%" (
    >&2 echo XAMPP PHP not found: "%PHP_EXE%"
    exit /b 1
)
if not exist "%NOTIFY_SCRIPT%" (
    >&2 echo Notification script not found: "%NOTIFY_SCRIPT%"
    exit /b 1
)

"%PHP_EXE%" -f "%NOTIFY_SCRIPT%" -- %*
exit /b %ERRORLEVEL%
