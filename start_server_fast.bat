@echo off
cd /d "%~dp0"
title PHP Server (Multi-Worker Mode)

echo Stopping old PHP processes...
taskkill /F /IM php.exe >nul 2>&1

echo.
echo Starting PHP server with multiple workers...
echo Server will be available at: http://localhost:8000
echo.

REM Start 4 PHP workers on same port (OS will handle load balancing)
start /MIN "PHP Worker 1" php -S localhost:8000 -t .
timeout /t 2 /nobreak >nul

start /MIN "PHP Worker 2" php -S 127.0.0.1:8001 -t .
timeout /t 2 /nobreak >nul

start /MIN "PHP Worker 3" php -S 127.0.0.1:8002 -t .
timeout /t 2 /nobreak >nul

start /MIN "PHP Worker 4" php -S 127.0.0.1:8003 -t .

echo.
echo ========================================
echo   4 WORKERS STARTED!
echo ========================================
echo.
echo Main server: http://localhost:8000
echo Worker 2: http://127.0.0.1:8001
echo Worker 3: http://127.0.0.1:8002
echo Worker 4: http://127.0.0.1:8003
echo.
echo Close this window to stop all servers.
echo.
pause

REM Kill all PHP processes on exit
taskkill /F /IM php.exe >nul 2>&1
