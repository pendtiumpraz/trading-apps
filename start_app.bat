@echo off
title Gemini Stock Analyzer Launcher
echo ===================================================
echo    Gemini 2.0 Flash Stock Analyzer - Starting...
echo ===================================================
echo.

echo [1/3] Checking/Setting up Database...
php setup_db.php
if %errorlevel% neq 0 (
    echo.
    echo [ERROR] Failed to setup database. Make sure MySQL is running!
    pause
    exit /b
)
echo [OK] Database ready.
echo.

echo [2/3] Opening Application in Browser...
start http://localhost:8000/index.html
echo [OK] Browser launched.
echo.

echo [3/3] Starting PHP Local Server...
echo        Press Ctrl+C to stop the server.
echo.
php -S localhost:8000

pause
