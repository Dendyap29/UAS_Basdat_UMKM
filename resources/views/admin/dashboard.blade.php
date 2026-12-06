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
            <p class="muted">{{ $labelPeriode }} · {{ $filter['kanal'] ?? 'Semua kanal' }} · data sampai {{ $dataSampai }}</p>
        @endif
    </div>
</div>

@if(!$siap)
    <div class="card">
        <h3>Data Warehouse belum siap</h3>
        <p class="muted">{{ $pesan }}</p>
        <p class="muted">Jalankan transformasi ETL Pentaho (folder <code>ETL/</code>), lalu muat ulang halaman ini.</p>
    </div>
@else
    @php
        // Pembelian dan biaya tidak punya kanal, jadi kartunya tetap semua kanal.
        $chipSemua = $filter['kanal'] ? '<span class="db-chip">semua kanal</span>' : '';
        $satuan = ['bulan' => 'per bulan', 'kuartal' => 'per kuartal', 'tanggal' => 'per hari'][$tren['level']];
    @endphp

    <div class="db-toolbar">
        <form method="GET" class="db-filter">
            <label>Periode
                <select name="periode" onchange="this.form.submit()">
                    <option value="semua">Semua periode</option>
                    <option value="12bulan" @selected($filter['periode'] === '12bulan')>12 bulan terakhir</option>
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
            @if($filter['kat'])<input type="hidden" name="kat" value="{{ $filter['kat'] }}">@endif
            <noscript><button class="btn sm">Terapkan</button></noscript>
            <a class="btn sm light" href="{{ route('admin.dashboard') }}">Reset</a>
        </form>
        <nav class="db-nav">
            <a href="#kinerja">Penjualan</a>
            <a href="#produk">Produk</a>
            <a href="#pelanggan">Pelanggan</a>
            <a href="#promo">Promo</a>
            <a href="#pengeluaran">Pengeluaran</a>
        </nav>
    </div>

    <div class="db-kpi">
        @foreach([
            'omzet' => ['Omzet', $rp($kpi['omzet']), 'pesanan selesai', 'omzet'],
            'laba_kotor' => ['Laba kotor', $rp($kpi['laba_kotor']), 'margin '.$persen($kpi['margin']), 'laba'],
            'laba_operasional' => ['Laba operasional', $rp($kpi['laba_operasional']), 'laba kotor - biaya'.($filter['kanal'] ? ' (semua kanal)' : ''), 'laba_operasional'],
            'transaksi' => ['Transaksi', $angka($kpi['transaksi']), 'jumlah nota', 'trx'],
            'aov' => ['Rata-rata per nota', $rp($kpi['aov']), 'omzet / transaksi', 'aov'],
            'unit' => ['Unit terjual', $angka($kpi['unit']), 'pcs', 'unit'],
        ] as $nama => [$judul, $nilai, $ket, $seri])
            <div class="card db-stat">
                <span>{{ $judul }}</span>
                <strong>{{ $nilai }}</strong>
                <small>{{ $ket }}</small>
                @if($banding && $banding[$nama] !== null)
                    <small class="{{ $banding[$nama] >= 0 ? 'naik' : 'turun' }}">
                        {{ $banding[$nama] >= 0 ? '▲' : '▼' }} {{ $persen(abs($banding[$nama])) }} dari periode sebelumnya
                    </small>
                @endif
                <div class="db-spark" data-seri="{{ $seri }}"></div>
            </div>
        @endforeach
    </div>

    {{-- 1. Penjualan --}}
    <section id="kinerja">
        <h2><b>1</b> Penjualan</h2>

        <div class="card">
            <div class="db-card-head">
                <h3>Omzet dan laba kotor {{ $satuan }}</h3>
                @if($tren['level'] !== 'tanggal')
                    <div class="db-toggle">
                        <a class="{{ $tren['level'] === 'bulan' ? 'on' : '' }}" href="{{ $url(['level' => 'bulan'], '#kinerja') }}">Bulanan</a>
                        <a class="{{ $tren['level'] === 'kuartal' ? 'on' : '' }}" href="{{ $url(['level' => 'kuartal'], '#kinerja') }}">Kuartalan</a>
                    </div>
                @endif
            </div>
            <div class="chart" id="cTren"></div>
        </div>

        <div class="db-grid">
            <div class="card">
                <h3>Laba rugi {!! $chipSemua !!}</h3>
                <p class="db-insight">Persen dihitung dari omzet.</p>
                <div class="chart" id="cLabaRugi"></div>
            </div>
            <div class="card">
                <h3>Uang masuk dan keluar {!! $chipSemua !!}</h3>
                <p class="db-insight">Uang keluar = pembelian barang + biaya operasional.</p>
                <div class="chart" id="cArus"></div>
                @if($tren['keluar'] && $tren['keluar'][0] > $tren['masuk'][0] && str_starts_with($tren['label'][0], 'Des 25'))
                    <p class="db-note">Des 2025 minus karena pembelian stok awal.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- 2. Produk --}}
    <section id="produk">
        <h2><b>2</b> Produk</h2>

        <div class="db-grid wide-left">
            <div class="card" id="kategori">
                <div class="db-card-head">
                    <h3>{{ $filter['kat'] ? 'Produk '.$filter['kat'] : '10 produk terlaris' }}</h3>
                    <form method="GET" action="{{ route('admin.dashboard') }}#kategori">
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
                @if($topProduk)
                    @php $maksProduk = $topProduk[0]['omzet'] ?: 1; @endphp
                    <div class="table-wrap">
                        <table class="db-table db-rank">
                            <tr><th>#</th><th>Produk</th><th>Omzet</th><th class="n">Unit</th><th class="n">Sell-through</th></tr>
                            @foreach($topProduk as $p)
                                <tr>
                                    <td class="db-no">{{ $loop->iteration }}</td>
                                    <td>{{ $p['nama'] }}<small>{{ $p['kategori'] }} · margin {{ $persen($p['margin']) }}</small></td>
                                    <td class="db-bar-cell">
                                        <span class="db-bar"><i style="width: {{ round($p['omzet'] / $maksProduk * 100, 1) }}%"></i></span>
                                        <span>{{ $juta($p['omzet']) }}</span>
                                    </td>
                                    <td class="n">{{ $angka($p['unit']) }}</td>
                                    <td class="n">{{ $p['sell_through'] === null ? '–' : $persen($p['sell_through'], 0) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                    <p class="db-note">Sell-through = unit terjual / unit dibeli pada periode yang sama.</p>
                @else
                    <p class="db-insight">Belum ada penjualan.</p>
                @endif
            </div>
            <div class="card" id="ukuran">
                <h3>Unit terjual per ukuran dan warna{{ $filter['kat'] ? ' ('.$filter['kat'].')' : '' }}</h3>
                @php
                    $warnaAsli = ['hitam' => '#1d1d1b', 'putih' => '#ffffff', 'abu-abu' => '#9b9b98', 'navy' => '#1f2f5c', 'khaki' => '#c3b091', 'olive' => '#6b7a36'];
                    $perUkuran = collect($heatUkuran['nilai'])->map(fn ($w) => array_sum($w))->sortDesc();
                    $perWarna = collect($heatUkuran['warna'])->mapWithKeys(fn ($w) => [$w => collect($heatUkuran['nilai'])->sum(fn ($isi) => $isi[$w] ?? 0)])->sortDesc();
                    $totalUnit = max(1, $perUkuran->sum());
                @endphp
                <div class="table-wrap">
                    <table class="db-heat db-heat-besar">
                        <tr>
                            <th></th>
                            @foreach($heatUkuran['warna'] as $w)
                                <th><i class="db-dot" style="background: {{ $warnaAsli[$w] ?? '#ccc' }}"></i>{{ str_replace('-', '‑', ucfirst($w)) }}</th>
                            @endforeach
                        </tr>
                        @foreach($heatUkuran['ukuran'] as $u)
                            <tr>
                                <th>{{ $u }}</th>
                                @foreach($heatUkuran['warna'] as $w)
                                    @php $v = $heatUkuran['nilai'][$u][$w] ?? 0; $a = $heatUkuran['maks'] ? $v / $heatUkuran['maks'] : 0; @endphp
                                    <td title="{{ $u }} {{ $w }}: {{ $angka($v) }} unit" style="background:rgba(42,120,214,{{ round(0.06 + $a * 0.84, 3) }});color:{{ $a > 0.5 ? '#fff' : '#1d1d1b' }}">{{ $angka($v) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
                @if($perUkuran->isNotEmpty())
                    <div class="db-mini">
                        <div>
                            <span>Ukuran terlaris</span>
                            <strong>{{ $perUkuran->keys()->first() }}</strong>
                            <small>{{ $angka($perUkuran->first()) }} unit ({{ $persen($perUkuran->first() / $totalUnit, 0) }})</small>
                        </div>
                        <div>
                            <span>Warna terlaris</span>
                            <strong>{{ ucfirst($perWarna->keys()->first()) }}</strong>
                            <small>{{ $angka($perWarna->first()) }} unit ({{ $persen($perWarna->first() / $totalUnit, 0) }})</small>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- 3. Pelanggan --}}
    <section id="pelanggan">
        <h2><b>3</b> Pelanggan</h2>

        <div class="db-grid">
            <div class="card">
                <h3>Omzet per kanal dan metode bayar</h3>
                <p class="db-insight">Lingkar dalam: kanal. Lingkar luar: metode bayar.</p>
                <div class="chart" id="cKanal"></div>
            </div>
            <div class="card">
                <h3>Member vs guest (offline)</h3>
                @if($memberGuest)
                    <p class="db-insight">Rata-rata per nota: @foreach($memberGuest as $m){{ strtolower($m['tipe']) }} {{ $rp($m['aov']) }}{{ $loop->last ? '.' : ', ' }}@endforeach</p>
                    <div class="chart" id="cMember"></div>
                @else
                    <p class="db-insight">Pembeli online selalu member, jadi bagian ini hanya untuk kanal offline.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <h3>Jumlah transaksi per hari dan jam</h3>
            <div class="table-wrap">
                <table class="db-heat">
                    <tr><th></th>@foreach($heatJam['jam'] as $j)<th>{{ $j }}</th>@endforeach</tr>
                    @foreach($heatJam['hari'] as $no => $namaHari)
                        <tr>
                            <th>{{ $namaHari }}</th>
                            @foreach($heatJam['jam'] as $j)
                                @php $v = $heatJam['nilai'][$no][$j] ?? 0; $a = $heatJam['maks'] ? $v / $heatJam['maks'] : 0; @endphp
                                <td title="{{ $namaHari }} {{ $j }}.00: {{ $v }} transaksi" style="background:rgba(42,120,214,{{ round(0.06 + $a * 0.84, 3) }});color:{{ $a > 0.5 ? '#fff' : '#1d1d1b' }}">{{ $v }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </section>

    {{-- 4. Promo --}}
    <section id="promo">
        <h2><b>4</b> Promo</h2>

        <div class="card">
            <h3>Uplift dan margin tiap promo</h3>
            @if($promo['daftar'])
                <div class="db-grid wide-right">
                    <div class="chart tall" id="cPromo"></div>
                    <div class="table-wrap">
                        <table class="db-table">
                            <tr><th>No</th><th>Promo</th><th class="n">Hari</th><th class="n">Uplift</th><th class="n">Margin</th><th class="n">Total diskon</th></tr>
                            @foreach($promo['daftar'] as $p)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $p['nama'] }}<small>diskon {{ $angka($p['persen']) }}%</small></td>
                                    <td class="n">{{ $p['hari'] }}</td>
                                    <td class="n {{ $p['uplift'] === null ? '' : ($p['uplift'] >= 0 ? 'naik' : 'turun') }}">{{ $p['uplift'] === null ? '–' : ($p['uplift'] >= 0 ? '+' : '').$persen($p['uplift'], 0) }}</td>
                                    <td class="n">{{ $persen($p['margin']) }}</td>
                                    <td class="n">{{ $rp($p['diskon']) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
                <p class="db-note">Uplift = rata-rata unit per hari saat promo dibanding hari tanpa promo (produk yang sama). Ukuran lingkaran = total diskon.</p>
            @else
                <p class="db-insight">Tidak ada promo pada periode ini.</p>
            @endif
        </div>
    </section>

    {{-- 5. Pengeluaran --}}
    <section id="pengeluaran">
        <h2><b>5</b> Pengeluaran</h2>

        <div class="db-grid">
            <div class="card">
                <h3>Pembelian per supplier {!! $chipSemua !!}</h3>
                @unless($supplier)<p class="db-insight">Tidak ada pembelian pada periode ini.</p>@endunless
                <div class="chart" id="cSupplier"></div>
            </div>
            <div class="card">
                <h3>Biaya operasional per jenis {!! $chipSemua !!}</h3>
                <div class="chart" id="cBiaya"></div>
            </div>
        </div>
    </section>
@endif
</div>

@if($siap)
    @php
        $grafik = [
            'tren' => $tren,
            'labaRugi' => $labaRugi,
            'kanal' => $kanalMetode,
            'promo' => $promo['daftar'],
            'member' => $memberGuest,
            'supplier' => $supplier,
            'biaya' => $jenisBiaya,
        ];
    @endphp
    <script>
        window.FORMA = @json($grafik);
    </script>
    <script src="{{ asset('js/dashboard.js') }}"></script>
@endif
@endsection
