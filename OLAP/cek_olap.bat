@echo off
rem Cek OLAP tanpa membuka Schema Workbench: menjalankan 9 query di query_olap.mdx.
rem Butuh Java (JDK 11 ke atas). Jalankan ETL dulu supaya umkm_dw terisi.
rem Kalau Schema Workbench tidak ada di C:\schema-workbench, ubah baris SW_HOME.
rem Kalau MySQL root memakai password, isi MYSQL_PASSWORD.
set "OLAP_DIR=%~dp0"
if "%SW_HOME%"=="" set "SW_HOME=C:\schema-workbench"
if "%MYSQL_USER%"=="" set "MYSQL_USER=root"
set "DRIVER=%OLAP_DIR%..\ETL\koneksi\driver\mysql-connector-j-26.7.0.jar"

if not exist "%SW_HOME%\lib\mondrian.jar" (
    echo Schema Workbench tidak ditemukan di "%SW_HOME%". Ubah baris SW_HOME di berkas ini.
    pause
    exit /b 1
)
java -cp "%SW_HOME%\lib\*;%DRIVER%" "%OLAP_DIR%CekMdx.java" "%OLAP_DIR%forma_umkm_dw.xml" "%OLAP_DIR%query_olap.mdx" %MYSQL_USER% %MYSQL_PASSWORD% 2>nul | findstr /b "LULUS GAGAL Hasil"
echo.
pause
