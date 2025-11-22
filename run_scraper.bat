@echo off
cd /d "%~dp0"
title Gemini Trader Auto Scraper
echo Starting Auto Scraper Service...
echo Root Directory: %cd%
:loop
php auto_scrape.php
echo Scraper crashed or stopped. Restarting in 5 seconds...
timeout /t 5
goto loop
