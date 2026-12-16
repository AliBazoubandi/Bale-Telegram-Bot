@echo off
setlocal
cd /d "%~dp0.."
set "PROJECT_DIR=%CD%"
set "RESULT=0"

net session >nul 2>&1
if %ERRORLEVEL% NEQ 0 (
    echo [ERROR] Run this script as Administrator to install the retry task.
    set "RESULT=1"
    goto :finish
)

set "PHP_BIN="
for /f "delims=" %%i in ('where php 2^>nul') do (
    if not defined PHP_BIN set "PHP_BIN=%%i"
)
if not defined PHP_BIN if exist "C:\xampp\php\php.exe" set "PHP_BIN=C:\xampp\php\php.exe"
if not defined PHP_BIN if exist "D:\xampp\php\php.exe" set "PHP_BIN=D:\xampp\php\php.exe"
if not defined PHP_BIN (
    echo [ERROR] PHP executable not found in PATH or common XAMPP locations.
    set "RESULT=1"
    goto :finish
)

if not exist "%PROJECT_DIR%\logs" mkdir "%PROJECT_DIR%\logs"
if not exist "%PROJECT_DIR%\tools" mkdir "%PROJECT_DIR%\tools"
set "TASK_NAME=SendMessageBots_RetryWorker"
set "RUNNER=%PROJECT_DIR%\tools\run_retry_worker.bat"

> "%RUNNER%" echo @echo off
>> "%RUNNER%" echo cd /d "%PROJECT_DIR%"
>> "%RUNNER%" echo "%PHP_BIN%" "%PROJECT_DIR%\bin\retry_failed_messages.php" ^>^> "%PROJECT_DIR%\logs\retry_worker.log" 2^>^&1

schtasks /Delete /TN "%TASK_NAME%" /F >nul 2>&1
schtasks /Create /TN "%TASK_NAME%" /TR "cmd.exe /c \"%RUNNER%\"" /SC MINUTE /MO 1 /RU "SYSTEM" /RL HIGHEST /F
if %ERRORLEVEL% NEQ 0 (
    echo [ERROR] Could not register the retry worker in Windows Task Scheduler.
    set "RESULT=1"
    goto :finish
)

schtasks /Run /TN "%TASK_NAME%" >nul 2>&1
echo [SUCCESS] Retry worker installed; it checks for due messages every minute.

:finish
if not "%~1"=="--quiet" pause
exit /b %RESULT%
