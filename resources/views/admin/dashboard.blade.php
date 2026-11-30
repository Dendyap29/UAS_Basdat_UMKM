@extends('layouts.admin')

@section('title', 'Dashboard Admin')

@section('content')
@php
    $rp = fn ($v) => ($v < 0 ? '-' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.');
    $angka = fn ($v) => number_format((float) $v, 0, ',', '.');
    $persen = fn ($v, $d = 1) => $v === null ? '–' : number_format($v * 100, $d, ',', '.').'%';
    $juta = fn ($v) => ($v < 0 ? '-' : '').'Rp'.number_format(abs($v) / 1000000, 1, ',', '.').' jt';
    $url = fn (array $ubah, string $anchor = '') => request()->fullUrlWithQuery($ubah).$anchor;
@endphp
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">

<div class="db">

<div class="db-head">
    <div>
        <h1>Dashboard</h1>
        @if($siap)
            <p class="muted">{{ $labelPeriode }} · {{ $filter['kanal'] ?? 'Semua kanal' }} · data penjualan sampai {{ $dataSampai }}</p>
        @endif
    </div>
</div>

@if(!$siap)
    <div class="card">
        <h3>Data Warehouse belum siap</h3>
        <p class="muted">{{ $pesan }}</p>
        <p class="muted">Jalankan job Pentaho <code>ETL/job_etl_umkm_dw.kjb</code>, lalu muat ulang halaman ini.</p>
    </div>
@else
    <div class="db-toolbar">
        <form method="GET" class="db-filter">
            <label>Periode
                <select name="periode" onchange="this.form.submit()">
                    <option value="12bulan">12 bulan terakhir</option>
                    @foreach($pilihanPeriode as $tahun => $isi)
                        <optgroup label="{{ $tahun }}">
                            @foreach($isi as $nilai => $teks)
                                <option value="{{ $nilai }}" @selected($filter['periode'] === (string) $nilai)>{{ $teks }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label>Kanal
                <select name="kanal" onchange="this.form.submit()">
                    <option value="">Semua kanal</option>
                    @foreach(['Online', 'Offline'] as $k)
                        <option value="{{ $k }}" @selected($filter['kanal'] === $k)>{{ $k }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button class="btn sm">Terapkan</button></noscript>
            <a class="btn sm light" href="{{ route('admin.dashboard') }}">Reset</a>
        </form>
        <nav class="db-nav">
            <a href="#kinerja">1. Kinerja</a>
            <a href="#produk">2. Produk</a>
            <a href="#pelanggan">3. Pelanggan</a>
            <a href="#promo">4. Promo</a>
            <a href="#pengeluaran">5. Pengeluaran</a>
            <a href="#tindakan">6. Stok</a>
        </nav>
    </div>

    {{-- Ringkasan --}}
    <div class="db-kpi">
        @foreach([
            'omzet' => ['Omzet', $rp($kpi['omzet']), 'Uang diterima dari pesanan selesai'],
            'laba_kotor' => ['Laba kotor', $rp($kpi['laba_kotor']), 'Margin '.$persen($kpi['margin'])],
            'laba_operasional' => ['Laba operasional', $rp($kpi['laba_operasional']), 'Laba kotor − biaya'.($filter['kanal'] ? ' (semua kanal)' : '')],
            'transaksi' => ['Transaksi', $angka($kpi['transaksi']), 'Jumlah nota'],
            'aov' => ['Rata-rata per transaksi', $rp($kpi['aov']), 'Omzet ÷ transaksi'],
            'unit' => ['Unit terjual', $angka($kpi['unit']), 'Potong pakaian'],
        ] as $nama => [$judul, $nilai, $ket])
            <div class="card db-stat">
                <span>{{ $judul }}</span>
                <strong>{{ $nilai }}</strong>
                <small>{{ $ket }}</small>
                @if($banding && $banding[$nama] !== null)
                    <small class="{{ $banding[$nama] >= 0 ? 'naik' : 'turun' }}">
                        {{ $banding[$nama] >= 0 ? '▲' : '▼' }} {{ $persen(abs($banding[$nama])) }} dari periode sebelumnya
                    </small>
                @endif
            </div>
        @endforeach
    </div>

    {{-- 1. Kinerja --}}
    <section id="kinerja">
        <h2><b>1</b> Apakah usaha tumbuh dan menghasilkan uang?</h2>

        <div class="card">
            <div class="db-card-head">
                <h3>Tren omzet dan laba kotor</h3>
                @if($tren['level'] !== 'tanggal')
                    <div class="db-toggle">
                        <a class="{{ $tren['level'] === 'bulan' ? 'on' : '' }}" href="{{ $url(['level' => 'bulan'], '#kinerja') }}">Bulanan</a>
                        <a class="{{ $tren['level'] === 'kuartal' ? 'on' : '' }}" href="{{ $url(['level' => 'kuartal'], '#kinerja') }}">Kuartalan</a>
                    </div>
                @endif
            </div>
            @php $iMaks = $tren['omzet'] ? array_search(max($tren['omzet']), $tren['omzet']) : 0; @endphp
            <p class="db-insight">Omzet tertinggi pada {{ $tren['label'][$iMaks] }}: {{ $rp($tren['omzet'][$iMaks]) }}.</p>
            <div class="chart" id="cTren"></div>
        </div>

        <div class="db-grid">
            <div class="card">
                <h3>Dari omzet ke laba operasional</h3>
                <p class="db-insight">Dari tiap Rp100 omzet, tersisa Rp{{ $waterfall['omzet'] > 0 ? round($waterfall['laba_operasional'] / $waterfall['omzet'] * 100) : 0 }} sebagai laba operasional.@if($filter['kanal']) <em>Semua kanal.</em>@endif</p>
                <div class="chart" id="cWaterfall"></div>
            </div>
            <div class="card">
                <h3>Uang masuk dan keluar</h3>
                @php $sisa = $arus['masuk'] - $arus['pembelian'] - $arus['biaya']; @endphp
                <p class="db-insight">Masuk {{ $juta($arus['masuk']) }}, keluar {{ $juta($arus['pembelian'] + $arus['biaya']) }} (selisih {{ $juta($sisa) }}). Keluar = pembelian barang + biaya.@if($filter['kanal']) <em>Semua kanal.</em>@endif</p>
                <div class="chart" id="cArus"></div>
                @if($tren['keluar'] && $tren['keluar'][0] > $tren['masuk'][0] && str_starts_with($tren['label'][0], 'Des 25'))
                    <p class="db-note">Des 2025 defisit karena pembelian stok awal toko.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- 2. Produk --}}
    <section id="produk">
        <h2><b>2</b> Apa yang laku?</h2>

        <div class="card">
            <h3>Kategori dan produk</h3>
            @if($treemap)
                <p class="db-insight">{{ $treemap[0]['nama'] }} penyumbang omzet terbesar ({{ $rp($treemap[0]['omzet']) }}). Klik kotak kategori untuk melihat ukuran dan warnanya.</p>
            @else
                <p class="db-insight">Tidak ada penjualan pada pilihan ini.</p>
            @endif
            <div class="chart tall" id="cTreemap"></div>
        </div>

        <div class="db-grid wide-left">
            <div class="card">
                <h3>10 produk dengan omzet terbesar</h3>
                <p class="db-insight">Sell-through = unit terjual ÷ unit dibeli pada periode yang sama (semua kanal). Di atas 100% berarti menjual stok lama.</p>
                <div class="table-wrap">
                    <table class="db-table">
                        <tr><th>Produk</th><th class="n">Unit</th><th class="n">Omzet</th><th class="n">Margin</th><th class="n">Sell-through</th></tr>
                        @foreach($topProduk as $p)
                            <tr>
                                <td>{{ $p['nama'] }}<small>{{ $p['kategori'] }}</small></td>
                                <td class="n">{{ $angka($p['unit']) }}</td>
                                <td class="n">{{ $rp($p['omzet']) }}</td>
                                <td class="n">{{ $persen($p['margin']) }}</td>
                                <td class="n">{{ $persen($p['sell_through'], 0) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>
            <div class="card" id="ukuran">
                <div class="db-card-head">
                    <h3>Unit terjual: ukuran × warna</h3>
                    <form method="GET" action="{{ route('admin.dashboard') }}#ukuran">
                        @foreach(['periode' => $filter['periode'], 'kanal' => $filter['kanal']] as $nama => $isi)
                            @if($isi)<input type="hidden" name="{{ $nama }}" value="{{ $isi }}">@endif
                        @endforeach
                        <select name="kat" onchange="this.form.submit()">
                            <option value="">Semua kategori</option>
                            @foreach($kategoriList as $k)
                                <option value="{{ $k }}" @selected($filter['kat'] === $k)>{{ $k }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <p class="db-insight">Makin gelap makin laris. Dasar untuk memilih ukuran dan warna saat restok.</p>
                <div class="table-wrap">
                    <table class="db-heat">
                        <tr><th></th>@foreach($heatUkuran['warna'] as $w)<th>{{ ucfirst($w) }}</th>@endforeach</tr>
                        @foreach($heatUkuran['ukuran'] as $u)
                            <tr>
                                <th>{{ $u }}</th>
                                @foreach($heatUkuran['warna'] as $w)
                                    @php $v = $heatUkuran['nilai'][$u][$w] ?? 0; $a = $heatUkuran['maks'] ? $v / $heatUkuran['maks'] : 0; @endphp
                                    <td style="background:rgba(42,120,214,{{ round($a * 0.9, 3) }});color:{{ $a > 0.5 ? '#fff' : '#1d1d1b' }}">{{ $angka($v) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>
        </div>
    </section>

    {{-- 3. Pelanggan --}}
    <section id="pelanggan">
        <h2><b>3</b> Siapa yang membeli, lewat mana, dan kapan?</h2>

        <div class="db-grid">
            <div class="card">
                <h3>Omzet per kanal dan metode bayar</h3>
                <p class="db-insight">Lingkar dalam = kanal, lingkar luar = metode bayar.</p>
                <div class="chart" id="cKanal"></div>
            </div>
            <div class="card">
                <h3>Member dan guest di toko (offline)</h3>
                @if($memberGuest)
                    <p class="db-insight">
                        Rata-rata per transaksi:
                        @foreach($memberGuest as $m){{ $m['tipe'] }} {{ $rp($m['aov']) }}{{ $loop->last ? '.' : ', ' }}@endforeach
                    </p>
                    <div class="chart" id="cMember"></div>
                @else
                    <p class="db-insight">Pembeli online selalu member, jadi perbandingan ini hanya untuk kanal offline.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <h3>Jumlah transaksi: hari × jam</h3>
            <p class="db-insight">
                @if($heatJam['puncak'])
                    Paling ramai {{ $heatJam['puncak'] }} ({{ $angka($heatJam['maks']) }} transaksi).
                    {{ $filter['kanal'] === 'Online' ? '' : 'Dasar untuk jadwal kasir.' }}
                @else
                    Tidak ada transaksi pada pilihan ini.
                @endif
            </p>
            <div class="table-wrap">
                <table class="db-heat">
                    <tr><th></th>@foreach($heatJam['jam'] as $j)<th>{{ $j }}</th>@endforeach</tr>
                    @foreach($heatJam['hari'] as $no => $namaHari)
                        <tr>
                            <th>{{ $namaHari }}</th>
                            @foreach($heatJam['jam'] as $j)
                                @php $v = $heatJam['nilai'][$no][$j] ?? 0; $a = $heatJam['maks'] ? $v / $heatJam['maks'] : 0; @endphp
                                <td title="{{ $namaHari }} {{ $j }}.00: {{ $v }} transaksi" style="background:rgba(42,120,214,{{ round($a * 0.9, 3) }});color:{{ $a > 0.5 ? '#fff' : '#1d1d1b' }}">{{ $v }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </section>

    {{-- 4. Promo --}}
    <section id="promo">
        <h2><b>4</b> Apakah promo berhasil?</h2>

        <div class="card">
            <h3>Efek promo terhadap penjualan dan margin</h3>
            @if($promo['daftar'])
                @php $positif = collect($promo['daftar'])->filter(fn ($p) => $p['uplift'] > 0)->count(); @endphp
                <p class="db-insight">
                    {{ $positif }} dari {{ count($promo['daftar']) }} promo menaikkan penjualan harian.
                    Margin tanpa promo {{ $persen($promo['margin_normal']) }}. Ukuran lingkaran = total diskon yang diberikan.
                </p>
                <div class="db-grid wide-right">
                    <div class="chart tall" id="cPromo"></div>
                    <div class="table-wrap">
                        <table class="db-table">
                            <tr><th>No</th><th>Promo</th><th class="n">Hari</th><th class="n">Uplift</th><th class="n">Margin</th><th class="n">Diskon diberikan</th></tr>
                            @foreach($promo['daftar'] as $p)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $p['nama'] }}<small>Diskon {{ $angka($p['persen']) }}%</small></td>
                                    <td class="n">{{ $p['hari'] }}</td>
                                    <td class="n {{ $p['uplift'] === null ? '' : ($p['uplift'] >= 0 ? 'naik' : 'turun') }}">{{ $p['uplift'] === null ? '–' : ($p['uplift'] >= 0 ? '+' : '').$persen($p['uplift'], 0) }}</td>
                                    <td class="n">{{ $persen($p['margin']) }}</td>
                                    <td class="n">{{ $rp($p['diskon']) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
                <p class="db-note">Uplift = unit per hari saat promo ÷ unit per hari produk yang sama tanpa promo, dikurangi 100%.</p>
            @else
                <p class="db-insight">Tidak ada promo yang berjalan pada pilihan ini.</p>
            @endif
        </div>
    </section>

    {{-- 5. Pengeluaran --}}
    <section id="pengeluaran">
        <h2><b>5</b> Uang keluar ke mana?</h2>

        <div class="db-grid">
            <div class="card">
                <h3>Pembelian barang per supplier</h3>
                <p class="db-insight">
                    @if($supplier){{ $supplier[0]['nama'] }} memegang {{ $persen($supplier[0]['nilai'] / max(1, $arus['pembelian']), 0) }} dari total pembelian {{ $rp($arus['pembelian']) }}.@else Tidak ada pembelian pada periode ini.@endif
                    @if($filter['kanal']) <em>Semua kanal.</em>@endif
                </p>
                <div class="chart" id="cSupplier"></div>
            </div>
            <div class="card">
                <h3>Biaya operasional per jenis</h3>
                @php $tetap = collect($jenisBiaya)->where('kelompok', 'Tetap')->sum('nilai'); @endphp
                <p class="db-insight">
                    Total {{ $rp($arus['biaya']) }}, {{ $arus['biaya'] > 0 ? $persen($tetap / $arus['biaya'], 0) : '0%' }} biaya tetap.
                    @if($filter['kanal']) <em>Semua kanal.</em>@endif
                </p>
                <div class="chart" id="cBiaya"></div>
            </div>
        </div>
    </section>
@endif

    {{-- 6. Tindakan --}}
    <section id="tindakan">
        <h2><b>6</b> Stok apa yang perlu dibeli ulang?</h2>
        <div class="card">
            <p class="db-insight">Data stok saat ini dari aplikasi (bukan dari Data Warehouse).</p>
            @if($stokMenipis->isEmpty())
                <p class="muted">Semua stok masih di atas batas minimum.</p>
            @else
                <div class="table-wrap">
                    <table class="db-table">
                        <tr><th>Produk</th><th>Varian</th><th class="n">Stok</th><th class="n">Minimum</th></tr>
                        @foreach($stokMenipis as $v)
                            <tr>
                                <td>{{ $v->nama_produk }}</td>
                                <td>{{ $v->ukuran }} / {{ ucfirst($v->warna) }}</td>
                                <td class="n"><span class="badge bad">{{ $v->stok == 0 ? 'Habis' : $v->stok }}</span></td>
                                <td class="n">{{ $v->stok_minimum }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
                <p><a class="btn sm" href="{{ route('admin.purchases.create') }}">Buat pembelian</a></p>
            @endif
        </div>
    </section>
</div>

@if($siap)
    @php
        $grafik = [
            'tren' => $tren,
            'waterfall' => $waterfall,
            'treemap' => $treemap,
            'kanal' => $kanalMetode,
            'member' => $memberGuest,
            'promo' => $promo['daftar'],
            'supplier' => $supplier,
            'biaya' => $jenisBiaya,
            'urlKategori' => request()->fullUrlWithQuery(['kat' => '__KAT__']),
        ];
    @endphp
    <script>
        window.FORMA = @json($grafik);
    </script>
    <script src="{{ asset('js/dashboard.js') }}"></script>
@endif
@endsection
