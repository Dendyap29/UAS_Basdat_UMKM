/* Grafik dashboard FORMA: SVG biasa tanpa pustaka luar, jadi tetap jalan tanpa internet. */
(function () {
    'use strict';

    var data = window.FORMA;
    var BIRU = '#2a78d6', ORANYE = '#eb6834', HIJAU = '#1baf7a', ABU = '#8a867f';
    var NS = 'http://www.w3.org/2000/svg';

    var rp = function (v) { return (v < 0 ? '-' : '') + 'Rp' + Math.round(Math.abs(v)).toLocaleString('id-ID'); };
    var ringkas = function (v) {
        var a = Math.abs(v), t = v < 0 ? '-' : '';
        if (a >= 1e9) return t + (a / 1e9).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' M';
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

    /* Tooltip bersama. Disembunyikan saat scroll supaya tidak tertinggal di atas grafik lain. */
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
    window.addEventListener('scroll', function () { tip.style.display = 'none'; }, { passive: true });

    var daftar = [];
    function gambarDi(kotak, isi) {
        var gambar = function () {
            kotak.innerHTML = '';
            var w = kotak.clientWidth, h = kotak.clientHeight;
            if (w && h) isi(el('svg', { viewBox: '0 0 ' + w + ' ' + h }, kotak), w, h);
        };
        daftar.push(gambar);
        gambar();
    }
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
        gambarDi(kotak, isi);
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

    var t = data.tren;

    /* Garis kecil (sparkline) di kartu KPI. Titik terakhir ditandai. */
    function spark(kotak, nilai, warna, label) {
        if (!nilai || nilai.length < 2) return;
        gambarDi(kotak, function (svg, w, h) {
            var min = Math.min.apply(null, nilai), maks = Math.max.apply(null, nilai), r = (maks - min) || 1;
            var x = function (i) { return 3 + i * (w - 6) / (nilai.length - 1); };
            var y = function (v) { return h - 3 - (v - min) / r * (h - 6); };
            var titik = nilai.map(function (v, i) { return x(i) + ',' + y(v); });
            el('polygon', { points: x(0) + ',' + h + ' ' + titik.join(' ') + ' ' + x(nilai.length - 1) + ',' + h, fill: warna, opacity: .1 }, svg);
            el('polyline', { points: titik.join(' '), fill: 'none', stroke: warna, 'stroke-width': 2, 'stroke-linejoin': 'round' }, svg);
            el('circle', { cx: x(nilai.length - 1), cy: y(nilai[nilai.length - 1]), r: 3, fill: warna }, svg);
            var lebar = (w - 6) / nilai.length;
            nilai.forEach(function (v, i) {
                el('rect', { x: x(i) - lebar / 2, y: 0, width: lebar, height: h, fill: 'transparent', 'data-tip': t.label[i] + ': ' + label(v) }, svg);
            });
        });
    }

    var aov = t.omzet.map(function (v, i) { return t.trx[i] ? v / t.trx[i] : 0; });
    var seriKpi = {
        omzet: [t.omzet, BIRU, rp], laba: [t.laba, HIJAU, rp], laba_operasional: [t.laba_operasional, HIJAU, rp],
        trx: [t.trx, BIRU, function (v) { return v.toLocaleString('id-ID') + ' nota'; }], aov: [aov, BIRU, rp],
        unit: [t.unit, BIRU, function (v) { return v.toLocaleString('id-ID') + ' unit'; }]
    };
    document.querySelectorAll('.db-spark[data-seri]').forEach(function (k) {
        var s = seriKpi[k.getAttribute('data-seri')];
        if (s) spark(k, s[0], s[1], s[2]);
    });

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
        label.forEach(function (teks, i) {
            if (i % lompat === 0) el('text', { x: x(i), y: h - 5, 'text-anchor': 'middle' }, svg, teks);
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
        label.forEach(function (teks, i) {
            var isiTip = teks + '\n' + seri.map(function (d) { return d.nama + ': ' + rp(d.nilai[i]); }).join('\n');
            el('rect', { x: x(i) - lebar / 2, y: atas, width: lebar, height: bawah - atas, fill: 'transparent', 'data-tip': isiTip }, svg);
        });
    }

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

    /* Laba rugi: batang tegak, semua mulai dari nol. Persen dihitung dari omzet. */
    grafik('cLabaRugi', function (svg, w, h) {
        var f = data.labaRugi;
        if (!(f.omzet > 0)) return;
        var batang = [
            ['Omzet', f.omzet, BIRU],
            ['HPP', f.hpp, ORANYE],
            ['Laba kotor', f.laba_kotor, HIJAU],
            ['Biaya', f.biaya, ORANYE],
            ['Laba operasional', f.laba_operasional, HIJAU]
        ];
        var kiri = 52, kanan = w - 6, atas = 34, bawah = h - 22;
        var s = skala(Math.min(0, f.laba_operasional), f.omzet);
        var y = function (v) { return bawah - (v - s.min) / (s.maks - s.min) * (bawah - atas); };
        sumbuY(svg, s, y, kiri, kanan);
        var slot = (kanan - kiri) / batang.length, lebar = Math.min(48, slot * .55);
        batang.forEach(function (b, i) {
            var cx = kiri + slot * i + slot / 2, puncak = Math.min(y(b[1]), y(0));
            el('rect', {
                x: cx - lebar / 2, y: puncak, width: lebar, height: Math.max(2, Math.abs(y(0) - y(b[1]))), rx: 4, fill: b[2],
                'data-tip': b[0] + ': ' + rp(b[1]) + '\n' + persen(b[1] / f.omzet) + ' dari omzet'
            }, svg);
            el('text', { x: cx, y: puncak - 19, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(b[1]));
            el('text', { x: cx, y: puncak - 6, 'text-anchor': 'middle' }, svg, persen(b[1] / f.omzet));
            el('text', { x: cx, y: h - 5, 'text-anchor': 'middle' }, svg, b[0]);
        });
    }, [['Pendapatan', BIRU], ['Pengurang', ORANYE], ['Laba', HIJAU]]);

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
            el('text', { x: cx, y: cy, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(total));
            el('text', { x: cx, y: cy + 14, 'text-anchor': 'middle' }, svg, tengah);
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
    var isiBiaya = data.biaya.map(function (b) {
        var daftarNada = nada[b.kelompok] || nada.Variabel;
        var i = urutanBiaya[b.kelompok]++ || 0;
        return { nama: b.nama + ' (' + b.kelompok.toLowerCase() + ')', nilai: b.nilai, warna: daftarNada[Math.min(i, daftarNada.length - 1)] };
    });
    grafik('cBiaya', function (svg, w, h) {
        var total = isiBiaya.reduce(function (a, b) { return a + b.nilai; }, 0);
        if (!total) return;
        var r = Math.min(h / 2 - 6, w * .26), cx = r + 8, cy = h / 2, a = 0;
        isiBiaya.forEach(function (d) {
            var b = a + d.nilai / total * Math.PI * 2;
            juring(svg, cx, cy, r * .6, r, a, b, d.warna, d.nama + '\n' + rp(d.nilai) + ' (' + persen(d.nilai / total) + ')');
            a = b;
        });
        el('text', { x: cx, y: cy, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(total));
        el('text', { x: cx, y: cy + 14, 'text-anchor': 'middle' }, svg, 'biaya');
        keterangan(svg, cx + r + 22, Math.max(14, cy - isiBiaya.length * 17 + 8), isiBiaya.map(function (d) {
            return [d.warna, d.nama, ringkas(d.nilai) + ' · ' + persen(d.nilai / total)];
        }));
    });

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
                // Kanal dengan satu cara bayar tidak perlu diulang di keterangan.
                if (kanal[nama].length > 1) baris.push([isiWarna, nama + ' - ' + d.metode, ringkas(d.omzet) + ' · ' + persen(d.omzet / total)]);
                else baris[baris.length - 1][1] = nama + ' (semua ' + d.metode + ')';
                dalam = b;
            });
            a = akhir;
        });
        keterangan(svg, cx + r + 22, Math.max(12, cy - baris.length * 17 + 8), baris);
    });

    /* Kolom tegak pembelian per supplier. */
    grafik('cSupplier', function (svg, w, h) {
        var isi = data.supplier;
        if (!isi.length) return;
        var kiri = 44, kanan = w - 4, atas = 20, bawah = h - 50;
        var s = skala(0, isi[0].nilai);
        var y = function (v) { return bawah - v / s.maks * (bawah - atas); };
        sumbuY(svg, s, y, kiri, kanan);
        var slot = (kanan - kiri) / isi.length, lebar = Math.min(44, slot * .6);
        isi.forEach(function (d, i) {
            // Nama supplier dipecah per kata supaya tidak menabrak kolom sebelahnya.
            var cx = kiri + slot * i + slot / 2, muat = Math.max(6, Math.floor(slot / 6)), barisNama = [''];
            d.nama.split(' ').forEach(function (kata) {
                var akhir = barisNama.length - 1;
                if (barisNama[akhir] && (barisNama[akhir] + ' ' + kata).length > muat) barisNama.push(kata);
                else barisNama[akhir] = (barisNama[akhir] + ' ' + kata).trim();
            });
            el('rect', {
                x: cx - lebar / 2, y: y(d.nilai), width: lebar, height: bawah - y(d.nilai), rx: 4, fill: BIRU,
                'data-tip': d.nama + ' (' + d.kota + ')\n' + rp(d.nilai)
            }, svg);
            el('text', { x: cx, y: y(d.nilai) - 6, 'text-anchor': 'middle', 'class': 'kuat' }, svg, ringkas(d.nilai));
            barisNama.slice(0, 3).forEach(function (teks, j) {
                el('text', { x: cx, y: bawah + 15 + j * 12, 'text-anchor': 'middle' }, svg, teks);
            });
        });
    });

    /* Scatter promo: kanan = penjualan naik, atas = margin tinggi. Nomor sama dengan tabel. */
    grafik('cPromo', function (svg, w, h) {
        var isi = data.promo.map(function (p, i) { return { p: p, no: i + 1 }; }).filter(function (d) { return d.p.uplift !== null; });
        if (!isi.length) return;
        var ux = isi.map(function (d) { return d.p.uplift; }), uy = isi.map(function (d) { return d.p.margin; });
        var sx = skala(Math.min.apply(null, ux.concat(0)), Math.max.apply(null, ux.concat(0)));
        var sy = skala(Math.max(0, Math.min.apply(null, uy) - .05), Math.max.apply(null, uy) + .05);
        var kiri = 44, kanan = w - 14, atas = 24, bawah = h - 36;
        var x = function (v) { return kiri + (v - sx.min) / (sx.maks - sx.min) * (kanan - kiri); };
        var y = function (v) { return bawah - (v - sy.min) / (sy.maks - sy.min) * (bawah - atas); };
        sy.tanda.forEach(function (v) {
            el('line', { x1: kiri, x2: kanan, y1: y(v), y2: y(v), stroke: '#eceae5' }, svg);
            el('text', { x: kiri - 6, y: y(v) + 4, 'text-anchor': 'end' }, svg, Math.round(v * 100) + '%');
        });
        sx.tanda.forEach(function (v) {
            el('text', { x: x(v), y: bawah + 15, 'text-anchor': 'middle' }, svg, Math.round(v * 100) + '%');
        });
        el('line', { x1: x(0), x2: x(0), y1: atas, y2: bawah, stroke: ABU, 'stroke-dasharray': '4 3' }, svg);
        el('text', { x: (kiri + kanan) / 2, y: h - 4, 'text-anchor': 'middle' }, svg, 'Uplift penjualan →');
        el('text', { x: 2, y: 10 }, svg, 'Margin');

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
