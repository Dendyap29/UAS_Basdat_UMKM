<?php

namespace App\Http\Controllers;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Dashboard admin. Seluruh KPI dan grafik dibaca dari Data Warehouse (koneksi "dw").
 *
 * - Filter periode berlaku untuk ketiga fakta (lewat dim_waktu).
 * - Filter kanal hanya untuk fakta penjualan; pembelian dan biaya tidak punya kanal.
 * - Gabungan antar-fakta (drill-across) diringkas dulu per fakta, baru disatukan di PHP.
 * - Margin dan rata-rata dihitung dari total, tidak dirata-rata per baris.
 */
class AnalyticsController extends Controller
{
    private const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private const UKURAN = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];

    private ConnectionInterface $dw;

    /** Bulan yang datanya belum sampai akhir bulan, format "tahun-bulan". */
    private array $bulanBerjalan = [];

    public function index(Request $request)
    {
        $data = ['siap' => false, 'pesan' => null];

        try {
            foreach (['dim_waktu', 'dim_produk', 'dim_promo', 'dim_transaksi', 'dim_supplier',
                'dim_jenis_pengeluaran', 'fact_penjualan', 'fact_pembelian', 'fact_biaya_operasional'] as $tabel) {
                if (! Schema::connection('dw')->hasTable($tabel)) {
                    throw new \RuntimeException("Tabel {$tabel} belum ada di Data Warehouse.");
                }
            }

            $this->dw = DB::connection('dw');
            if (! $this->dw->table('fact_penjualan')->exists()) {
                throw new \RuntimeException('Tabel fakta masih kosong.');
            }

            $data = array_merge($data, $this->susun($request), ['siap' => true]);
        } catch (Throwable $e) {
            report($e);
            $data['pesan'] = $e->getMessage();
        }

        return view('admin.dashboard', $data);
    }

    private function susun(Request $request): array
    {
        // dim_waktu dibuat sampai akhir bulan, jadi dipotong di tanggal data terakhir.
        // Bulan yang masih punya tanggal sesudah data terakhir = bulan berjalan (belum lengkap).
        $terakhir = max(array_map(fn ($t) => (int) $this->dw->table($t)->max('tanggal_key'),
            ['fact_penjualan', 'fact_pembelian', 'fact_biaya_operasional']));
        $semuaHari = $this->dw->table('dim_waktu')->orderBy('tanggal_key')->get();
        $this->bulanBerjalan = $semuaHari->filter(fn ($w) => (int) $w->tanggal_key > $terakhir)
            ->map(fn ($w) => $w->tahun.'-'.$w->bulan)->unique()->values()->all();
        $waktu = $semuaHari->filter(fn ($w) => (int) $w->tanggal_key <= $terakhir)->values();
        $filter = $this->bacaFilter($request, $waktu);

        $hari = $this->pilihHari($waktu, $filter);
        $kunci = $hari->pluck('tanggal_key')->map(fn ($k) => (int) $k);
        $awal = (int) $kunci->min();
        $akhir = (int) $kunci->max();
        $kanal = $filter['kanal'];

        $total = $this->ringkasPenjualan($awal, $akhir, $kanal);
        $semuaKanal = $kanal ? $this->ringkasPenjualan($awal, $akhir, null) : $total;
        $biaya = (float) $this->biaya($awal, $akhir)->sum('f.nominal');
        $pembelian = (float) $this->pembelian($awal, $akhir)->sum('f.nilai_pembelian');

        $kpi = [
            'omzet' => $total['omzet'],
            'laba_kotor' => $total['laba'],
            'margin' => $total['omzet'] > 0 ? $total['laba'] / $total['omzet'] : null,
            'laba_operasional' => $semuaKanal['laba'] - $biaya,
            'transaksi' => $total['trx'],
            'aov' => $total['trx'] > 0 ? $total['omzet'] / $total['trx'] : 0,
            'unit' => $total['unit'],
        ];

        $tren = $this->tren($hari, $filter, $awal, $akhir);

        // Kategori yang tidak ada di dim_produk diabaikan.
        $kategoriList = $this->dw->table('dim_produk')->distinct()->orderBy('kategori')->pluck('kategori')->all();
        if (! in_array($filter['kat'], $kategoriList, true)) {
            $filter['kat'] = null;
        }
        $produk = $this->produk($awal, $akhir, $kanal, $filter['kat']);

        return [
            'filter' => $filter,
            'pilihanPeriode' => $this->pilihanPeriode($waktu),
            'labelPeriode' => $this->labelPeriode($hari),
            'dataSampai' => $this->tanggal((string) $this->dw->table('fact_penjualan as f')
                ->join('dim_waktu as w', 'w.tanggal_key', '=', 'f.tanggal_key')->max('w.tanggal')),
            'kpi' => $kpi,
            'banding' => $this->banding($waktu, $filter, $kpi),
            'tren' => $tren,
            'labaRugi' => [
                'omzet' => $semuaKanal['omzet'],
                'hpp' => $semuaKanal['hpp'],
                'laba_kotor' => $semuaKanal['laba'],
                'biaya' => $biaya,
                'laba_operasional' => $semuaKanal['laba'] - $biaya,
            ],
            'arus' => ['masuk' => $semuaKanal['omzet'], 'pembelian' => $pembelian, 'biaya' => $biaya],
            'topProduk' => $produk,
            'kategoriList' => $kategoriList,
            'heatUkuran' => $this->heatUkuranWarna($awal, $akhir, $kanal, $filter['kat']),
            'kanalMetode' => $this->kanalMetode($awal, $akhir, $kanal),
            'memberGuest' => $this->memberGuest($awal, $akhir, $kanal),
            'heatJam' => $this->heatHariJam($awal, $akhir, $kanal),
            'promo' => $this->promo($hari, $awal, $akhir, $kanal),
            'supplier' => $this->supplier($awal, $akhir),
            'jenisBiaya' => $this->jenisBiaya($awal, $akhir),
        ];
    }

    // ------------------------------------------------------------------ filter

    private function bacaFilter(Request $request, Collection $waktu): array
    {
        $tahunAda = $waktu->pluck('tahun')->map(fn ($t) => (int) $t)->unique();
        // Bawaan "semua": KPI selalu sama dengan total OLTP, termasuk saat ada transaksi di bulan baru.
        $periode = (string) $request->query('periode', 'semua');

        if ($periode !== '12bulan'
            && (! preg_match('/^(\d{4})(?:-(Q[1-4]|M(?:0[1-9]|1[0-2])))?$/', $periode, $m) || ! $tahunAda->contains((int) $m[1]))) {
            $periode = 'semua';
        }

        $kanal = $request->query('kanal');
        $kat = trim((string) $request->query('kat', ''));

        return [
            'periode' => $periode,
            'kanal' => in_array($kanal, ['Online', 'Offline'], true) ? $kanal : null,
            'kat' => $kat === '' ? null : $kat,
            'level' => $request->query('level') === 'kuartal' ? 'kuartal' : 'bulan',
        ];
    }

    private function pilihHari(Collection $waktu, array $filter): Collection
    {
        if ($filter['periode'] === 'semua') {
            return $waktu;
        }
        if ($filter['periode'] === '12bulan') {
            $urut = $waktu->map(fn ($w) => $w->tahun * 12 + $w->bulan);
            $batas = $urut->max() - 11;

            return $waktu->filter(fn ($w) => $w->tahun * 12 + $w->bulan >= $batas)->values();
        }

        $tahun = (int) substr($filter['periode'], 0, 4);
        $bagian = substr($filter['periode'], 5);
        $hasil = $waktu->filter(function ($w) use ($tahun, $bagian) {
            if ((int) $w->tahun !== $tahun) {
                return false;
            }
            if (str_starts_with($bagian, 'Q')) {
                return (int) $w->kuartal === (int) substr($bagian, 1);
            }
            if (str_starts_with($bagian, 'M')) {
                return (int) $w->bulan === (int) substr($bagian, 1);
            }

            return true;
        })->values();

        return $hasil->isEmpty() ? $waktu : $hasil;
    }

    /** Daftar pilihan periode, hanya yang benar-benar ada di dim_waktu. */
    private function pilihanPeriode(Collection $waktu): array
    {
        $pilihan = [];
        foreach ($waktu->groupBy('tahun')->sortKeysDesc() as $tahun => $baris) {
            $isi = [(string) $tahun => "Tahun {$tahun}".$this->keteranganBulan($baris, 12)];
            foreach ($baris->pluck('kuartal')->unique()->sort() as $k) {
                $isi["{$tahun}-Q{$k}"] = "Kuartal {$k} {$tahun}".$this->keteranganBulan($baris->where('kuartal', $k), 3);
            }
            foreach ($baris->pluck('bulan')->unique()->sort() as $b) {
                $isi[sprintf('%d-M%02d', $tahun, $b)] = self::BULAN[(int) $b]." {$tahun}".$this->keteranganBulan($baris->where('bulan', $b), 1);
            }
            $pilihan[$tahun] = $isi;
        }

        return $pilihan;
    }

    /** Bulan yang belum penuh, misalnya data baru sampai 9 Des. */
    private function adaBulanBelumPenuh(Collection $hari): bool
    {
        return $hari->contains(fn ($w) => in_array($w->tahun.'-'.$w->bulan, $this->bulanBerjalan, true));
    }

    /** Keterangan di belakang nama periode: "(sampai 9 Des 2026)" atau "(2 bulan)". */
    private function keteranganBulan(Collection $hari, int $harus): string
    {
        if ($this->adaBulanBelumPenuh($hari)) {
            return ' (sampai '.$this->tanggal((string) $hari->last()->tanggal).')';
        }
        $n = $hari->pluck('bulan')->unique()->count();

        return $harus === 12 || $n < $harus ? " ({$n} bulan)" : '';
    }

    private function labelPeriode(Collection $hari): string
    {
        return $this->tanggal((string) $hari->first()->tanggal).' – '.$this->tanggal((string) $hari->last()->tanggal);
    }

    private function tanggal(string $t): string
    {
        $w = strtotime($t);

        return date('j', $w).' '.self::BULAN[(int) date('n', $w)].' '.date('Y', $w);
    }

    /** Perubahan terhadap periode sebelumnya, hanya untuk pilihan bulan atau kuartal. */
    private function banding(Collection $waktu, array $filter, array $kpi): ?array
    {
        if (! preg_match('/^(\d{4})-(Q|M)(\d+)$/', $filter['periode'], $m)) {
            return null;
        }

        [$tahun, $jenis, $nomor] = [(int) $m[1], $m[2], (int) $m[3] - 1];
        if ($nomor === 0) {
            $tahun--;
            $nomor = $jenis === 'Q' ? 4 : 12;
        }

        $kolom = $jenis === 'Q' ? 'kuartal' : 'bulan';
        $hari = $waktu->filter(fn ($w) => (int) $w->tahun === $tahun && (int) $w->{$kolom} === $nomor);
        if ($hari->isEmpty()) {
            return null;
        }

        // Periode yang datanya belum lengkap tidak dibandingkan, supaya tidak terlihat turun/naik palsu.
        $kini = $waktu->filter(fn ($w) => (int) $w->tahun === (int) $m[1] && (int) $w->{$kolom} === (int) $m[3]);
        $harus = $jenis === 'Q' ? 3 : 1;
        foreach ([$kini, $hari] as $bagian) {
            if ($bagian->pluck('bulan')->unique()->count() < $harus || $this->adaBulanBelumPenuh($bagian)) {
                return null;
            }
        }

        $awal = (int) $hari->min('tanggal_key');
        $akhir = (int) $hari->max('tanggal_key');
        $lalu = $this->ringkasPenjualan($awal, $akhir, $filter['kanal']);
        $laluSemua = $filter['kanal'] ? $this->ringkasPenjualan($awal, $akhir, null) : $lalu;
        $sebelumnya = [
            'omzet' => $lalu['omzet'],
            'laba_kotor' => $lalu['laba'],
            'laba_operasional' => $laluSemua['laba'] - (float) $this->biaya($awal, $akhir)->sum('f.nominal'),
            'transaksi' => $lalu['trx'],
            'aov' => $lalu['trx'] > 0 ? $lalu['omzet'] / $lalu['trx'] : 0,
            'unit' => $lalu['unit'],
        ];

        $hasil = [];
        foreach ($sebelumnya as $nama => $nilai) {
            $hasil[$nama] = $nilai > 0 ? ($kpi[$nama] - $nilai) / $nilai : null;
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ sumber fakta

    private function penjualan(int $awal, int $akhir, ?string $kanal): Builder
    {
        $q = $this->dw->table('fact_penjualan as f')->whereBetween('f.tanggal_key', [$awal, $akhir]);

        if ($kanal) {
            $q->whereIn('f.transaksi_key', $this->dw->table('dim_transaksi')->where('kanal', $kanal)->pluck('transaksi_key'));
        }

        return $q;
    }

    private function pembelian(int $awal, int $akhir): Builder
    {
        return $this->dw->table('fact_pembelian as f')->whereBetween('f.tanggal_key', [$awal, $akhir]);
    }

    private function biaya(int $awal, int $akhir): Builder
    {
        return $this->dw->table('fact_biaya_operasional as f')->whereBetween('f.tanggal_key', [$awal, $akhir]);
    }

    private function ringkasPenjualan(int $awal, int $akhir, ?string $kanal): array
    {
        $r = $this->penjualan($awal, $akhir, $kanal)
            ->selectRaw('SUM(f.omzet) omzet, SUM(f.hpp) hpp, SUM(f.laba_kotor) laba, SUM(f.qty) unit, COUNT(DISTINCT f.no_nota) trx')
            ->first();

        return [
            'omzet' => (float) $r->omzet, 'hpp' => (float) $r->hpp, 'laba' => (float) $r->laba,
            'unit' => (int) $r->unit, 'trx' => (int) $r->trx,
        ];
    }

    // ------------------------------------------------------------------ 1. kinerja

    /** Tren omzet, laba, uang masuk dan keluar. Satu bulan dipilih berarti turun ke harian. */
    private function tren(Collection $hari, array $filter, int $awal, int $akhir): array
    {
        $level = str_contains($filter['periode'], '-M') ? 'tanggal' : $filter['level'];

        $ember = [];
        $label = [];
        $bulanAda = [];
        $hariPer = [];
        foreach ($hari as $w) {
            $k = match ($level) {
                'tanggal' => (string) $w->tanggal_key,
                'kuartal' => $w->tahun.'-'.$w->kuartal,
                default => $w->tahun.'-'.str_pad((string) $w->bulan, 2, '0', STR_PAD_LEFT),
            };
            $ember[(int) $w->tanggal_key] = $k;
            $label[$k] = match ($level) {
                'tanggal' => date('j', strtotime((string) $w->tanggal)).' '.self::BULAN[(int) $w->bulan],
                'kuartal' => 'Q'.$w->kuartal.' '.$w->tahun,
                default => self::BULAN[(int) $w->bulan].' '.substr((string) $w->tahun, 2),
            };
            $bulanAda[$k][(int) $w->bulan] = true;
            $hariPer[$k][] = $w;
        }
        if ($level === 'kuartal') {
            foreach ($label as $k => $teks) {
                $n = count($bulanAda[$k]);
                if ($this->adaBulanBelumPenuh(collect($hariPer[$k]))) {
                    $label[$k] = "{$teks} (berjalan)";
                } elseif ($n < 3) {
                    $label[$k] = "{$teks} ({$n} bln)";
                }
            }
        }

        $kosong = array_fill_keys(array_keys($label), 0.0);
        $jumlah = function (Builder $q, string $ekspresi) use ($ember, $kosong): array {
            $hasil = $kosong;
            foreach ($q->select('f.tanggal_key')->selectRaw("{$ekspresi} n")->groupBy('f.tanggal_key')->get() as $r) {
                $hasil[$ember[(int) $r->tanggal_key]] += (float) $r->n;
            }

            return array_values($hasil);
        };

        $jual = fn (?string $k) => $this->penjualan($awal, $akhir, $k);
        $omzet = $jumlah($jual($filter['kanal']), 'SUM(f.omzet)');
        $laba = $jumlah($jual($filter['kanal']), 'SUM(f.laba_kotor)');
        $trx = $jumlah($jual($filter['kanal']), 'COUNT(DISTINCT f.no_nota)');
        $unit = $jumlah($jual($filter['kanal']), 'SUM(f.qty)');
        $masuk = $filter['kanal'] ? $jumlah($jual(null), 'SUM(f.omzet)') : $omzet;
        $labaSemua = $filter['kanal'] ? $jumlah($jual(null), 'SUM(f.laba_kotor)') : $laba;
        $beli = $jumlah($this->pembelian($awal, $akhir), 'SUM(f.nilai_pembelian)');
        $ops = $jumlah($this->biaya($awal, $akhir), 'SUM(f.nominal)');

        return [
            'level' => $level,
            'label' => array_values($label),
            'omzet' => $omzet,
            'laba' => $laba,
            'trx' => array_map('intval', $trx),
            'unit' => array_map('intval', $unit),
            'laba_operasional' => array_map(fn ($a, $b) => $a - $b, $labaSemua, $ops),
            'masuk' => $masuk,
            'keluar' => array_map(fn ($a, $b) => $a + $b, $beli, $ops),
        ];
    }

    // ------------------------------------------------------------------ 2. produk

    private function produk(int $awal, int $akhir, ?string $kanal, ?string $kat): array
    {
        $baris = $this->penjualan($awal, $akhir, $kanal)
            ->join('dim_produk as p', 'p.produk_key', '=', 'f.produk_key')
            ->select('p.kategori', 'p.id_produk', 'p.nama_produk')
            ->selectRaw('SUM(f.omzet) omzet, SUM(f.laba_kotor) laba, SUM(f.qty) unit')
            ->groupBy('p.kategori', 'p.id_produk', 'p.nama_produk')
            ->get();

        // Sell-through memakai penjualan semua kanal karena stok yang dibeli tidak dipisah per kanal.
        $terjual = $this->penjualan($awal, $akhir, null)
            ->join('dim_produk as p', 'p.produk_key', '=', 'f.produk_key')
            ->select('p.id_produk')->selectRaw('SUM(f.qty) unit')->groupBy('p.id_produk')->pluck('unit', 'id_produk');
        $dibeli = $this->pembelian($awal, $akhir)
            ->join('dim_produk as p', 'p.produk_key', '=', 'f.produk_key')
            ->select('p.id_produk')->selectRaw('SUM(f.qty_beli) unit')->groupBy('p.id_produk')->pluck('unit', 'id_produk');

        // Semua kategori: 10 produk teratas. Satu kategori dipilih (drill-down): semua produk kategori itu.
        $top = $baris->when($kat, fn ($c) => $c->where('kategori', $kat), fn ($c) => $c->sortByDesc('omzet')->take(10))
            ->sortByDesc('omzet')->map(fn ($r) => [
            'nama' => $r->nama_produk,
            'kategori' => $r->kategori,
            'unit' => (int) $r->unit,
            'omzet' => (float) $r->omzet,
            'margin' => $r->omzet > 0 ? $r->laba / $r->omzet : null,
            'sell_through' => ($dibeli[$r->id_produk] ?? 0) > 0 ? ($terjual[$r->id_produk] ?? 0) / $dibeli[$r->id_produk] : null,
        ])->values()->all();

        return $top;
    }

    private function heatUkuranWarna(int $awal, int $akhir, ?string $kanal, ?string $kat): array
    {
        $q = $this->penjualan($awal, $akhir, $kanal)->join('dim_produk as p', 'p.produk_key', '=', 'f.produk_key');
        if ($kat) {
            $q->where('p.kategori', $kat);
        }
        $baris = $q->select('p.ukuran', 'p.warna')->selectRaw('SUM(f.qty) unit')->groupBy('p.ukuran', 'p.warna')->get();

        $nilai = [];
        foreach ($baris as $r) {
            $nilai[$r->ukuran][$r->warna] = (int) $r->unit;
        }

        return [
            'ukuran' => $baris->pluck('ukuran')->unique()
                ->sortBy(fn ($u) => ($i = array_search($u, self::UKURAN, true)) === false ? 99 : $i)->values()->all(),
            'warna' => $baris->groupBy('warna')->map->sum('unit')->sortDesc()->keys()->all(),
            'nilai' => $nilai,
            'maks' => (int) ($baris->max('unit') ?? 0),
        ];
    }

    // ------------------------------------------------------------------ 3. pelanggan

    private function kanalMetode(int $awal, int $akhir, ?string $kanal): array
    {
        return $this->penjualan($awal, $akhir, $kanal)
            ->join('dim_transaksi as t', 't.transaksi_key', '=', 'f.transaksi_key')
            ->select('t.kanal', 't.metode_bayar')->selectRaw('SUM(f.omzet) omzet')
            ->groupBy('t.kanal', 't.metode_bayar')->orderByDesc('t.kanal')->orderBy('t.metode_bayar')->get()
            ->map(fn ($r) => ['kanal' => $r->kanal, 'metode' => $r->metode_bayar, 'omzet' => (float) $r->omzet])->all();
    }

    /** Hanya kanal Offline: pembeli online pasti member, jadi tidak adil dibandingkan. */
    private function memberGuest(int $awal, int $akhir, ?string $kanal): array
    {
        if ($kanal === 'Online') {
            return [];
        }

        return $this->penjualan($awal, $akhir, 'Offline')
            ->join('dim_transaksi as t', 't.transaksi_key', '=', 'f.transaksi_key')
            ->select('t.tipe_pelanggan')->selectRaw('SUM(f.omzet) omzet, COUNT(DISTINCT f.no_nota) trx')
            ->groupBy('t.tipe_pelanggan')->orderByDesc('t.tipe_pelanggan')->get()
            ->map(fn ($r) => [
                'tipe' => $r->tipe_pelanggan, 'omzet' => (float) $r->omzet, 'trx' => (int) $r->trx,
                'aov' => $r->trx > 0 ? $r->omzet / $r->trx : 0,
            ])->all();
    }

    private function heatHariJam(int $awal, int $akhir, ?string $kanal): array
    {
        $baris = $this->penjualan($awal, $akhir, $kanal)
            ->join('dim_waktu as w', 'w.tanggal_key', '=', 'f.tanggal_key')
            ->select('w.hari_ke', 'f.jam')->selectRaw('COUNT(DISTINCT f.no_nota) trx')
            ->groupBy('w.hari_ke', 'f.jam')->get();

        $nilai = [];
        foreach ($baris as $r) {
            $nilai[(int) $r->hari_ke][(int) $r->jam] = (int) $r->trx;
        }
        $puncak = $baris->sortByDesc('trx')->first();

        return [
            'hari' => self::HARI,
            'jam' => $baris->isEmpty() ? [] : range((int) $baris->min('jam'), (int) $baris->max('jam')),
            'nilai' => $nilai,
            'maks' => (int) ($baris->max('trx') ?? 0),
            'puncak' => $puncak ? self::HARI[(int) $puncak->hari_ke].' pukul '.$puncak->jam.'.00' : null,
        ];
    }

    // ------------------------------------------------------------------ 4. promo

    /**
     * Uplift = unit per hari saat promo dibanding unit per hari produk yang sama tanpa promo.
     * Hari tanpa promo = jumlah hari periode dikurangi seluruh hari promo produk tersebut.
     */
    private function promo(Collection $hari, int $awal, int $akhir, ?string $kanal): array
    {
        $baris = $this->penjualan($awal, $akhir, $kanal)
            ->join('dim_produk as p', 'p.produk_key', '=', 'f.produk_key')
            ->select('f.promo_key', 'p.id_produk')
            ->selectRaw('SUM(f.qty) unit, SUM(f.omzet) omzet, SUM(f.laba_kotor) laba, SUM(f.diskon_promo) diskon')
            ->groupBy('f.promo_key', 'p.id_produk')->get();

        $promo = $this->dw->table('dim_promo')->where('promo_key', '>', 0)->orderBy('promo_key')->get();
        $lamaPromo = [];
        foreach ($promo as $pr) {
            $lamaPromo[$pr->promo_key] = $hari->filter(fn ($w) => substr((string) $w->tanggal, 0, 10) >= substr((string) $pr->tanggal_mulai, 0, 10)
                && substr((string) $w->tanggal, 0, 10) <= substr((string) $pr->tanggal_selesai, 0, 10))->count();
        }

        $hariPromoProduk = [];
        foreach ($baris->where('promo_key', '>', 0) as $r) {
            $hariPromoProduk[$r->id_produk] = ($hariPromoProduk[$r->id_produk] ?? 0) + ($lamaPromo[$r->promo_key] ?? 0);
        }
        $unitNormal = $baris->where('promo_key', 0)->pluck('unit', 'id_produk');

        $hasil = [];
        foreach ($promo as $pr) {
            $milik = $baris->where('promo_key', $pr->promo_key);
            $lama = $lamaPromo[$pr->promo_key];
            if ($milik->isEmpty() || $lama === 0) {
                continue;
            }

            $dasar = 0.0;
            foreach ($milik as $r) {
                $hariNormal = $hari->count() - ($hariPromoProduk[$r->id_produk] ?? 0);
                $dasar += $hariNormal > 0 ? ($unitNormal[$r->id_produk] ?? 0) / $hariNormal : 0;
            }
            $omzet = (float) $milik->sum('omzet');

            $hasil[] = [
                'nama' => $pr->nama_promo,
                'persen' => (float) $pr->persen_diskon,
                'hari' => $lama,
                'unit' => (int) $milik->sum('unit'),
                'omzet' => $omzet,
                'diskon' => (float) $milik->sum('diskon'),
                'margin' => $omzet > 0 ? $milik->sum('laba') / $omzet : 0,
                'uplift' => $dasar > 0 ? ($milik->sum('unit') / $lama) / $dasar - 1 : null,
            ];
        }

        usort($hasil, fn ($a, $b) => ($b['uplift'] ?? -INF) <=> ($a['uplift'] ?? -INF));

        $normal = $baris->where('promo_key', 0);

        return [
            'daftar' => $hasil,
            'margin_normal' => $normal->sum('omzet') > 0 ? $normal->sum('laba') / $normal->sum('omzet') : null,
        ];
    }

    // ------------------------------------------------------------------ 5. pengeluaran

    private function supplier(int $awal, int $akhir): array
    {
        return $this->pembelian($awal, $akhir)
            ->join('dim_supplier as s', 's.supplier_key', '=', 'f.supplier_key')
            ->select('s.nama_supplier', 's.kota')->selectRaw('SUM(f.nilai_pembelian) nilai')
            ->groupBy('s.supplier_key', 's.nama_supplier', 's.kota')->orderByDesc('nilai')->get()
            ->map(fn ($r) => ['nama' => $r->nama_supplier, 'kota' => $r->kota, 'nilai' => (float) $r->nilai])->all();
    }

    private function jenisBiaya(int $awal, int $akhir): array
    {
        return $this->biaya($awal, $akhir)
            ->join('dim_jenis_pengeluaran as j', 'j.jenis_pengeluaran_key', '=', 'f.jenis_pengeluaran_key')
            ->select('j.nama_jenis', 'j.kelompok_biaya')->selectRaw('SUM(f.nominal) nilai')
            ->groupBy('j.jenis_pengeluaran_key', 'j.nama_jenis', 'j.kelompok_biaya')
            ->orderBy('j.kelompok_biaya')->orderByDesc('nilai')->get()
            ->map(fn ($r) => ['nama' => $r->nama_jenis, 'kelompok' => $r->kelompok_biaya, 'nilai' => (float) $r->nilai])->all();
    }
}
