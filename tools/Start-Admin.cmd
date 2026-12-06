@echo off
cd /d "%~dp0.."
set "THREETIQ_CMS_DATA_DIR=C:\Users\Emad\.codex\visualizations\2026\10\31\01a19125-bc7b-75b1-a2be-2c7d654eed16\3tiq-private\runtime"
set "ADMIN_PHP=D:\FaraFarda\.tools\php\php.exe"
if not exist "%ADMIN_PHP%" set "ADMIN_PHP=php"
start "" "http://127.0.0.1:8790/3tiq-admin/"
"%ADMIN_PHP%" -S 127.0.0.1:8790 -t . tools/admin-router.php
pause
