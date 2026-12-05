# Koneksi ETL dan OLAP

| Berkas | Dipakai untuk | Disalin ke |
|---|---|---|
| `jdbc.properties.contoh` | koneksi JNDI `UMKM_OLTP` dan `UMKM_DW` untuk Pentaho | ditambahkan ke `C:\pentaho\data-integration\simple-jndi\jdbc.properties` |
| `driver/mysql-connector-j-26.7.0.jar` | driver MySQL untuk Pentaho (class `com.mysql.cj.jdbc.Driver`) | `C:\pentaho\data-integration\lib\` dan `C:\schema-workbench\drivers\` |
| `driver/mysql-connector-java-5.1.7-bin.jar` | driver MySQL untuk Schema Workbench (class `org.gjt.mm.mysql.Driver`) | `C:\schema-workbench\drivers\` |

Setelan bawaan: MySQL di `localhost:3306`, user `root` tanpa password, database `umkm_pakaian` dan `umkm_dw`.
Langkah lengkap: `docs/SETUP_AND_RUN.md`.
