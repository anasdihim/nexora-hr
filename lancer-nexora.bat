@echo off
setlocal
cd /d "%~dp0"
set "NEXORA_PHP="
if exist "D:\xampp\php\php.exe" set "NEXORA_PHP=D:\xampp\php\php.exe"
if not defined NEXORA_PHP if exist "C:\xampp\php\php.exe" set "NEXORA_PHP=C:\xampp\php\php.exe"
if not defined NEXORA_PHP for /f "delims=" %%P in ('where php.exe 2^>nul') do if not defined NEXORA_PHP set "NEXORA_PHP=%%P"
if not defined NEXORA_PHP (
    echo PHP 8.2 est introuvable. Ajoutez php.exe au PATH ou installez XAMPP.
    exit /b 1
)
if not exist "config.local.ini" if not defined ODOO_DB (
    copy /Y "config.example.ini" "config.local.ini" >nul
    echo Renseignez ODOO_DB dans config.local.ini avant de vous connecter.
)
if not defined NEXORA_PORT set "NEXORA_PORT=8088"
echo Nexora HR : http://127.0.0.1:%NEXORA_PORT%/
echo Ctrl+C pour arreter le serveur PHP.
"%NEXORA_PHP%" -d display_errors=0 -d post_max_size=8M -d upload_max_filesize=5M -S 127.0.0.1:%NEXORA_PORT% -t public router.php
exit /b %errorlevel%
