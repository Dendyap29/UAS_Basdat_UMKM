<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HPP rata-rata tertimbang bergerak (moving average).
 *
 * - varian_produk.hpp_rata    : harga pokok rata-rata stok yang ada sekarang,
 *                               diperbarui setiap pembelian DITERIMA.
 * - detail_penjualan.hpp_satuan: salinan hpp_rata saat barang keluar (snapshot),
 *                               sehingga laba setiap transaksi tidak berubah
 *                               walaupun harga beli berikutnya naik/turun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('varian_produk', function (Blueprint $table) {
            $table->decimal('hpp_rata', 12, 2)->default(0)->after('stok_minimum');
        });

        Schema::table('detail_penjualan', function (Blueprint $table) {
            $table->decimal('hpp_satuan', 12, 2)->default(0)->after('harga_satuan');
        });
    }

    public function down(): void
    {
        Schema::table('detail_penjualan', function (Blueprint $table) {
            $table->dropColumn('hpp_satuan');
        });

        Schema::table('varian_produk', function (Blueprint $table) {
            $table->dropColumn('hpp_rata');
        });
    }
};
