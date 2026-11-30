@echo off
rem Cadangan: menjalankan job ETL tanpa membuka Spoon. MySQL Laragon harus sudah menyala.
set "ETL_DIR=%~dp0"
set SPOON_CONSOLE=1
cd /d C:\pentaho\data-integration
call "C:\pentaho\data-integration\Spoon.bat" -main org.pentaho.di.kitchen.Kitchen -initialDir "%ETL_DIR%." "/file:%ETL_DIR%job_etl_umkm_dw.kjb" /level:Basic
echo.
echo Kode keluar: %ERRORLEVEL%  (0 = berhasil)
pause
