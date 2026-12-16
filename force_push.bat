@echo off
cd /d "%~dp0"
"C:\Program Files\Git\cmd\git.exe" push --force-with-lease=main:57158b2 origin main > push_log.txt 2>&1
echo EXIT %ERRORLEVEL% >> push_log.txt
type push_log.txt
timeout /t 15
