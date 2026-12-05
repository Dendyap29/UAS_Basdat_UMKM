# Konsep Star Schema DW FORMA: 3 Fakta + 6 Dimensi

Status: **final, sudah diuji dengan prototipe (bagian 8) dan diaudit sebelum implementasi (bagian 9); sudah diimplementasi di Pentaho (`ETL/`) dan Mondrian (`OLAP/`)** · 30 Nov 2026
Menggantikan seluruh desain DW sebelumnya.
Dasar: rancangan dashboard (KPI 6 + V1–V11) dan [KEPUTUSAN_DEFINISI_DATA_DW.md](KEPUTUSAN_DEFINISI_DATA_DW.md) (OLTP sudah diperbaiki, commit `acd64f5`).

Prinsip desain:
1. **Satu fakta = satu proses bisnis** (penjualan, pembelian, biaya operasional).
2. **Satu dimensi = satu pertanyaan**: kapan, barang apa, promo apa, dengan cara apa, dari supplier siapa, biaya apa.
3. **Setiap kolom yang disimpan dipakai minimal satu visual.** Tidak ada dua dimensi yang menjelaskan hal yang sama.

```
                              dim_waktu
                 ┌────────────────┼────────────────────┐
                 │                │                    │
 dim_promo ── fact_penjualan    fact_pembelian ── dim_supplier
                 │      \        /
       dim_transaksi    dim_produk        fact_biaya_operasional ── dim_jenis_pengeluaran
                                          (juga ke dim_waktu)
```

---

## 1. Dari entitas OLTP ke DW

Entitas **keterangan** (master) menjadi **dimensi**. Entitas **transaksi** (kejadian yang ada angkanya) menjadi **fakta**. Fakta mengambil angka langsung dari entitas transaksi dan mengambil **kode (surrogate key)** dari dimensi lewat lookup. Karena itu dimensi selalu dimuat lebih dulu.

| Entitas OLTP | Jenis | Menjadi |
|---|---|---|
| `kategori_produk`, `produk`, `varian_produk` | master | **dim_produk** |
| `promo` | master | **dim_promo** |
| `supplier` | master | **dim_supplier** |
| `pengeluaran.jenis_pengeluaran` (6 nilai tetap) | daftar jenis | **dim_jenis_pengeluaran** |
| kolom `kanal_penjualan`, `metode_pembayaran`, ada/tidaknya `penjualan_member` | keterangan kecil di nota | **dim_transaksi** |
| kalender (dibuat ETL) | – | **dim_waktu** |
| `penjualan` + `detail_penjualan` (+ `penjualan_member`) | transaksi | **fact_penjualan** |
| `pembelian_produk` + `detail_pembelian` | transaksi | **fact_pembelian** |
| `pengeluaran` (tanpa `PEMBELIAN_PRODUK`) | transaksi | **fact_biaya_operasional** |
| `akun`, `promo_produk`, `mutasi_stok` | – | tidak dimuat (tidak dipakai visual; stok adalah data real-time di OLTP) |

Contoh alur satu baris `pengeluaran` (PNG0012, 3 Jan 2026, SEWA, Rp4.500.000):
`tanggal` → cari di dim_waktu → `tanggal_key 20260103`; `SEWA` → cari di dim_jenis_pengeluaran → `jenis_pengeluaran_key 1`; disimpan di fakta: `20260103, 1, PNG0012, 4.500.000`.

---

## 2. Tiga fakta

| | **F1 `fact_penjualan`** | **F2 `fact_pembelian`** | **F3 `fact_biaya_operasional`** |
|---|---|---|---|
| **Pertanyaan besar** | Seberapa laku dan seberapa untung? | Uang untuk stok keluar ke mana? | Berapa biaya menjalankan toko, dan untuk apa? |
| **Grain (1 baris =)** | 1 barang di 1 nota valid (BERHASIL + SELESAI) | 1 barang di 1 pembelian DITERIMA | 1 tagihan biaya (selain pembelian barang) |
| **Sumber OLTP** | `penjualan`, `detail_penjualan`, `penjualan_member` | `pembelian_produk`, `detail_pembelian` | `pengeluaran` |
| **Tanggal** | `tanggal_penjualan` | `tanggal_diterima` | `tanggal_pengeluaran` |
| **Dimensi** | waktu, produk, promo, transaksi | waktu, produk, supplier | waktu, jenis pengeluaran |
| **Kolom degenerate** | `no_nota`, `jam` | `no_pembelian` | `no_pengeluaran` |
| **Angka (aditif)** | `qty`, `omzet`, `diskon_promo`, `hpp`, `laba_kotor` | `qty_beli`, `nilai_pembelian` | `nominal` |
| **Visual** | KPI Omzet, Laba kotor + margin, Transaksi, AOV, Unit · V1, V3 (omzet, HPP), V4–V10 | V2 (uang keluar) · V5 (sell-through) · V11a | KPI Laba operasional · V2 · V3 (biaya) · V11b |
| **Baris** | 6.816 | 2.496 | 66 |

### Kolom F1 `fact_penjualan`

| Kolom | Jenis | Isi | Dipakai oleh |
|---|---|---|---|
| `penjualan_key` | PK | nomor urut baris fakta (surrogate key) | – |
| `tanggal_key` | FK dim_waktu | tanggal transaksi | semua visual waktu, V9 (hari) |
| `produk_key` | FK dim_produk | varian yang terjual | V4, V5, V6, V10 |
| `promo_key` | FK dim_promo | promo baris itu; 0 = Tanpa promo | V10 |
| `transaksi_key` | FK dim_transaksi | kanal × metode × tipe pelanggan | filter kanal, V7, V8 |
| `no_nota` | degenerate | `id_penjualan` | KPI Transaksi, AOV, V9 |
| `jam` | degenerate (7–23) | jam transaksi | V9 |
| `qty` | angka | `jumlah` | KPI Unit, V5, V6, V10 |
| `omzet` | angka | `harga_satuan × jumlah − alokasi diskon poin` = uang yang benar-benar diterima | hampir semua |
| `diskon_promo` | angka | `(harga_normal − harga_satuan) × jumlah` | V10 (biaya promo) |
| `hpp` | angka | `hpp_satuan × jumlah` (moving average dari OLTP) | KPI Laba, V3, V4, V5, V10 |
| `laba_kotor` | angka | `omzet − hpp` | KPI Laba, V1, V4, V5 |

Diskon poin dialokasikan proporsional ke tiap baris nota; sisa pembulatan diletakkan di baris terakhir, sehingga Σ omzet per nota = `nominal_bayar`.

**Tidak disimpan** karena tidak aditif: margin %, harga satuan, persen diskon, dan jumlah transaksi. Semuanya dihitung saat query (margin = Σ laba_kotor ÷ Σ omzet; transaksi = `COUNT(DISTINCT no_nota)`).

### Kolom F2 `fact_pembelian`
`pembelian_key` (PK), `tanggal_key` (FK, tanggal diterima), `produk_key` (FK), `supplier_key` (FK), `no_pembelian`, `qty_beli`, `nilai_pembelian` (= `jumlah × harga_satuan`). DIPESAN dan BATAL tidak masuk.

`produk_key` dan `qty_beli` dipakai V5 (sell-through = unit terjual ÷ unit dibeli per produk, drill-across F1 + F2 lewat dim_produk). `nilai_pembelian` dan `supplier_key` dipakai V2 dan V11a.

### Kolom F3 `fact_biaya_operasional`
`biaya_key` (PK), `tanggal_key` (FK), `jenis_pengeluaran_key` (FK), `no_pengeluaran`, `nominal`. Jenis `PEMBELIAN_PRODUK` tidak masuk, karena itu catatan yang sama dengan F2; kalau ikut, pembelian terhitung dua kali di uang keluar.

---

## 3. Enam dimensi

### 3.1 `dim_waktu`: kapan?

| | |
|---|---|
| **Tujuan** | Memotong angka per periode, dan menjadi **penghubung ketiga fakta** (conformed dimension). |
| **Grain** | 1 baris = 1 tanggal, **tanpa lubang**, termasuk hari tanpa transaksi. Rentang dibentuk ETL dari tanggal paling awal sampai paling akhir di ketiga sumber (penjualan, pembelian diterima, pengeluaran), dibulatkan ke awal dan akhir bulan. Data sekarang: 1 Des 2025 – 30 Nov 2026 = **365 baris**. |
| **Kolom** | `tanggal_key` (YYYYMMDD), `tanggal`, `hari_ke` (1 = Senin … 7 = Minggu, untuk urutan V9), `nama_hari`, `bulan`, `nama_bulan`, `kuartal`, `tahun` |
| **Hierarki** | Tahun → Kuartal → Bulan → Tanggal |
| **Membentuk fakta** | F1, F2, F3 |
| **Visual** | filter global, semua KPI, V1 (drill-down), V2, V3, V9 (hari), V10 (jumlah hari promo) |
| **Kenapa perlu** | Hanya lewat dimensi ini penjualan, pembelian, dan biaya bisa digabung per bulan untuk laba (V3) dan arus kas (V2). Semua tanggal harus ada supaya penyebut "jumlah hari" di V10 benar. |

### 3.2 `dim_produk`: barang apa?

| | |
|---|---|
| **Tujuan** | Melihat barang mana yang laku dan barang mana yang dibeli. |
| **Grain** | 1 baris = 1 **varian** (produk × ukuran × warna), **319 baris**. Tiga tabel OLTP digabung menjadi satu tabel datar. |
| **Kolom** | `produk_key`, `id_varian`, `id_produk`, `kategori`, `nama_produk`, `ukuran`, `warna` |
| **Hierarki** | Kategori → Produk → Varian |
| **Membentuk fakta** | F1, F2 (conformed) |
| **Visual** | V4 pilihan kategori (drill-down) di V5, V5 top 10 produk (+ sell-through dari F2), V6 heatmap ukuran × warna, V10 (produk promo) |
| **Tidak disimpan** | harga jual (fakta memakai harga transaksi) dan stok (data real-time di OLTP) |
| **Kenapa kategori tidak dipisah** | Kategori adalah sifat barang. Memisahkannya hanya menambah join tanpa informasi baru (bentuk snowflake). |

### 3.3 `dim_promo`: promo apa?

| | |
|---|---|
| **Tujuan** | Menilai promo mana yang efektif. |
| **Grain** | 1 baris = 1 promo, ditambah **baris 0 "Tanpa promo"** supaya FK fakta tidak pernah kosong. **11 baris.** |
| **Kolom** | `promo_key`, `id_promo`, `nama_promo`, `persen_diskon`, `tanggal_mulai`, `tanggal_selesai`, `durasi_hari` |
| **Membentuk fakta** | F1 |
| **Visual** | V10 efektivitas promo (nama sebagai label titik; persen dan durasi di tooltip; tanggal untuk menghitung hari promo) |
| **Kenapa terpisah dari dim_transaksi** | Promo melekat pada **barang**, bukan nota (satu nota bisa berisi barang promo dan non-promo), dan tanggal promonya dipakai menghitung hari promo. |

### 3.4 `dim_transaksi`: dengan cara apa? (junk dimension)

| | |
|---|---|
| **Tujuan** | Melihat lewat kanal apa pelanggan belanja, bagaimana membayar, dan apakah member. |
| **Grain** | 1 baris = 1 kombinasi yang **benar-benar terjadi** di penjualan valid. ETL membentuknya dari `SELECT DISTINCT` kanal × metode × tipe pelanggan dengan urutan tetap (Online dulu, lalu QR, lalu Member), sehingga kombinasi baru otomatis ikut tanpa mengubah desain. Data sekarang: **5 baris.** Aplikasi menjamin online selalu QR (`SaleService`). |
| **Kolom** | `transaksi_key`, `kanal`, `metode_bayar`, `tipe_pelanggan` |
| **Membentuk fakta** | F1 |
| **Visual** | filter kanal, V7 pie kanal → metode, V8 member vs guest (offline) |
| **Kenapa digabung** | Tiga keterangan kecil, masing-masing hanya 2 nilai, tanpa keterangan lain. Digabung, fakta cukup punya 1 FK, dan kombinasi mustahil (Online-Tunai, Online-Guest) otomatis tidak ada. |

| transaksi_key | kanal | metode_bayar | tipe_pelanggan | Nota |
|---|---|---|---|---|
| 1 | Online | QR | Member | 1.496 |
| 2 | Offline | QR | Member | 544 |
| 3 | Offline | QR | Guest | 306 |
| 4 | Offline | Tunai | Member | 693 |
| 5 | Offline | Tunai | Guest | 384 |

Tipe pelanggan: online selalu Member (login dengan akun customer); offline Member jika ada baris `penjualan_member`, selain itu Guest.

### 3.5 `dim_supplier`: dibeli dari siapa?

| | |
|---|---|
| **Tujuan** | Melihat ketergantungan toko pada pemasok. |
| **Grain** | 1 baris = 1 supplier, **6 baris**. |
| **Kolom** | `supplier_key`, `id_supplier`, `nama_supplier`, `kota` |
| **Membentuk fakta** | F2 |
| **Visual** | V11a pembelian per supplier (label: nama · kota) |
| **Kenapa tidak digabung ke dim_produk** | Di OLTP supplier dipilih **per pembelian**, sehingga produk yang sama boleh dibeli dari supplier lain. Kalau digabung ke produk, riwayat pembelian lama ikut "pindah supplier" saat pemasok berganti. |

### 3.6 `dim_jenis_pengeluaran`: biaya apa?

| | |
|---|---|
| **Tujuan** | Melihat biaya toko habis untuk apa, dan memisahkan **biaya tetap** (harus dibayar berapa pun penjualannya) dari **biaya variabel** (bisa dihemat). |
| **Grain** | 1 baris = 1 jenis biaya operasional, **6 baris**. Ini daftar **jenis** pengeluaran, bukan setiap pengeluaran. Setiap pengeluaran adalah baris di F3. |
| **Kolom** | `jenis_pengeluaran_key`, `kode_jenis` (nilai OLTP), `nama_jenis`, `kelompok_biaya` |
| **Membentuk fakta** | F3 |
| **Visual** | V11b donat biaya per jenis, diberi warna tetap/variabel |
| **Kenapa dibuat dimensi** | Punya keterangan sendiri yang dipakai visual (kelompok tetap/variabel), dan membuat fakta biaya terlihat jelas tersambung ke dua pengelompokan: kapan dan biaya apa. |

| key | kode_jenis | nama_jenis | kelompok_biaya | Total (data sekarang) |
|---|---|---|---|---|
| 1 | SEWA | Sewa ruko & gudang | Tetap | Rp54.000.000 |
| 2 | INTERNET | Internet | Tetap | Rp5.400.000 |
| 3 | LISTRIK | Listrik | Variabel | Rp9.384.670 |
| 4 | ONGKIR | Ongkos kirim | Variabel | Rp25.465.974 |
| 5 | PERAWATAN | Perawatan toko | Variabel | Rp4.601.177 |
| 6 | LAINNYA | Lainnya | Variabel | Rp2.710.102 |

`PEMBELIAN_PRODUK` sengaja tidak ada di dimensi ini karena bukan biaya operasional (sudah dicatat F2).

### Disimpan di fakta, bukan dimensi (degenerate)

| Kolom | Fakta | Alasan |
|---|---|---|
| `no_nota`, `no_pembelian`, `no_pengeluaran` | F1, F2, F3 | nomor transaksi tanpa keterangan lain |
| `jam` | F1 | angka 7–23 tanpa keterangan lain |

### Dimensi yang dipertimbangkan dan tidak dibuat

| Calon | Alasan tidak dibuat |
|---|---|
| dim_pelanggan | Tidak ada visual yang butuh data per orang. Member/Guest cukup di dim_transaksi. |
| dim_jam | Jam hanya angka 7–23; cukup kolom di fakta. |
| dim_kategori | Sifat barang; sudah di dim_produk. |
| dim_kanal, dim_metode_bayar | Sudah digabung di dim_transaksi. |
| dim_kasir / dim_akun | Tidak ada visual kinerja kasir atau admin. |
| dim_status | Hanya status valid yang masuk DW. |
| dim_kota pelanggan | Tidak ada visual wilayah. |

---

## 4. Bus matrix

| Fakta \ Dimensi | waktu | produk | promo | transaksi | supplier | jenis pengeluaran |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| **F1 Penjualan** | ✔ | ✔ | ✔ | ✔ | | |
| **F2 Pembelian** | ✔ | ✔ | | | ✔ | |
| **F3 Biaya operasional** | ✔ | | | | | ✔ |

* **dim_waktu** dipakai ketiga fakta: dasar drill-across V2 (arus kas) dan V3 (laba).
* **dim_produk** dipakai F1 dan F2.
* Empat dimensi lain masing-masing milik satu fakta, sesuai kejadiannya.

---

## 5. Pemetaan visual → fakta → dimensi

| Visual | Fakta | Dimensi | Rumus |
|---|---|---|---|
| KPI Omzet | F1 | waktu | Σ omzet |
| KPI Laba kotor + margin | F1 | waktu | Σ laba_kotor; Σ laba_kotor ÷ Σ omzet |
| KPI Laba operasional | F1 + F3 | waktu | Σ laba_kotor − Σ nominal |
| KPI Transaksi | F1 | waktu | COUNT(DISTINCT no_nota) |
| KPI AOV | F1 | waktu | Σ omzet ÷ COUNT(DISTINCT no_nota) |
| KPI Unit | F1 | waktu | Σ qty |
| V1 Tren omzet dan laba | F1 | waktu (tahun → kuartal → bulan) | Σ omzet, Σ laba_kotor |
| V2 Uang masuk vs keluar | F1 + F2 + F3 | waktu (bulan) | masuk Σ omzet; keluar Σ nilai_pembelian + Σ nominal |
| V3 Batang tegak laba rugi (omzet, HPP, laba kotor, biaya, laba operasional) | F1 + F3 | waktu | Σ omzet, Σ hpp, Σ nominal; semua batang dari nol, persen dari omzet |
| V4 Pilihan kategori | F1 | produk | slice kategori untuk V5 (semua produk kategori) dan V6 |
| V5 Top 10 produk | F1 + F2 | produk | Σ omzet, Σ qty, margin; sell-through = Σ qty terjual ÷ Σ qty_beli (masing-masing diringkas per produk dulu) |
| V6 Heatmap ukuran × warna | F1 | produk (slice kategori) | Σ qty |
| V7 Pie kanal → metode | F1 | transaksi | Σ omzet |
| V8 Member vs guest | F1 | transaksi (kanal = Offline) | Σ omzet, AOV |
| V9 Heatmap hari × jam | F1 | waktu (nama_hari) + kolom jam | COUNT(DISTINCT no_nota) |
| V10 Efektivitas promo | F1 | promo, produk, waktu | uplift, margin promo, Σ diskon_promo |
| V11a Pembelian per supplier | F2 | supplier | Σ nilai_pembelian |
| V11b Biaya per jenis | F3 | jenis pengeluaran (warna = kelompok) | Σ nominal |

Rumus V10: uplift = (Σ qty produk promo saat promo ÷ hari promo) ÷ (Σ qty produk yang sama tanpa promo ÷ hari tanpa promo) − 1. Hari promo = irisan tanggal promo dengan dim_waktu; hari tanpa promo = jumlah hari di dim_waktu − total hari semua promo produk itu.

---

## 6. Audit: celah, sumber masalah, solusi

| # | Celah | Sumber masalah | Solusi |
|---|---|---|---|
| C1 | Angka berlipat di V2/V3 | Fakta berbeda grain di-join baris per baris | Drill-across: ringkas per bulan dulu, baru digabung. Di Mondrian memakai virtual cube. |
| C2 | Jumlah transaksi salah | Grain F1 per barang | `COUNT(DISTINCT no_nota)`; measure distinct-count di Mondrian |
| C3 | Margin dijumlah | Margin % tidak aditif | Tidak disimpan; Σ laba_kotor ÷ Σ omzet |
| C4 | Σ omzet ≠ uang masuk | Pembulatan alokasi poin | Sisa pembulatan ke baris terakhir; validasi per nota |
| C5 | Margin promo sedikit di bawah harga promo murni | 124 baris promo di nota yang memakai poin | Didefinisikan sebagai margin yang benar-benar diterima; catatan di V10 |
| C6 | Pembelian terhitung dua kali | `PEMBELIAN_PRODUK` di `pengeluaran` | Tidak dimuat ke F3 dan tidak ada di dim_jenis_pengeluaran |
| C7 | Baris hilang saat join | Barang tanpa promo | Baris 0 "Tanpa promo"; semua FK wajib terisi |
| C8 | Penyebut hari V10 salah | Hari tanpa transaksi tidak ada di fakta | dim_waktu 365 hari tanpa lubang |
| C9 | Promo melewati batas data | PRM001, PRM002 lewat 30 Nov; PRM010 di masa depan | Hari promo = irisan dengan rentang data; promo tanpa irisan tidak ditampilkan |
| C10 | V8 bias kanal | Online selalu member | V8 hanya kanal Offline |
| C11 | Filter kanal ke biaya/pembelian | F2, F3 tidak punya dim_transaksi | Label "semua kanal" pada visual F2/F3 dan KPI Laba operasional |
| C12 | Pesanan berubah status setelah ETL | DIKIRIM → SELESAI | ETL full load |
| C13 | Nama master berganti | Data master diedit | SCD tipe 1 di dimensi; angka fakta memakai harga transaksi |
| C14 | Produk promo tak terjual tak terlihat | F1 hanya mencatat penjualan | Dampak nol di data sekarang |
| C15 | Retur tidak tercatat | OLTP tidak punya retur | Di luar lingkup |
| C16 | Tidak ada analisis per pelanggan | dim_pelanggan tidak dibuat | Disengaja; data tetap ada di OLTP |
| C17 | Kolom tidak terpakai | – | Dibuang: diskon_poin, omzet_kotor, jam_key/dim_jam, pelanggan_key, harga dan stok di dim_produk |
| C18 | Baseline V10 bias untuk produk multi-promo | Hari non-promo hanya dikurangi satu promo | Dikurangi total hari semua promo produk itu |
| C19 | V2 Des 2025 defisit −Rp300 juta | Pembelian stok awal 1 Des 2025 | Bukan kesalahan; anotasi "stok awal toko" |
| C20 | Jenis biaya baru di OLTP tidak punya pasangan di dim | Enum OLTP bertambah | Validasi "semua jenis OLTP ada di dim"; ETL Abort jika ada yang belum terdaftar |
| C21 | Kombinasi transaksi baru (misalnya aplikasi kelak mengizinkan online tunai) tidak punya kode | dim_transaksi ditulis tetap 5 baris | dim_transaksi dibentuk dari kombinasi yang terjadi (`DISTINCT`), bukan ditulis tangan |
| C22 | Data bulan berikutnya tidak punya tanggal di dim_waktu | Rentang tanggal ditulis tetap | Rentang dibentuk dari MIN–MAX tanggal ketiga sumber; penyebut V10 = jumlah hari di dim_waktu, bukan angka 365 |
| C23 | Query gabungan OLTP–DW gagal "Illegal mix of collations" | Database dibuat dengan collation bawaan server (`utf8mb4_0900_ai_ci`), sedangkan OLTP `utf8mb4_unicode_ci` (terjadi di prototipe) | DDL membuat `umkm_dw` dengan `utf8mb4_unicode_ci` secara eksplisit |
| C24 | Kolom tidak dipakai visual: `qty_beli` dan `produk_key` di F2, `akhir_pekan` di dim_waktu | Prinsip "setiap kolom dipakai" tidak terpenuhi | `qty_beli` dan `produk_key` dipakai V5 (sell-through); `akhir_pekan` dibuang |
| C25 | Muat ulang penuh gagal karena FK (TRUNCATE tabel yang dirujuk fakta ditolak MySQL) | Urutan reset | Reset: hapus fakta dulu, baru dimensi; muat dimensi dulu, baru fakta |

---

## 7. Validasi ETL (gagal = Abort)

1. F1: Σ omzet per nota = `nominal_bayar`; nota/baris/unit = OLTP (BERHASIL + SELESAI).
2. F1: `omzet − hpp = laba_kotor`; tidak ada `hpp = 0` atau `omzet < hpp`.
3. F2: Σ nilai_pembelian = Σ pembelian DITERIMA OLTP.
4. F3: Σ nominal dan jumlah baris = pengeluaran non-`PEMBELIAN_PRODUK` OLTP.
5. Semua FK di ketiga fakta punya pasangan di dimensinya.
6. dim_waktu berurutan tanpa lubang dan mencakup semua tanggal di ketiga fakta; setiap kombinasi kanal × metode × tipe pelanggan di penjualan valid punya baris di dim_transaksi; dim_promo = jumlah promo + 1; semua jenis pengeluaran OLTP (selain pembelian) ada di dim_jenis_pengeluaran.
7. Identitas: laba operasional − arus kas = pembelian − HPP.

---

## 8. Hasil uji prototipe (30 Nov 2026)

Keenam dimensi dan ketiga fakta dibangun dengan SQL langsung dari OLTP ke database uji `umkm_dw_uji` (hanya pengujian, boleh dihapus), lalu divalidasi dan setiap visual di-query.

**Isi tabel (9 tabel):** dim_waktu 365 · dim_produk 319 · dim_promo 11 · dim_transaksi 5 · dim_supplier 6 · dim_jenis_pengeluaran 6 · fact_penjualan 6.816 · fact_pembelian 2.496 · fact_biaya_operasional 66.

**Validasi: 15/15 PASS**
* omzet per nota = `nominal_bayar` (0 selisih); nota/baris/unit = 3.423 / 6.816 / 10.227
* omzet − hpp = laba_kotor di setiap baris; tidak ada jual di bawah HPP
* pembelian Rp1.781.839.200; biaya Rp101.561.923 (66 baris)
* 0 FK tanpa pasangan di keenam dimensi; semua jenis biaya OLTP ada di dim_jenis_pengeluaran
* dim_waktu 365 hari tanpa lubang; kelima kombinasi dim_transaksi terpakai
* setiap nota tepat 1 transaksi_key, 1 tanggal, 1 jam; 0 baris promo di luar periodenya
* identitas laba op − kas = pembelian − HPP: Rp387.548.180 = Rp387.548.180

**Semua KPI dan visual berhasil dihitung:** omzet Rp2.320.730.840 · laba kotor Rp926.439.820 (39,9%) · laba operasional Rp824.877.897 · 3.423 transaksi · AOV Rp677.982 · 10.227 unit. Contoh hasil visual: kategori teratas Jaket (V4); jam tersibuk Sabtu 19.00 (V9); uplift promo −35% sampai +35% (rumus C18) (V10); supplier terbesar Urban Garment Wholesale (V11a); biaya tetap Rp4.950.000 per bulan, biaya terbesar sewa Rp54 juta, lalu ongkir Rp25,5 juta (V11b).

**Bukti C1:** join langsung fakta penjualan dengan biaya per tanggal menghasilkan omzet Rp427 juta (salah). Diringkas per bulan dulu, hasilnya benar.

**Kesimpulan:** 6 dimensi cukup membentuk ketiga fakta dengan lengkap; tidak ada dimensi yang kurang atau ganda.

---

## 9. Audit pra-implementasi (30 Nov 2026)

Pengecekan menyeluruh sebelum eksekusi: konsep, data OLTP, dokumen, dan berkas lama di repo.

**Konsep dan data:** ditemukan dan diperbaiki C21–C25 (tabel audit bagian 6).

**Dokumen yang tidak sinkron:** `KEPUTUSAN_DEFINISI_DATA_DW.md` (D8 masih menyebut kunci pelanggan dan baris GUEST di dimensi pelanggan; bagian 3–4 masih menyebut kolom omzet_kotor dan diskon_poin). Sudah disesuaikan dengan desain final.

**Berkas lama yang memakai desain sebelumnya** (masih ada `dim_pelanggan`, `fact_pengeluaran`, belum ada `dim_jenis_pengeluaran`). Semuanya **diganti saat implementasi**, tidak ditambal:

| Berkas | Tindakan |
|---|---|
| `database/migrations/dw/2026_11_25_000001_create_star_schema_umkm_dw.php`, `database/dw/umkm_dw_schema.sql` | DDL baru 6 dim + 3 fakta |
| `database/dw/pentaho/*.ktr`, `job_etl_umkm_dw.kjb` (termasuk `03_dim_pelanggan`, `09_fact_pengeluaran`) | ETL baru: reset, 6 dim, 3 fakta, validasi, job |
| `database/dw/umkm_dw_olap_schema.xml`, `database/dw/mondrian/*`, `database/dw/olap_queries.sql` | Cube Penjualan, Pembelian, Biaya + virtual cube Keuangan; MDX dan SQL padanan baru |
| `database/dw/validasi_etl.sql` | Validasi bagian 7 |
| `app/Http/Controllers/AnalyticsController.php`, `resources/views/admin/analitik/index.blade.php`, `tests/Feature/DataWarehouseDashboardTest.php` | Dashboard KPI 6 + V1–V11 sesuai rancangan |
| Menu admin "Laporan" (`ReportController`, `admin/reports`) | Dihapus (dobel dengan dashboard DW) |
| `database/dump/*.sql` | Diperbarui bersamaan setelah ETL |
| `docs/` lama (DATA_WAREHOUSE_DESIGN, STAR_SCHEMA, ETL_DOCUMENTATION, OLAP_MDX_DOCUMENTATION, DASHBOARD_DOCUMENTATION, VALIDATION_REPORT, FINAL_DESIGN_DECISION, PANDUAN_UAS, SETUP_AND_RUN, README, presentation/*) | Ditulis ulang mengikuti desain final |
| Laporan .docx/.pdf | Tidak disentuh (disampaikan user ke anggota kelompok) |

**Lingkungan:** MySQL 8.0.30 (Laragon) mendukung CTE dan window function yang dipakai ETL; `umkm_dw` sudah ber-collation `utf8mb4_unicode_ci`; aplikasi menjamin online selalu QR; rentang data ketiga sumber 1 Des 2025 – 30 Nov 2026.

**Hasil:** tidak ada masalah tersisa di konsep. Semua temuan sudah punya perbaikan di dokumen ini, dan berkas lama tercatat untuk diganti.

---

## 10. Langkah berikutnya

Urutan implementasi (setiap langkah diuji sebelum lanjut):

1. **Star schema (DDL):** diagram sudah dibuat di folder [`star_schema/`](../star_schema/README.md) (draw.io 4 halaman + PNG/SVG). 6 dimensi + 3 fakta, collation `utf8mb4_unicode_ci`. Bukti: **gambar diagram star schema** (constellation + per fakta) untuk laporan.
2. **ETL Pentaho:** reset → 6 dimensi → 3 fakta → validasi, dalam satu job. Nama langkah di setiap transformasi dibuat jelas supaya tangkapan layar Spoon mudah dijelaskan. Bukti: **tangkapan layar setiap transformasi + preview hasil + Step Metrics job**.
3. **OLAP Mondrian:** cube Penjualan, Pembelian, Biaya + virtual cube Keuangan; MDX roll-up, drill-down, slice, dice, pivot, drill-across. Bukti: **tangkapan layar cube di Schema Workbench + hasil MDX = SQL**.
4. **Dashboard:** KPI 6 + V1–V11; menu Laporan dihapus. Bukti: **tangkapan layar dashboard dan konfigurasi koneksi Laravel ke DW** (`config/database.php` koneksi `dw` + `.env`).
5. **Pengujian:**
   * **Pengujian query DW:** angka dashboard = SQL = MDX untuk setiap KPI/visual.
   * **Uji pembaruan data:** tambah 1 transaksi baru di aplikasi → jalankan ETL → KPI bertambah tepat sebesar transaksi itu, tanpa duplikasi (ada di laporan kating kelompok 6).
   * **Blackbox per role** (customer, kasir, admin), termasuk filter dashboard. Dilengkapi tes otomatis.
6. **Penutup:** dump OLTP + DW bersamaan, dokumen lama ditulis ulang, angka di laporan diperbarui, tautan lampiran (repo GitHub dan dump).

Bagian laporan di luar implementasi DW yang juga ada di laporan kating (dikerjakan pemilik bab masing-masing): kebutuhan fungsional dan non-fungsional, use case diagram, ERD/PDM dan relasi antar entitas, flowchart proses bisnis, screenshot halaman aplikasi, hasil dan pembahasan, kesimpulan dan saran (contoh saran: ETL incremental, menampilkan tingkat pembatalan pesanan), daftar pustaka.
