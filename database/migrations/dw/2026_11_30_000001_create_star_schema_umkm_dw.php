<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Star schema Data Warehouse FORMA (umkm_dw): 6 dimensi + 3 fakta.
 * Rancangan: docs/KONSEP_STAR_SCHEMA_DW.md, diagram: star_schema/.
 *
 * Migrasi ini hanya membuat struktur tabel. Isinya dimuat oleh job Pentaho
 * database/dw/pentaho/job_etl_umkm_dw.kjb (dimensi dulu, baru fakta).
 * DDL SQL yang setara: database/dw/umkm_dw_schema.sql (dipakai langkah pertama job).
 *
 * Jalankan: php artisan migrate:fresh --database=dw --path=database/migrations/dw
 */
return new class extends Migration
{
    public function up(): void
    {
        $dw = Schema::connection('dw');

        // ---------------- Dimensi ----------------

        // Kapan? Dipakai ketiga fakta. Kunci YYYYMMDD, semua tanggal tanpa lubang.
        $dw->create('dim_waktu', function (Blueprint $t) {
            $t->unsignedInteger('tanggal_key')->primary();
            $t->date('tanggal')->unique();
            $t->unsignedTinyInteger('hari_ke');      // 1 = Senin ... 7 = Minggu
            $t->string('nama_hari', 10);
            $t->unsignedTinyInteger('bulan');
            $t->string('nama_bulan', 10);
            $t->unsignedTinyInteger('kuartal');
            $t->unsignedSmallInteger('tahun');
            $t->index(['tahun', 'bulan']);
        });

        // Barang apa? 1 baris = 1 varian. Dipakai fakta penjualan dan pembelian.
        $dw->create('dim_produk', function (Blueprint $t) {
            $t->increments('produk_key');
            $t->string('id_varian', 20)->unique();
            $t->string('id_produk', 20);
            $t->string('kategori', 50);
            $t->string('nama_produk', 100);
            $t->string('ukuran', 10);
            $t->string('warna', 30);
        });

        // Promo apa? Baris 0 = "Tanpa promo" supaya FK fakta tidak pernah kosong.
        $dw->create('dim_promo', function (Blueprint $t) {
            $t->unsignedInteger('promo_key')->primary();
            $t->string('id_promo', 20)->unique();
            $t->string('nama_promo', 100);
            $t->decimal('persen_diskon', 5, 2);
            $t->date('tanggal_mulai')->nullable();
            $t->date('tanggal_selesai')->nullable();
            $t->unsignedInteger('durasi_hari')->nullable();
        });

        // Dengan cara apa? Junk dimension: kombinasi kanal x metode bayar x tipe pelanggan.
        $dw->create('dim_transaksi', function (Blueprint $t) {
            $t->unsignedTinyInteger('transaksi_key')->primary();
            $t->string('kanal', 10);
            $t->string('metode_bayar', 10);
            $t->string('tipe_pelanggan', 10);
            $t->unique(['kanal', 'metode_bayar', 'tipe_pelanggan']);
        });

        // Dibeli dari siapa?
        $dw->create('dim_supplier', function (Blueprint $t) {
            $t->increments('supplier_key');
            $t->string('id_supplier', 20)->unique();
            $t->string('nama_supplier', 100);
            $t->string('kota', 50);
        });

        // Biaya apa? 6 jenis biaya operasional (tanpa PEMBELIAN_PRODUK).
        $dw->create('dim_jenis_pengeluaran', function (Blueprint $t) {
            $t->unsignedTinyInteger('jenis_pengeluaran_key')->primary();
            $t->string('kode_jenis', 20)->unique();
            $t->string('nama_jenis', 50);
            $t->string('kelompok_biaya', 10);        // Tetap / Variabel
        });

        // ---------------- Fakta ----------------

        // 1 baris = 1 barang pada 1 nota valid (BERHASIL + SELESAI).
        $dw->create('fact_penjualan', function (Blueprint $t) {
            $t->bigIncrements('penjualan_key');
            $t->unsignedInteger('tanggal_key');
            $t->unsignedInteger('produk_key');
            $t->unsignedInteger('promo_key');
            $t->unsignedTinyInteger('transaksi_key');
            $t->string('no_nota', 20);               // degenerate: id_penjualan
            $t->unsignedTinyInteger('jam');          // degenerate: jam transaksi
            $t->unsignedInteger('qty');
            $t->decimal('omzet', 15, 2);
            $t->decimal('diskon_promo', 15, 2);
            $t->decimal('hpp', 15, 2);
            $t->decimal('laba_kotor', 15, 2);

            $t->foreign('tanggal_key')->references('tanggal_key')->on('dim_waktu');
            $t->foreign('produk_key')->references('produk_key')->on('dim_produk');
            $t->foreign('promo_key')->references('promo_key')->on('dim_promo');
            $t->foreign('transaksi_key')->references('transaksi_key')->on('dim_transaksi');
            $t->index('no_nota');
        });

        // 1 baris = 1 barang pada 1 pembelian DITERIMA (tanggal = tanggal diterima).
        $dw->create('fact_pembelian', function (Blueprint $t) {
            $t->bigIncrements('pembelian_key');
            $t->unsignedInteger('tanggal_key');
            $t->unsignedInteger('produk_key');
            $t->unsignedInteger('supplier_key');
            $t->string('no_pembelian', 20);          // degenerate: id_pembelian
            $t->unsignedInteger('qty_beli');
            $t->decimal('nilai_pembelian', 15, 2);

            $t->foreign('tanggal_key')->references('tanggal_key')->on('dim_waktu');
            $t->foreign('produk_key')->references('produk_key')->on('dim_produk');
            $t->foreign('supplier_key')->references('supplier_key')->on('dim_supplier');
        });

        // 1 baris = 1 tagihan biaya operasional.
        $dw->create('fact_biaya_operasional', function (Blueprint $t) {
            $t->bigIncrements('biaya_key');
            $t->unsignedInteger('tanggal_key');
            $t->unsignedTinyInteger('jenis_pengeluaran_key');
            $t->string('no_pengeluaran', 20);        // degenerate: id_pengeluaran
            $t->decimal('nominal', 15, 2);

            $t->foreign('tanggal_key')->references('tanggal_key')->on('dim_waktu');
            $t->foreign('jenis_pengeluaran_key')->references('jenis_pengeluaran_key')->on('dim_jenis_pengeluaran');
        });
    }

    public function down(): void
    {
        $dw = Schema::connection('dw');

        foreach (['fact_penjualan', 'fact_pembelian', 'fact_biaya_operasional',
            'dim_waktu', 'dim_produk', 'dim_promo', 'dim_transaksi', 'dim_supplier',
            'dim_jenis_pengeluaran'] as $table) {
            $dw->dropIfExists($table);
        }
    }
};
