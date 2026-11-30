<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Services\SaleService;
use Carbon\Carbon;
use Database\Seeders\PrototypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HPP rata-rata tertimbang bergerak + aturan promo (docs/KEPUTUSAN_DEFINISI_DATA_DW.md D3, D4).
 */
class HppAndPromoRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse(PrototypeSeeder::DATA_END)->addHours(12));
        $this->seed(PrototypeSeeder::class);
    }

    public function test_receiving_purchase_updates_moving_average_hpp(): void
    {
        $variant = DB::table('varian_produk')->where('stok', '>', 0)->first();
        $oldStock = (int) $variant->stok;
        $oldHpp = (float) $variant->hpp_rata;

        DB::table('pembelian_produk')->insert([
            'id_pembelian' => 'PB9998',
            'id_supplier' => 'SUP001',
            'id_akun' => 'ADM021',
            'tanggal_pembelian' => now(),
            'status_pembelian' => 'DIPESAN',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('detail_pembelian')->insert([
            'id_detail_pembelian' => 'DPB99998',
            'id_pembelian' => 'PB9998',
            'id_varian' => $variant->id_varian,
            'jumlah' => 10,
            'harga_satuan' => 90000,
        ]);

        $this->actingAs(Akun::findOrFail('ADM021'))
            ->patch(route('admin.purchases.receive', 'PB9998'))
            ->assertSessionHasNoErrors();

        $expected = round(($oldStock * $oldHpp + 10 * 90000) / ($oldStock + 10), 2);

        $this->assertEqualsWithDelta(
            $expected,
            (float) DB::table('varian_produk')->where('id_varian', $variant->id_varian)->value('hpp_rata'),
            0.01
        );
    }

    public function test_offline_sale_snapshots_current_hpp(): void
    {
        $variant = DB::table('varian_produk')->where('stok', '>', 0)->first();

        $saleId = app(SaleService::class)->checkoutOffline(
            'KSR001',
            [$variant->id_varian => 1],
            null,
            'TUNAI',
            999999
        );

        $this->assertEqualsWithDelta(
            (float) $variant->hpp_rata,
            (float) DB::table('detail_penjualan')->where('id_penjualan', $saleId)->value('hpp_satuan'),
            0.01
        );
        $this->assertGreaterThan(0, (float) $variant->hpp_rata);
    }

    public function test_online_sale_gets_hpp_when_paid(): void
    {
        $saleId = app(SaleService::class)->createOnlinePending('CUST123', ['VAR0001' => 1], 'Surabaya', 0);

        $this->assertSame(0.0, (float) DB::table('detail_penjualan')->where('id_penjualan', $saleId)->value('hpp_satuan'));

        app(SaleService::class)->payOnline($saleId, 'CUST123');

        $this->assertEqualsWithDelta(
            (float) DB::table('varian_produk')->where('id_varian', 'VAR0001')->value('hpp_rata'),
            (float) DB::table('detail_penjualan')->where('id_penjualan', $saleId)->value('hpp_satuan'),
            0.01
        );
    }

    public function test_promo_discount_above_fifty_percent_is_rejected(): void
    {
        $this->actingAs(Akun::findOrFail('ADM021'))
            ->post(route('admin.promos.store'), [
                'nama_promo' => 'Cuci Gudang',
                'persen_diskon' => 60,
                'tanggal_mulai' => '2027-01-10',
                'tanggal_selesai' => '2027-01-15',
                'produk' => ['PRD011'],
            ])
            ->assertSessionHasErrors('persen_diskon');

        $this->assertDatabaseMissing('promo', ['nama_promo' => 'Cuci Gudang']);
    }

    public function test_promo_price_below_hpp_plus_margin_is_rejected(): void
    {
        // HPP seeder 55-63% harga jual: diskon 45% membuat harga promo 55% < HPP x 1,10
        $this->actingAs(Akun::findOrFail('ADM021'))
            ->post(route('admin.promos.store'), [
                'nama_promo' => 'Promo Rugi',
                'persen_diskon' => 45,
                'tanggal_mulai' => '2027-01-10',
                'tanggal_selesai' => '2027-01-15',
                'produk' => ['PRD011'],
            ])
            ->assertSessionHasErrors('persen_diskon');

        $this->assertDatabaseMissing('promo', ['nama_promo' => 'Promo Rugi']);
    }

    public function test_product_cannot_join_two_overlapping_promos(): void
    {
        // PRD001 sudah ikut PRM001 (10 Nov - 31 Des 2026)
        $this->actingAs(Akun::findOrFail('ADM021'))
            ->post(route('admin.promos.store'), [
                'nama_promo' => 'Promo Bentrok',
                'persen_diskon' => 10,
                'tanggal_mulai' => '2026-12-20',
                'tanggal_selesai' => '2026-12-27',
                'produk' => ['PRD001'],
            ])
            ->assertSessionHasErrors('produk');

        $this->assertDatabaseMissing('promo', ['nama_promo' => 'Promo Bentrok']);
    }

    public function test_valid_promo_is_saved_and_can_be_updated_without_clashing_with_itself(): void
    {
        $admin = Akun::findOrFail('ADM021');

        $this->actingAs($admin)
            ->post(route('admin.promos.store'), [
                'nama_promo' => 'Promo Wajar',
                'persen_diskon' => 15,
                'tanggal_mulai' => '2027-01-10',
                'tanggal_selesai' => '2027-01-15',
                'produk' => ['PRD011'],
            ])
            ->assertSessionHasNoErrors();

        $id = DB::table('promo')->where('nama_promo', 'Promo Wajar')->value('id_promo');

        $this->actingAs($admin)
            ->put(route('admin.promos.update', $id), [
                'nama_promo' => 'Promo Wajar',
                'persen_diskon' => 20,
                'tanggal_mulai' => '2027-01-10',
                'tanggal_selesai' => '2027-01-16',
                'produk' => ['PRD011'],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('promo', ['id_promo' => $id, 'persen_diskon' => 20]);
    }
}
