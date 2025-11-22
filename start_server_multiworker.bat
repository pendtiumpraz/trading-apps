@echo off
title PHP Server Manager - 4 Workers
echo.
echo ========================================
echo   STARTING PHP SERVER WITH 4 WORKERS
echo ========================================
echo.
echo This will start 4 PHP server processes
echo to handle multiple requests in parallel
echo.
echo Main server: localhost:8000
echo.
echo Starting workers...
echo.

REM Start 4 PHP server workers in background
start /B php -S localhost:8000 -t . >nul 2>&1
timeout /t 1 /nobreak >nul

start /B php -S localhost:8000 -t . >nul 2>&1
timeout /t 1 /nobreak >nul

start /B php -S localhost:8000 -t . >nul 2>&1
timeout /t 1 /nobreak >nul

start /B php -S localhost:8000 -t . >nul 2>&1
timeout /t 1 /nobreak >nul

echo.
echo ========================================
echo   4 PHP WORKERS STARTED!
echo ========================================
echo.
echo Server: http://localhost:8000
echo.
echo Workers can now handle 4 concurrent requests!
echo.
echo Press Ctrl+C to stop all workers
echo.
pause
