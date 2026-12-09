<?php

namespace Tests\Feature;

use App\Models\Akun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Tes skema DW (3 fakta, 6 dimensi) dan dashboard admin.
 *
 * ETL dijalankan di Pentaho, jadi untuk tes ini DW diisi data kecil yang nilainya diketahui.
 */
class DataWarehouseDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Akun $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.connections.dw', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('dw');
        Artisan::call('migrate', ['--database' => 'dw', '--path' => 'database/migrations/dw', '--force' => true]);

        DB::table('akun')->insert([
            'id_akun' => 'ADM900', 'nama' => 'Admin Uji', 'username' => 'admin_uji',
            'password_hash' => bcrypt('rahasia-uji'), 'email' => 'admin.uji@forma.test',
            'no_telp' => '080000000000', 'tipe_akun' => 'ADMIN', 'status_akun' => 'AKTIF',
        ]);
        $this->admin = Akun::findOrFail('ADM900');
    }

    public function test_dw_schema_has_exactly_three_facts_and_six_dimensions(): void
    {
        $dw = Schema::connection('dw');
        $tables = collect(DB::connection('dw')->select("SELECT name FROM sqlite_master WHERE type = 'table'"))->pluck('name');

        $this->assertSame(3, $tables->filter(fn ($t) => str_starts_with($t, 'fact_'))->count());
        $this->assertSame(6, $tables->filter(fn ($t) => str_starts_with($t, 'dim_'))->count());
        $this->assertTrue($dw->hasColumns('fact_penjualan', [
            'tanggal_key', 'produk_key', 'promo_key', 'transaksi_key',
            'no_nota', 'jam', 'qty', 'omzet', 'diskon_promo', 'hpp', 'laba_kotor',
        ]));
        $this->assertTrue($dw->hasColumns('fact_pembelian', ['tanggal_key', 'produk_key', 'supplier_key', 'qty_beli', 'nilai_pembelian']));
        $this->assertTrue($dw->hasColumns('fact_biaya_operasional', ['tanggal_key', 'jenis_pengeluaran_key', 'nominal']));
    }

    public function test_etl_is_not_run_from_laravel_and_old_report_pages_are_gone(): void
    {
        $this->assertArrayNotHasKey('dw:sync', Artisan::all());
        $this->assertFalse(Route::has('admin.reports.index'));
        $this->assertFalse(Route::has('admin.analitik'));
    }

    public function test_dashboard_explains_missing_dw_data(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Data Warehouse belum siap')
            ->assertSee('transformasi ETL Pentaho');
    }

    public function test_kpi_comes_from_fact_tables(): void
    {
        $this->loadFixture();

        $kpi = $this->dashboard()->viewData('kpi');

        $this->assertSame(1650000.0, $kpi['omzet']);
        $this->assertSame(750000.0, $kpi['laba_kotor']);
        $this->assertSame(650000.0, $kpi['laba_operasional']);   // 750.000 - biaya 100.000
        $this->assertSame(2, $kpi['transaksi']);                 // nota unik, bukan jumlah baris (3)
        $this->assertSame(825000.0, $kpi['aov']);
        $this->assertSame(5, $kpi['unit']);
    }

    public function test_drill_across_combines_each_fact_separately(): void
    {
        $this->loadFixture();

        $view = $this->dashboard();

        $this->assertSame(['masuk' => 1650000.0, 'pembelian' => 1000000.0, 'biaya' => 100000.0], $view->viewData('arus'));
        $tren = $view->viewData('tren');
        $this->assertSame([1200000.0, 450000.0], $tren['masuk']);
        $this->assertSame([1100000.0, 0.0], $tren['keluar']);
    }

    public function test_channel_filter_applies_to_sales_only(): void
    {
        $this->loadFixture();

        $view = $this->dashboard(['kanal' => 'Online']);

        $this->assertSame(1200000.0, $view->viewData('kpi')['omzet']);
        $this->assertSame(650000.0, $view->viewData('kpi')['laba_operasional']);   // tetap semua kanal
        $this->assertSame([], $view->viewData('memberGuest'));
    }

    public function test_month_filter_drills_down_to_days_and_compares_previous_month(): void
    {
        $this->loadFixture();

        $view = $this->dashboard(['periode' => '2026-M02']);

        $this->assertSame(450000.0, $view->viewData('kpi')['omzet']);
        $this->assertSame('tanggal', $view->viewData('tren')['level']);
        $this->assertEqualsWithDelta(-0.625, $view->viewData('banding')['omzet'], 0.0001);
    }

    public function test_incomplete_quarter_is_labeled_and_not_compared(): void
    {
        $this->loadFixture();   // kuartal 1 2026 di data uji hanya Januari dan Februari

        $view = $this->dashboard(['periode' => '2026-Q1', 'level' => 'kuartal']);

        $this->assertNull($view->viewData('banding'));
        $this->assertSame('Kuartal 1 2026 (2 bulan)', $view->viewData('pilihanPeriode')[2026]['2026-Q1']);

        $tren = $this->dashboard(['level' => 'kuartal'])->viewData('tren');
        $this->assertSame(['Q1 2026 (2 bln)'], $tren['label']);
    }

    public function test_running_month_after_new_transaction_is_labeled_and_not_compared(): void
    {
        $this->loadFixture();   // data terakhir 10 Feb 2026
        // ETL membuat dim_waktu sampai akhir bulan, jadi ada tanggal sesudah data terakhir.
        DB::connection('dw')->table('dim_waktu')->insert([
            'tanggal_key' => 20260228, 'tanggal' => '2026-02-28', 'hari_ke' => 6, 'nama_hari' => 'Sabtu',
            'bulan' => 2, 'nama_bulan' => 'Februari', 'kuartal' => 1, 'tahun' => 2026,
        ]);

        $view = $this->dashboard(['periode' => '2026-M02']);

        $this->assertNull($view->viewData('banding'));
        $this->assertSame('Feb 2026 (sampai 10 Feb 2026)', $view->viewData('pilihanPeriode')[2026]['2026-M02']);
        $this->assertSame('10 Feb 2026 – 10 Feb 2026', $view->viewData('labelPeriode'));   // 28 Feb tidak ikut
        $this->assertSame(['Q1 2026 (berjalan)'], $this->dashboard(['level' => 'kuartal'])->viewData('tren')['label']);
    }

    public function test_product_promo_and_expense_visuals(): void
    {
        $this->loadFixture();

        $view = $this->dashboard();

        $top = collect($view->viewData('topProduk'))->firstWhere('nama', 'Kaos Basic');
        $this->assertSame(3, $top['unit']);
        $this->assertEqualsWithDelta(0.3, $top['sell_through'], 0.0001);       // 3 terjual / 10 dibeli

        $promo = $view->viewData('promo')['daftar'][0];
        $this->assertSame('Promo Uji', $promo['nama']);
        $this->assertSame(1, $promo['hari']);
        $this->assertEqualsWithDelta(0.0, $promo['uplift'], 0.0001);           // 1 unit/hari saat promo = 1 unit/hari tanpa promo

        $this->assertSame('Tetap', $view->viewData('jenisBiaya')[0]['kelompok']);
        $this->assertSame('Supplier Uji', $view->viewData('supplier')[0]['nama']);
    }

    public function test_category_filter_shows_only_that_category_and_ignores_unknown(): void
    {
        $this->loadFixture();

        $semua = $this->dashboard();
        $this->assertSame('semua', $semua->viewData('filter')['periode']);   // bawaan: seluruh data
        $this->assertCount(2, $semua->viewData('topProduk'));                  // Kaos Basic dan Jaket Kerja

        $kaos = $this->dashboard(['kat' => 'Kaos']);
        $this->assertSame(['Kaos'], array_values(array_unique(array_column($kaos->viewData('topProduk'), 'kategori'))));
        $this->assertSame(['M'], $kaos->viewData('heatUkuran')['ukuran']);      // heatmap ikut kategori
        $kaos->assertSee('Produk Kaos');

        $asing = $this->dashboard(['kat' => 'Topi']);
        $this->assertNull($asing->viewData('filter')['kat']);
        $this->assertCount(2, $asing->viewData('topProduk'));
    }

    private function dashboard(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.dashboard', $query))->assertOk()->assertSee('window.FORMA', false)
            ->assertDontSee('@else', false)->assertDontSee('@endif', false);
    }

    private function loadFixture(): void
    {
        $dw = DB::connection('dw');

        $hari = fn (int $key, string $tgl, int $hariKe, string $nama, int $bulan, string $namaBulan) => [
            'tanggal_key' => $key, 'tanggal' => $tgl, 'hari_ke' => $hariKe, 'nama_hari' => $nama,
            'bulan' => $bulan, 'nama_bulan' => $namaBulan, 'kuartal' => 1, 'tahun' => 2026,
        ];
        $dw->table('dim_waktu')->insert([
            $hari(20260105, '2026-01-05', 1, 'Senin', 1, 'Januari'),
            $hari(20260210, '2026-02-10', 2, 'Selasa', 2, 'Februari'),
        ]);
        $dw->table('dim_produk')->insert([
            ['produk_key' => 1, 'id_varian' => 'VAR1', 'id_produk' => 'PRD1', 'kategori' => 'Kaos', 'nama_produk' => 'Kaos Basic', 'ukuran' => 'M', 'warna' => 'hitam'],
            ['produk_key' => 2, 'id_varian' => 'VAR2', 'id_produk' => 'PRD2', 'kategori' => 'Jaket', 'nama_produk' => 'Jaket Kerja', 'ukuran' => 'L', 'warna' => 'olive'],
        ]);
        $dw->table('dim_promo')->insert([
            ['promo_key' => 0, 'id_promo' => '-', 'nama_promo' => 'Tanpa promo', 'persen_diskon' => 0, 'tanggal_mulai' => null, 'tanggal_selesai' => null, 'durasi_hari' => null],
            ['promo_key' => 1, 'id_promo' => 'PRM1', 'nama_promo' => 'Promo Uji', 'persen_diskon' => 10, 'tanggal_mulai' => '2026-02-10', 'tanggal_selesai' => '2026-02-10', 'durasi_hari' => 1],
        ]);
        $dw->table('dim_transaksi')->insert([
            ['transaksi_key' => 1, 'kanal' => 'Online', 'metode_bayar' => 'QR', 'tipe_pelanggan' => 'Member'],
            ['transaksi_key' => 2, 'kanal' => 'Offline', 'metode_bayar' => 'Tunai', 'tipe_pelanggan' => 'Guest'],
        ]);
        $dw->table('dim_supplier')->insert(['supplier_key' => 1, 'id_supplier' => 'SUP1', 'nama_supplier' => 'Supplier Uji', 'kota' => 'Bandung']);
        $dw->table('dim_jenis_pengeluaran')->insert(['jenis_pengeluaran_key' => 1, 'kode_jenis' => 'SEWA', 'nama_jenis' => 'Sewa', 'kelompok_biaya' => 'Tetap']);

        $jual = fn (int $tgl, int $produk, int $promo, int $trx, string $nota, int $qty, int $omzet, int $diskon, int $hpp) => [
            'tanggal_key' => $tgl, 'produk_key' => $produk, 'promo_key' => $promo, 'transaksi_key' => $trx,
            'no_nota' => $nota, 'jam' => 19, 'qty' => $qty, 'omzet' => $omzet, 'diskon_promo' => $diskon,
            'hpp' => $hpp, 'laba_kotor' => $omzet - $hpp,
        ];
        // Nota N1: 2 baris, online, Januari. Nota N2: 1 baris, guest offline dengan promo, Februari.
        $dw->table('fact_penjualan')->insert([
            $jual(20260105, 1, 0, 1, 'N1', 3, 900000, 0, 450000),
            $jual(20260105, 2, 0, 1, 'N1', 1, 300000, 0, 150000),
            $jual(20260210, 2, 1, 2, 'N2', 1, 450000, 50000, 300000),
        ]);
        $dw->table('fact_pembelian')->insert([
            ['tanggal_key' => 20260105, 'produk_key' => 1, 'supplier_key' => 1, 'no_pembelian' => 'B1', 'qty_beli' => 10, 'nilai_pembelian' => 600000],
            ['tanggal_key' => 20260105, 'produk_key' => 2, 'supplier_key' => 1, 'no_pembelian' => 'B2', 'qty_beli' => 2, 'nilai_pembelian' => 400000],
        ]);
        $dw->table('fact_biaya_operasional')->insert(['tanggal_key' => 20260105, 'jenis_pengeluaran_key' => 1, 'no_pengeluaran' => 'E1', 'nominal' => 100000]);
    }
}
