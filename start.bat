@echo off
cd /d "%~dp0"
echo Starting JHCSC Violation Alert System at http://127.0.0.1:8000 ...
php -S 127.0.0.1:8000 router.php
