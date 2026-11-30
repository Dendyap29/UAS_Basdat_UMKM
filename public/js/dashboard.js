/* Grafik dashboard FORMA: SVG biasa tanpa pustaka luar, jadi tetap jalan tanpa internet. */
(function () {
    'use strict';

    var data = window.FORMA;
    var BIRU = '#2a78d6', ORANYE = '#eb6834', HIJAU = '#1baf7a';
    var NS = 'http://www.w3.org/2000/svg';

    var rp = function (v) { return (v < 0 ? '-' : '') + 'Rp' + Math.round(Math.abs(v)).toLocaleString('id-ID'); };
    var ringkas = function (v) {
        var a = Math.abs(v), t = v < 0 ? '-' : '';
        if (a >= 1e9) return t + (a / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
        if (a >= 1e6) return t + (a / 1e6).toLocaleString('id-ID', { maximumFractionDigits: a >= 1e8 ? 0 : 1 }) + ' jt';
        if (a >= 1e3) return t + Math.round(a / 1e3) + ' rb';
        return t + a;
    };
    var persen = function (v) { return (v * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%'; };

    function el(tag, attr, parent, teks) {
        var e = document.createElementNS(NS, tag);
        for (var k in attr) e.setAttribute(k, attr[k]);
        if (teks !== undefined) e.textContent = teks;
        if (parent) parent.appendChild(e);
        return e;
    }

    var tip = document.createElement('div');
    tip.className = 'db-tip';
    document.body.appendChild(tip);
    document.addEventListener('mousemove', function (ev) {
        var target = ev.target.closest ? ev.target.closest('[data-tip]') : null;
        if (!target) { tip.style.display = 'none'; return; }
        tip.textContent = target.getAttribute('data-tip');
        tip.style.display = 'block';
        var x = ev.clientX + 14, y = ev.clientY + 14;
        if (x + tip.offsetWidth > window.innerWidth) x = ev.clientX - tip.offsetWidth - 10;
        if (y + tip.offsetHeight > window.innerHeight) y = ev.clientY - tip.offsetHeight - 10;
        tip.style.left = x + 'px';
        tip.style.top = y + 'px';
    });

    var daftar = [];
    function grafik(id, isi, legenda) {
        var kotak = document.getElementById(id);
        if (!kotak) return;
        if (legenda) {
            var l = document.createElement('div');
            l.className = 'legend';
            legenda.forEach(function (s) {
                var item = document.createElement('span');
                var warna = document.createElement('i');
                warna.style.background = s[1];
                item.appendChild(warna);
                item.appendChild(document.createTextNode(s[0]));
                l.appendChild(item);
            });
            kotak.parentNode.insertBefore(l, kotak);
        }
        var gambar = function () {
            kotak.innerHTML = '';
            var w = kotak.clientWidth, h = kotak.clientHeight;
            if (w && h) isi(el('svg', { viewBox: '0 0 ' + w + ' ' + h }, kotak), w, h);
        };
        daftar.push(gambar);
        gambar();
    }
    var tunda;
    window.addEventListener('resize', function () {
        clearTimeout(tunda);
        tunda = setTimeout(function () { daftar.forEach(function (g) { g(); }); }, 150);
    });

    function skala(min, maks) {
        var rentang = (maks - min) || 1, kasar = rentang / 4;
        var pangkat = Math.pow(10, Math.floor(Math.log10(kasar)));
        var langkah = [1, 2, 2.5, 5, 10].map(function (m) { return m * pangkat; }).filter(function (s) { return s >= kasar; })[0];
        var bawah = Math.floor(min / langkah) * langkah, atas = Math.ceil(maks / langkah) * langkah || langkah;
        var tanda = [];
        for (var v = bawah; v <= atas + langkah / 2; v += langkah) tanda.push(v);
        return { min: bawah, maks: atas, tanda: tanda };
    }

    function sumbuY(svg, s, y, kiri, kanan) {
        s.tanda.forEach(function (v) {
            el('line', { x1: kiri, x2: kanan, y1: y(v), y2: y(v), stroke: v === 0 ? '#c9c5bd' : '#eceae5' }, svg);
            el('text', { x: kiri - 6, y: y(v) + 4, 'text-anchor': 'end' }, svg, ringkas(v));
        });
    }

    /* Garis (tren) dan area (uang masuk vs keluar) per periode. */
    function garis(svg, w, h, label, seri, isiArea) {
        var kiri = 56, kanan = w - 12, atas = 8, bawah = h - 22;
        var semua = [0];
        seri.forEach(function (s) { semua = semua.concat(s.nilai); });
        var s = skala(Math.min.apply(null, semua), Math.max.apply(null, semua));
        var y = function (v) { return bawah - (v - s.min) / (s.maks - s.min) * (bawah - atas); };
        var n = label.length;
        var x = function (i) { return n === 1 ? (kiri + kanan) / 2 : kiri + 14 + i * (kanan - kiri - 28) / (n - 1); };
        sumbuY(svg, s, y, kiri, kanan);

        var lompat = Math.ceil(n / Math.max(1, Math.floor((kanan - kiri) / 52)));
        label.forEach(function (t, i) {
            if (i % lompat === 0) el('text', { x: x(i), y: h - 5, 'text-anchor': 'middle' }, svg, t);
        });

        seri.forEach(function (deret) {
            var titik = deret.nilai.map(function (v, i) { return x(i) + ',' + y(v); });
            if (isiArea && n > 1) {
                el('polygon', { points: x(0) + ',' + y(0) + ' ' + titik.join(' ') + ' ' + x(n - 1) + ',' + y(0), fill: deret.warna, opacity: .16 }, svg);
            }
            el('polyline', { points: titik.join(' '), fill: 'none', stroke: deret.warna, 'stroke-width': 2, 'stroke-linejoin': 'round' }, svg);
            if (n <= 14) {
                deret.nilai.forEach(function (v, i) {
                    el('circle', { cx: x(i), cy: y(v), r: 4, fill: deret.warna, stroke: '#fff', 'stroke-width': 2 }, svg);
                });
            }
        });

        var lebar = (kanan - kiri) / n;
        label.forEach(function (t, i) {
            var teks = t + '\n' + seri.map(function (d) { return d.nama + ': ' + rp(d.nilai[i]); }).join('\n');
            el('rect', { x: x(i) - lebar / 2, y: atas, width: lebar, height: bawah - atas, fill: 'transparent', 'data-tip': teks }, svg);
        });
    }

    var t = data.tren;
    grafik('cTren', function (svg, w, h) {
        garis(svg, w, h, t.label, [
            { nama: 'Omzet', warna: BIRU, nilai: t.omzet },
            { nama: 'Laba kotor', warna: HIJAU, nilai: t.laba }
        ]);
    }, [['Omzet', BIRU], ['Laba kotor', HIJAU]]);

    grafik('cArus', function (svg, w, h) {
        garis(svg, w, h, t.label, [
            { nama: 'Uang masuk', warna: BIRU, nilai: t.masuk },
            { nama: 'Uang keluar', warna: ORANYE, nilai: t.keluar }
        ], true);
    }, [['Uang masuk', BIRU], ['Uang keluar', ORANYE]]);

    /* Waterfall: omzet dikurangi HPP dan biaya. */
    grafik('cWaterfall', function (svg, w, h) {
        var f = data.waterfall;
        var batang = [
            ['Omzet', 0, f.omzet, BIRU, f.omzet],
            ['HPP', f.laba_kotor, f.omzet, ORANYE, -f.hpp],
            ['Laba kotor', 0, f.laba_kotor, HIJAU, f.laba_kotor],
            ['Biaya', f.laba_operasional, f.laba_kotor, ORANYE, -f.biaya],
            ['Laba operasional', Math.min(0, f.laba_operasional), Math.max(0, f.laba_operasional), HIJAU, f.laba_operasional]
        ];
        var kiri = 56, kanan = w - 6, atas = 18, bawah = h - 22;
        var s = skala(Math.min(0, f.laba_operasional), Math.max(f.omzet, 1));
        var y = function (v) { return bawah - (v - s.min) / (s.maks - s.min) * (bawah - atas); };
        sumbuY(svg, s, y, kiri, kanan);
        var slot = (kanan - kiri) / batang.length, lebar = Math.min(56, slot * .62);
        batang.forEach(function (b, i) {
            var cx = kiri + slot * i + slot / 2;
            el('rect', { x: cx - lebar / 2, y: y(b[2]), width: lebar, height: Math.max(2, y(b[1]) - y(b[2])), rx: 3, fill: b[3], 'data-tip': b[0] + ': ' + rp(b[4]) }, svg);
            el('text', { x: cx, y: y(b[2]) - 5, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(b[4]));
            el('text', { x: cx, y: h - 5, 'text-anchor': 'middle' }, svg, b[0]);
        });
    });

    /* Treemap kategori lalu produk. Luas = omzet, warna = margin. */
    function bagi(isi, x, y, w, h, hasil) {
        if (isi.length === 1) { hasil.push([isi[0], x, y, w, h]); return; }
        var total = isi.reduce(function (a, b) { return a + b.omzet; }, 0);
        var jalan = 0, i = 0;
        while (i < isi.length - 1 && jalan + isi[i].omzet / 2 < total / 2) jalan += isi[i++].omzet;
        if (i === 0) jalan = isi[i++].omzet;
        var p = jalan / total;
        if (w >= h) {
            bagi(isi.slice(0, i), x, y, w * p, h, hasil);
            bagi(isi.slice(i), x + w * p, y, w * (1 - p), h, hasil);
        } else {
            bagi(isi.slice(0, i), x, y, w, h * p, hasil);
            bagi(isi.slice(i), x, y + h * p, w, h * (1 - p), hasil);
        }
    }

    if (data.treemap.length) {
        var margin = [];
        data.treemap.forEach(function (k) { k.produk.forEach(function (p) { margin.push(p.margin); }); });
        var mMin = Math.min.apply(null, margin), mMaks = Math.max.apply(null, margin);
        var warnaMargin = function (m) {
            var a = mMaks > mMin ? (m - mMin) / (mMaks - mMin) : .5;
            var awal = [205, 226, 251], akhir = [24, 79, 149];
            return 'rgb(' + awal.map(function (c, i) { return Math.round(c + (akhir[i] - c) * a); }).join(',') + ')';
        };

        grafik('cTreemap', function (svg, w, h) {
            var kategori = [];
            bagi(data.treemap, 0, 0, w, h, kategori);
            kategori.forEach(function (k) {
                var kat = k[0], x = k[1], y = k[2], lw = k[3], lh = k[4];
                var produk = [];
                bagi(kat.produk, x + 2, y + 18, Math.max(1, lw - 4), Math.max(1, lh - 20), produk);
                var grup = el('g', { cursor: 'pointer' }, svg);
                grup.addEventListener('click', function () {
                    window.location = data.urlKategori.replace('__KAT__', encodeURIComponent(kat.nama)) + '#ukuran';
                });
                el('rect', { x: x + 1, y: y + 1, width: Math.max(0, lw - 2), height: Math.max(0, lh - 2), rx: 4, fill: '#eee9e1' }, grup);
                if (lw > 60) el('text', { x: x + 6, y: y + 13, 'class': 'kuat' }, grup, kat.nama + (lw > 150 ? ' · ' + ringkas(kat.omzet) : ''));
                produk.forEach(function (p) {
                    var d = p[0], pw = Math.max(0, p[3] - 2), ph = Math.max(0, p[4] - 2);
                    el('rect', {
                        x: p[1] + 1, y: p[2] + 1, width: pw, height: ph, rx: 3, fill: warnaMargin(d.margin),
                        'data-tip': d.nama + '\nKategori: ' + kat.nama + '\nOmzet: ' + rp(d.omzet) + '\nMargin: ' + persen(d.margin)
                    }, grup);
                    var muat = Math.floor((pw - 8) / 6.2);
                    if (muat >= 7 && ph > 20) {
                        var nama = d.nama.length > muat ? d.nama.slice(0, muat - 1) + '…' : d.nama;
                        el('text', { x: p[1] + 5, y: p[2] + 15, 'class': (d.margin - mMin) / ((mMaks - mMin) || 1) > .45 ? 'putih' : '', 'pointer-events': 'none' }, grup, nama);
                    }
                });
            });
        }, [['Margin ' + persen(mMin), warnaMargin(mMin)], ['Margin ' + persen(mMaks), warnaMargin(mMaks)]]);
    }

    /* Pie dan donat. */
    function juring(svg, cx, cy, r0, r1, a0, a1, warna, teks) {
        if (a1 - a0 >= Math.PI * 2) a1 = a0 + Math.PI * 2 - 0.0001;
        var p = function (r, a) { return (cx + r * Math.sin(a)) + ' ' + (cy - r * Math.cos(a)); };
        var besar = a1 - a0 > Math.PI ? 1 : 0;
        el('path', {
            d: 'M' + p(r1, a0) + 'A' + r1 + ' ' + r1 + ' 0 ' + besar + ' 1 ' + p(r1, a1) +
               'L' + p(r0, a1) + 'A' + r0 + ' ' + r0 + ' 0 ' + besar + ' 0 ' + p(r0, a0) + 'Z',
            fill: warna, stroke: '#fff', 'stroke-width': 2, 'data-tip': teks
        }, svg);
    }

    function keterangan(svg, x, y, baris) {
        baris.forEach(function (b, i) {
            var yy = y + i * 34;
            el('rect', { x: x, y: yy - 9, width: 10, height: 10, rx: 3, fill: b[0] }, svg);
            el('text', { x: x + 16, y: yy, 'class': 'kuat' }, svg, b[1]);
            el('text', { x: x + 16, y: yy + 14 }, svg, b[2]);
        });
    }

    function donat(id, isi, tengah) {
        grafik(id, function (svg, w, h) {
            var total = isi.reduce(function (a, b) { return a + b.nilai; }, 0);
            if (!total) return;
            var r = Math.min(h / 2 - 6, w * .26), cx = r + 8, cy = h / 2, a = 0;
            isi.forEach(function (d) {
                var b = a + d.nilai / total * Math.PI * 2;
                juring(svg, cx, cy, r * .6, r, a, b, d.warna, d.nama + '\n' + rp(d.nilai) + ' (' + persen(d.nilai / total) + ')');
                a = b;
            });
            if (tengah) {
                el('text', { x: cx, y: cy, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(total));
                el('text', { x: cx, y: cy + 14, 'text-anchor': 'middle' }, svg, tengah);
            }
            keterangan(svg, cx + r + 22, Math.max(14, cy - isi.length * 17 + 8), isi.map(function (d) {
                return [d.warna, d.nama, ringkas(d.nilai) + ' · ' + persen(d.nilai / total)];
            }));
        });
    }

    donat('cMember', data.member.map(function (m) {
        return { nama: m.tipe, nilai: m.omzet, warna: m.tipe === 'Member' ? BIRU : ORANYE };
    }), 'omzet offline');

    var urutanBiaya = { Tetap: 0, Variabel: 0 };
    var nada = { Tetap: ['#184f95', '#6da7ec'], Variabel: ['#b84a1d', '#eb6834', '#f4a27c', '#f9cdb8'] };
    donat('cBiaya', data.biaya.map(function (b) {
        var daftarNada = nada[b.kelompok] || nada.Variabel;
        var i = urutanBiaya[b.kelompok]++ || 0;
        return { nama: b.nama + ' (' + b.kelompok.toLowerCase() + ')', nilai: b.nilai, warna: daftarNada[Math.min(i, daftarNada.length - 1)] };
    }), 'biaya');

    grafik('cKanal', function (svg, w, h) {
        var total = data.kanal.reduce(function (a, b) { return a + b.omzet; }, 0);
        if (!total) return;
        var r = Math.min(h / 2 - 6, w * .27), cx = r + 8, cy = h / 2;
        var warna = { Online: [BIRU, '#86b6ef', '#cde2fb'], Offline: [ORANYE, '#f4a27c', '#f9cdb8'] };
        var kanal = {};
        data.kanal.forEach(function (d) { (kanal[d.kanal] = kanal[d.kanal] || []).push(d); });
        var a = 0, baris = [];
        Object.keys(kanal).forEach(function (nama) {
            var jumlah = kanal[nama].reduce(function (x, y) { return x + y.omzet; }, 0);
            var akhir = a + jumlah / total * Math.PI * 2, dalam = a;
            juring(svg, cx, cy, 0, r * .6, a, akhir, warna[nama][0], nama + '\n' + rp(jumlah) + ' (' + persen(jumlah / total) + ')');
            baris.push([warna[nama][0], nama, ringkas(jumlah) + ' · ' + persen(jumlah / total)]);
            kanal[nama].forEach(function (d, i) {
                var b = dalam + d.omzet / total * Math.PI * 2;
                var isiWarna = warna[nama][Math.min(i + 1, 2)];
                juring(svg, cx, cy, r * .62, r, dalam, b, isiWarna, nama + ' - ' + d.metode + '\n' + rp(d.omzet) + ' (' + persen(d.omzet / total) + ')');
                baris.push([isiWarna, nama + ' · ' + d.metode, ringkas(d.omzet) + ' · ' + persen(d.omzet / total)]);
                dalam = b;
            });
            a = akhir;
        });
        keterangan(svg, cx + r + 22, Math.max(12, cy - baris.length * 17 + 8), baris);
    });

    /* Batang mendatar pembelian per supplier. */
    grafik('cSupplier', function (svg, w, h) {
        var isi = data.supplier;
        if (!isi.length) return;
        var maks = isi[0].nilai || 1, tinggi = h / isi.length;
        var kiri = Math.min(210, w * .42), lebar = w - kiri - 62;
        isi.forEach(function (d, i) {
            var y = i * tinggi, p = d.nilai / maks * lebar;
            el('text', { x: kiri - 8, y: y + tinggi / 2, 'text-anchor': 'end', 'class': 'kuat' }, svg, d.nama);
            el('text', { x: kiri - 8, y: y + tinggi / 2 + 13, 'text-anchor': 'end' }, svg, d.kota);
            el('rect', { x: kiri, y: y + tinggi / 2 - 8, width: p, height: 18, rx: 4, fill: BIRU, 'data-tip': d.nama + ' (' + d.kota + ')\n' + rp(d.nilai) }, svg);
            el('text', { x: kiri + p + 6, y: y + tinggi / 2 + 5 }, svg, ringkas(d.nilai));
        });
    });

    /* Scatter promo: kanan = penjualan naik, atas = margin tinggi. Nomor sama dengan tabel. */
    grafik('cPromo', function (svg, w, h) {
        var isi = data.promo.map(function (p, i) { return { p: p, no: i + 1 }; }).filter(function (d) { return d.p.uplift !== null; });
        if (!isi.length) return;
        var ux = isi.map(function (d) { return d.p.uplift; }), uy = isi.map(function (d) { return d.p.margin; });
        var sx = skala(Math.min.apply(null, ux.concat(0)), Math.max.apply(null, ux.concat(0)));
        var sy = skala(Math.max(0, Math.min.apply(null, uy) - .05), Math.max.apply(null, uy) + .05);
        var kiri = 44, kanan = w - 14, atas = 14, bawah = h - 36;
        var x = function (v) { return kiri + (v - sx.min) / (sx.maks - sx.min) * (kanan - kiri); };
        var y = function (v) { return bawah - (v - sy.min) / (sy.maks - sy.min) * (bawah - atas); };
        sy.tanda.forEach(function (v) {
            el('line', { x1: kiri, x2: kanan, y1: y(v), y2: y(v), stroke: '#eceae5' }, svg);
            el('text', { x: kiri - 6, y: y(v) + 4, 'text-anchor': 'end' }, svg, Math.round(v * 100) + '%');
        });
        sx.tanda.forEach(function (v) {
            el('text', { x: x(v), y: bawah + 15, 'text-anchor': 'middle' }, svg, Math.round(v * 100) + '%');
        });
        el('line', { x1: x(0), x2: x(0), y1: atas, y2: bawah, stroke: '#8a867f', 'stroke-dasharray': '4 3' }, svg);
        el('text', { x: (kiri + kanan) / 2, y: h - 4, 'text-anchor': 'middle' }, svg, 'Uplift penjualan →');
        el('text', { x: 2, y: 8 }, svg, 'Margin');

        var maksDiskon = Math.max.apply(null, isi.map(function (d) { return d.p.diskon; })) || 1;
        isi.slice().sort(function (a, b) { return b.p.diskon - a.p.diskon; }).forEach(function (d) {
            var r = 9 + Math.sqrt(d.p.diskon / maksDiskon) * 15;
            el('circle', {
                cx: x(d.p.uplift), cy: y(d.p.margin), r: r, fill: BIRU, 'fill-opacity': .35, stroke: BIRU, 'stroke-width': 1.5,
                'data-tip': d.p.nama + '\nDiskon ' + d.p.persen + '% selama ' + d.p.hari + ' hari\nUplift: ' + persen(d.p.uplift) +
                    '\nMargin: ' + persen(d.p.margin) + '\nTotal diskon: ' + rp(d.p.diskon)
            }, svg);
            el('text', { x: x(d.p.uplift), y: y(d.p.margin) + 4, 'text-anchor': 'middle', 'class': 'kuat', 'pointer-events': 'none' }, svg, d.no);
        });
    });
}());
