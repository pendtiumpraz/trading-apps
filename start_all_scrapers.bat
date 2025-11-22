@echo off
title Scraper Manager - Starting All Workers
echo.
echo ========================================
echo   STARTING 2 SCRAPER WORKERS
echo ========================================
echo.
echo Worker 1: most-active, gainers, losers, cryptocurrencies
echo Worker 2: trending, currencies, climate-leaders
echo.
echo Starting workers in separate windows...
echo.

start "" run_scraper_worker1.bat
timeout /t 2 /nobreak >nul

start "" run_scraper_worker2.bat
timeout /t 2 /nobreak >nul

echo.
echo ========================================
echo   ALL WORKERS STARTED!
echo ========================================
echo.
echo Two scraper windows should now be running.
echo Close this window if you want to stop them.
echo.
pause
