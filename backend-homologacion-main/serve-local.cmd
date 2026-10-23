@echo off
setlocal
cd /d "%~dp0"
if not exist "storage\framework\uploads" mkdir "storage\framework\uploads"
cd /d "%~dp0public"
php -d "upload_tmp_dir=%~dp0storage\framework\uploads" -d "sys_temp_dir=%~dp0storage\framework\uploads" -S 127.0.0.1:8000 "%~dp0vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
