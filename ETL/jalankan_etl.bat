@echo off
rem Menjalankan job ETL tanpa membuka Spoon. MySQL harus sudah menyala.
rem Kalau Pentaho tidak ada di C:\pentaho\data-integration, ubah baris PDI_HOME di bawah.
set "ETL_DIR=%~dp0"
if "%PDI_HOME%"=="" set "PDI_HOME=C:\pentaho\data-integration"

if not exist "%PDI_HOME%\Spoon.bat" (
    echo Pentaho tidak ditemukan di "%PDI_HOME%".
    echo Ubah baris PDI_HOME di berkas ini sesuai folder data-integration di komputer kamu.
    pause
    exit /b 1
)
if not exist "%PDI_HOME%\simple-jndi\jdbc.properties" (
    echo Berkas "%PDI_HOME%\simple-jndi\jdbc.properties" tidak ada.
    pause
    exit /b 1
)
findstr /c:"UMKM_OLTP/url" "%PDI_HOME%\simple-jndi\jdbc.properties" >nul || (
    echo Koneksi UMKM_OLTP dan UMKM_DW belum ada di jdbc.properties.
    echo Salin isi ETL\koneksi\jdbc.properties.contoh ke "%PDI_HOME%\simple-jndi\jdbc.properties".
    pause
    exit /b 1
)
dir /b "%PDI_HOME%\lib\mysql-connector-j-*.jar" >nul 2>&1 || (
    echo Driver MySQL belum ada di "%PDI_HOME%\lib".
    echo Salin ETL\koneksi\driver\mysql-connector-j-26.7.0.jar ke folder tersebut.
    pause
    exit /b 1
)

set SPOON_CONSOLE=1
cd /d "%PDI_HOME%"
call "%PDI_HOME%\Spoon.bat" -main org.pentaho.di.kitchen.Kitchen -initialDir "%ETL_DIR%." "/file:%ETL_DIR%job_etl_umkm_dw.kjb" /level:Basic
echo.
echo Kode keluar: %ERRORLEVEL%  (0 = berhasil)
pause
