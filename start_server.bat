@echo off
cd /d "%~dp0"
title PHP Local Server
echo Starting PHP Server on http://localhost:8000
echo Root Directory: %cd%
php -S localhost:8000
pause
