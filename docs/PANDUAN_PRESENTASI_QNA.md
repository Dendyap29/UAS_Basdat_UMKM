# Panduan presentasi dan tanya jawab UAS Basis Data (Kelompok F)

Catatan internal kelompok untuk persiapan demo. Semua angka di sini diambil dari database pada 5 Des 2026.

## 1. Persiapan sebelum presentasi

1. Laragon: nyalakan MySQL. Cek di HeidiSQL ada `umkm_pakaian` dan `umkm_dw`.
2. Terminal di folder proyek: `php artisan serve`. Buka `http://127.0.0.1:8000`. Start pertama agak lama, tunggu sampai halaman login muncul.
3. Siapkan tiga tab browser: login admin (`admin` / `admin123`), login kasir (`siti` / `kasir123`), dan login customer.
4. Buka Spoon, load `ETL/job_etl_umkm_dw.kjb`. Kalau Spoon bermasalah, pakai `ETL/jalankan_etl.bat`.
5. Buka Schema Workbench dengan `OLAP/forma_umkm_dw.xml`, siapkan `OLAP/query_olap.mdx`.
6. Buka HeidiSQL dan `ETL/sql/cek_isi_dw.sql` untuk menunjukkan isi tabel.
7. Sesudah demo, kalau data uji mau dibuang: impor ulang `database/dump/umkm_pakaian_oltp.sql` dan `database/dump/umkm_dw.sql`.

## 2. Urutan demo (sekitar 10–15 menit)

| Urutan | Yang ditunjukkan | Poin yang disampaikan |
|---|---|---|
| 1 | Masalah dan tujuan | OLTP bagus untuk mencatat, tapi berat untuk analisis. Jadi dibuat DW terpisah. |
| 2 | Website (customer, kasir, admin) | Satu login, tiga peran. Stok dan HPP berubah saat barang diterima atau terjual. |
| 3 | Star schema (`star_schema/1_fact_constellation.png`) | 3 fakta, 6 dimensi, dim_waktu dipakai ketiga fakta. |
| 4 | ETL di Spoon | Dimensi dulu, baru fakta. Di akhir job ada validasi 16 pemeriksaan OLTP vs DW. |
| 5 | OLAP di Schema Workbench | Jalankan roll-up dan drill-across, angkanya sama dengan SQL pembanding. |
| 6 | Dashboard | Filter periode/kanal, laba rugi, pilihan kategori (drill-down), promo. |
| 7 | Uji pembaruan data secara langsung | Transaksi baru di kasir, lalu ETL, lalu omzet di dashboard naik sebesar nota. |

Uji pembaruan data langsung (langkah 7):
1. Catat omzet dan jumlah transaksi di dashboard.
2. Di tab kasir, buat 1 transaksi tunai guest. Catat nomor nota dan totalnya.
3. Refresh dashboard: angka belum berubah, karena dashboard membaca DW, bukan OLTP.
4. Jalankan job ETL. Tunggu sampai selesai (sekitar 5 detik).
5. Refresh dashboard: omzet naik tepat sebesar nota, transaksi +1.

Yang perlu diketahui: kalau demo dilakukan bulan Desember 2026, transaksi baru masuk bulan baru. Tren bulanan akan menampilkan titik "Des 26" yang sangat rendah karena baru berisi satu nota. Itu wajar, bukan error. Filter bawaan "Semua periode" sengaja dipilih supaya angka utama tetap sama dengan total OLTP.

## 3. Angka yang perlu diingat

| Angka | Nilai |
|---|---|
| Periode data | 1 Des 2025 – 30 Nov 2026 (365 hari) |
| Nota valid (BERHASIL + SELESAI) | 3.423 dari 3.502 nota |
| Nota yang tidak masuk DW | 70 gagal/batal, 4 dikirim, 5 diproses |
| Omzet | Rp2.320.730.840 |
| HPP | Rp1.394.291.020 |
| Laba kotor | Rp926.439.820 (margin 39,9%) |
| Biaya operasional | Rp101.561.923 (66 tagihan) |
| Laba operasional | Rp824.877.897 (35,5% dari omzet) |
| Pembelian barang diterima | Rp1.781.839.200 |
| Selisih uang masuk dan keluar | Rp437.329.717 |
| Unit terjual | 10.227 |
| Rata-rata per nota | Rp677.982 |
| Baris fakta | penjualan 6.816, pembelian 2.496, biaya 66 |
| Baris dimensi | waktu 365, produk 319 varian (32 produk, 6 kategori), promo 11 (10 + "Tanpa promo"), transaksi 5, supplier 6, jenis pengeluaran 6 |

Kenapa laba operasional (Rp824,9 jt) jauh lebih besar dari sisa uang (Rp437,3 jt)? Selisihnya Rp387,5 jt sama dengan pembelian dikurangi HPP. Uang itu sekarang berbentuk stok yang belum terjual.

## 4. Penjelasan singkat tiap bagian

**OLTP (`umkm_pakaian`)**: 14 tabel, dinormalisasi. Stok dicatat per varian (ukuran + warna). HPP memakai rata-rata bergerak: dihitung ulang tiap barang diterima, lalu disalin ke `hpp_satuan` saat barang terjual.

**Fakta**
- `fact_penjualan`: satu baris = satu barang pada satu nota valid. Ukuran: qty, omzet, diskon_promo, hpp, laba_kotor. `no_nota` dan `jam` disimpan langsung (degenerate dimension).
- `fact_pembelian`: satu baris = satu barang pada pembelian yang DITERIMA, memakai tanggal diterima.
- `fact_biaya_operasional`: satu baris = satu tagihan biaya, tanpa PEMBELIAN_PRODUK supaya tidak dobel dengan fact_pembelian.

**Dimensi**
- `dim_waktu`: dibuat dari tanggal paling awal sampai paling akhir di ketiga sumber, dibulatkan ke awal/akhir bulan. Kunci YYYYMMDD.
- `dim_produk`: per varian, kategori digabung (denormalisasi) supaya cukup sekali join.
- `dim_promo`: 10 promo + baris 0 "Tanpa promo", jadi promo_key tidak pernah kosong.
- `dim_transaksi`: junk dimension (kanal × metode bayar × tipe pelanggan), hanya kombinasi yang ada di data, jadi 5 baris.
- `dim_supplier`, `dim_jenis_pengeluaran` (kelompok Tetap/Variabel).

**ETL**: full load. Urutan: buat tabel, kosongkan fakta lalu dimensi, muat 6 dimensi, muat 3 fakta (lookup surrogate key), validasi 16 pemeriksaan.

**OLAP**: 3 cube (Penjualan, Pembelian, Biaya) + virtual cube Keuangan. Query di `OLAP/query_olap.mdx`: roll-up, drill-down (waktu dan produk), slice, dice, pivot, drill-across, supplier, biaya.

**Dashboard**: membaca DW lewat koneksi Laravel kedua (`dw`), bukan lewat Mondrian. Stok menipis ada di menu Produk karena harus data saat ini (OLTP), bukan data saat ETL terakhir.

## 5. Kemungkinan pertanyaan dosen

**Desain DW**

1. *Kenapa tiga fakta, tidak satu?*
   Ketiganya proses bisnis yang berbeda dengan grain berbeda: barang terjual per nota, barang dibeli per pembelian, dan tagihan biaya. Kalau digabung, angkanya tercampur dan ada baris kosong.

2. *Apa itu grain fact_penjualan?*
   Satu barang (varian) pada satu nota yang statusnya BERHASIL dan SELESAI.

3. *Kenapa promo tidak masuk dim_transaksi?*
   Promo melekat ke barang, bukan ke nota. Satu nota bisa berisi barang promo dan barang harga normal. Promo juga punya atribut sendiri (persen diskon, tanggal mulai dan selesai).

4. *Kenapa tidak ada dim_pelanggan atau dim_kasir?*
   Tidak ada grafik yang butuh rincian per orang. Yang dibutuhkan cuma tipe pelanggan (member/guest), dan itu sudah ada di dim_transaksi.

5. *Kenapa supplier tidak digabung ke dim_produk?*
   Supplier ditentukan di setiap pembelian, bukan sifat tetap produk.

6. *Apa itu junk dimension?*
   Dimensi yang menampung beberapa atribut kecil yang pilihannya sedikit. Di sini kanal, metode bayar, dan tipe pelanggan, totalnya 5 kombinasi.

7. *Star schema atau snowflake?*
   Star schema per fakta. Karena dim_waktu dan dim_produk dipakai lebih dari satu fakta, keseluruhannya disebut fact constellation (galaxy schema).

8. *Kenapa pakai surrogate key?*
   Supaya DW tidak bergantung pada kode sistem sumber. Join pakai angka juga lebih cepat.

9. *Kenapa PEMBELIAN_PRODUK tidak masuk fact_biaya_operasional?*
   Nilainya sudah ada di fact_pembelian. Kalau diambil juga, pembelian barang terhitung dua kali.

10. *Kenapa omzet pakai nominal_bayar?*
    Itu uang yang benar-benar diterima. Diskon poin dicatat per nota, jadi dibagi ke tiap baris sebanding subtotal, dan sisa pembulatan masuk baris terakhir. Total omzet per nota tetap sama dengan nominal_bayar.

11. *Kenapa hanya BERHASIL + SELESAI yang masuk?*
    Pendapatan diakui saat kewajiban ke pembeli sudah selesai (PSAK 115). Pesanan yang masih diproses atau dikirim belum dihitung, yang gagal tidak pernah dihitung.

12. *HPP dihitung bagaimana?*
    Rata-rata tertimbang bergerak. Contoh: sisa 2 pcs HPP Rp100.000, masuk 6 pcs Rp90.000, HPP baru = (2×100.000 + 6×90.000) ÷ 8 = Rp92.500. Nilainya disalin ke detail penjualan saat barang terjual, jadi pembelian berikutnya tidak mengubah HPP transaksi lama.

**ETL**

13. *Kenapa dimensi dimuat dulu?*
    Fakta butuh surrogate key dari dimensi lewat lookup. Waktu mengosongkan, urutannya kebalikannya (fakta dulu) supaya tidak melanggar foreign key.

14. *Full load atau incremental?*
    Full load: DW dikosongkan lalu dimuat ulang. Datanya masih kecil (sekitar 4 detik), dan cara ini menjamin tidak ada data dobel. Kalau data sudah besar, bisa diganti incremental (ada di saran).

15. *Bagaimana memastikan hasil ETL benar?*
    Di akhir job ada 16 pemeriksaan yang membandingkan OLTP dan DW: jumlah baris, jumlah nota, unit, omzet per nota, laba = omzet − HPP, pembelian, biaya, dan lain-lain. Semuanya harus LULUS. Step Metrics juga menunjukkan baris dibaca = baris ditulis, tanpa error.

16. *Kalau ETL dijalankan dua kali, datanya dobel?*
    Tidak. Sudah diuji: jumlah baris dan omzet tetap.

17. *Kalau ada transaksi baru, kapan muncul di dashboard?*
    Setelah ETL dijalankan. Dashboard membaca DW, jadi sebelum ETL angkanya belum berubah.

**OLAP**

18. *Bedakan roll-up dan drill-down.*
    Roll-up naik ke tingkat lebih ringkas (bulan ke tahun). Drill-down turun ke rincian (kuartal ke bulan, kategori ke produk).

19. *Slice dan dice?*
    Slice memotong satu dimensi di satu nilai (tahun 2026). Dice memotong beberapa dimensi sekaligus (Jaket dan Celana, dua kanal, tahun 2026).

20. *Pivot?*
    Memutar posisi baris dan kolom. Contohnya ukuran di baris dan warna di kolom, ditukar pun angkanya sama.

21. *Drill-across?*
    Menyandingkan ukuran dari fakta yang berbeda lewat dimensi yang sama. Di sini virtual cube Keuangan menggabungkan omzet, pembelian, dan biaya per kuartal.

22. *Kenapa dashboard tidak memakai Mondrian?*
    Dashboard cukup membaca tabel DW dengan SQL lewat Laravel, lebih ringan untuk web. Mondrian dipakai untuk analisis OLAP dan untuk mencocokkan angka: 9 query MDX, hasilnya sama dengan SQL pembanding.

23. *Jumlah Transaksi di cube dihitung bagaimana?*
    Distinct count no_nota, supaya nota yang isinya beberapa barang tetap dihitung satu.

**Dashboard**

24. *Operasi OLAP apa saja di dashboard?*
    Filter periode (slice waktu), tren bulanan/kuartalan (roll-up) dan harian kalau pilih satu bulan (drill-down), pilihan kategori di tabel produk (drill-down kategori ke produk), ukuran × warna (pivot), uang masuk vs keluar dan laba rugi (drill-across).

25. *Kenapa filter kanal tidak mengubah laba operasional dan pembelian?*
    Pembelian dan biaya tidak punya kanal. Kartunya diberi tanda "semua kanal".

25b. *Di cube Keuangan, kenapa Laba Operasional per produk kosong?*
    Biaya seperti sewa dan gaji tidak bisa dibagi ke produk. Kalau dipaksa, laba operasional per produk jadi sama dengan laba kotor. Jadi rumusnya hanya diisi saat Produk di level Semua Produk.

26. *Sell-through artinya apa?*
    Unit terjual dibagi unit dibeli pada periode yang sama. Lewat 100% berarti stok lama ikut terjual.

27. *Uplift promo dihitung bagaimana?*
    Rata-rata unit per hari saat promo dibandingkan rata-rata unit per hari produk yang sama ketika tidak promo, lalu dikurangi 1. Ini perbandingan sederhana, belum memisahkan pengaruh lain seperti musim.

28. *Member vs guest kenapa hanya offline?*
    Pembeli online pasti member, jadi kalau online ikut dihitung, perbandingannya tidak adil.

29. *Kenapa stok menipis tidak di dashboard?*
    Stok harus menunjukkan kondisi saat ini, sedangkan dashboard memakai data dari ETL terakhir. Jadi stok menipis ditaruh di menu Produk yang membaca OLTP langsung.

30. *Kenapa grafik dibuat sendiri dengan SVG?*
    Supaya tetap jalan tanpa internet (tidak memakai library dari CDN).

**Temuan bisnis (Bab VIII)**

31. Jaket paling besar omzetnya (Rp487,8 jt), margin antarkategori hampir sama (38–41%).
32. Ukuran M dan warna hitam paling laku.
33. Offline 56,8% omzet, online 43,2%. Member menyumbang 63,7% omzet offline, tapi rata-rata per nota member (Rp679.159) tidak lebih besar dari guest (Rp693.534).
34. Paling ramai Sabtu pukul 19.00 (81 transaksi).
35. 7 dari 9 promo menaikkan penjualan per hari, tapi margin saat promo selalu di bawah margin tanpa promo (40,8%).
36. Biaya tetap 58% dari biaya operasional, terbesar sewa ruko dan gudang.

## 6. Keterbatasan (jawab jujur kalau ditanya)

- Data dari seeder, bukan toko sungguhan.
- Full load, dan ETL masih dijalankan manual.
- Riwayat perubahan atribut produk/promo tidak disimpan (belum SCD tipe 2).
- Uplift promo belum memisahkan pengaruh musim.

## 7. Pembagian bicara (usulan)

| Anggota | Bagian |
|---|---|
| Aditya | Latar belakang, OLTP, ERD/PDM, aturan bisnis (HPP, promo) |
| Mutiara | Desain DW (fakta, dimensi, grain, bus matrix), ETL dimensi |
| Tresnaldi | ETL fakta, validasi, OLAP dan MDX |
| Dendy | Dashboard, uji pembaruan data langsung, blackbox, kesimpulan |
