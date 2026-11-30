<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromoController extends Controller
{
    public function index()
    {
        $promos = DB::table('promo')
            ->orderByDesc('tanggal_mulai')
            ->get();

        return view(
            'admin.promos.index',
            compact('promos')
        );
    }

    public function create()
    {
        $products = DB::table('produk')
            ->where('status_produk', 'AKTIF')
            ->orderBy('nama_produk')
            ->get();

        return view(
            'admin.promos.create',
            compact('products')
        );
    }

    public function store(Request $request)
    {
        $validated = $this->validatePromo($request);

        DB::transaction(function () use ($validated) {
            $lastId = DB::table('promo')
                ->orderByDesc('id_promo')
                ->value('id_promo');

            $number = $lastId
                ? ((int) substr($lastId, 3)) + 1
                : 1;

            $promoId = 'PRM'.str_pad(
                $number,
                3,
                '0',
                STR_PAD_LEFT
            );

            DB::table('promo')->insert([
                'id_promo' => $promoId,
                'nama_promo' => $validated['nama_promo'],
                'persen_diskon' => $validated['persen_diskon'],
                'tanggal_mulai' => $validated['tanggal_mulai'],
                'tanggal_selesai' => $validated['tanggal_selesai'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($validated['produk'] ?? [] as $productId) {
                DB::table('promo_produk')->insert([
                    'id_promo' => $promoId,
                    'id_produk' => $productId,
                ]);
            }
        });

        return redirect()
            ->route('admin.promos.index')
            ->with('success', 'Promo dibuat.');
    }

    public function edit(string $id)
    {
        $promo = DB::table('promo')
            ->where('id_promo', $id)
            ->first();

        abort_if(!$promo, 404);

        $products = DB::table('produk')
            ->orderBy('nama_produk')
            ->get();

        $selected = DB::table('promo_produk')
            ->where('id_promo', $id)
            ->pluck('id_produk')
            ->all();

        return view(
            'admin.promos.edit',
            compact('promo', 'products', 'selected')
        );
    }

    public function update(Request $request, string $id)
    {
        $validated = $this->validatePromo($request, $id);

        DB::transaction(function () use ($validated, $id) {
            DB::table('promo')
                ->where('id_promo', $id)
                ->update([
                    'nama_promo' => $validated['nama_promo'],
                    'persen_diskon' => $validated['persen_diskon'],
                    'tanggal_mulai' => $validated['tanggal_mulai'],
                    'tanggal_selesai' => $validated['tanggal_selesai'],
                    'updated_at' => now(),
                ]);

            DB::table('promo_produk')
                ->where('id_promo', $id)
                ->delete();

            foreach ($validated['produk'] ?? [] as $productId) {
                DB::table('promo_produk')->insert([
                    'id_promo' => $id,
                    'id_produk' => $productId,
                ]);
            }
        });

        return redirect()
            ->route('admin.promos.index')
            ->with('success', 'Promo diperbarui.');
    }

    /** Diskon promo paling besar yang boleh dibuat (persen). */
    public const MAX_DISKON = 50;

    /** Harga promo minimal = HPP x (1 + margin minimal). */
    public const MARGIN_MINIMAL = 0.10;

    private function validatePromo(Request $request, ?string $promoId = null): array
    {
        $validated = $request->validate([
            'nama_promo' => 'required|max:255',
            'persen_diskon' => 'required|numeric|min:1|max:'.self::MAX_DISKON,
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' =>
                'required|date|after_or_equal:tanggal_mulai',
            'produk' => 'nullable|array',
            'produk.*' => 'distinct|exists:produk,id_produk',
        ], [
            'persen_diskon.max' => 'Diskon promo maksimal '.self::MAX_DISKON.'%.',
        ]);

        $productIds = $validated['produk'] ?? [];
        if (!$productIds) {
            return $validated;
        }

        $errors = [];
        $factor = 1 - ((float) $validated['persen_diskon']) / 100;

        // Aturan 1: harga promo tetap di atas HPP + margin minimal untuk SETIAP varian.
        $belowCost = DB::table('produk as p')
            ->join('varian_produk as v', 'v.id_produk', '=', 'p.id_produk')
            ->whereIn('p.id_produk', $productIds)
            ->groupBy('p.id_produk', 'p.nama_produk', 'p.harga_jual')
            ->select('p.nama_produk', 'p.harga_jual', DB::raw('MAX(v.hpp_rata) as hpp_max'))
            ->get()
            ->filter(fn ($row) => (float) $row->hpp_max > 0
                && (float) $row->harga_jual * $factor
                    < (float) $row->hpp_max * (1 + self::MARGIN_MINIMAL));

        if ($belowCost->isNotEmpty()) {
            $errors['persen_diskon'] =
                'Diskon terlalu besar: harga promo di bawah HPP + '
                .(self::MARGIN_MINIMAL * 100).'% untuk '
                .$belowCost->pluck('nama_produk')->implode(', ').'.';
        }

        // Aturan 2: satu produk hanya boleh ikut satu promo pada tanggal yang sama.
        $overlap = DB::table('promo_produk as pp')
            ->join('promo as pr', 'pr.id_promo', '=', 'pp.id_promo')
            ->join('produk as p', 'p.id_produk', '=', 'pp.id_produk')
            ->whereIn('pp.id_produk', $productIds)
            ->when($promoId, fn ($q) => $q->where('pr.id_promo', '<>', $promoId))
            ->where('pr.tanggal_mulai', '<=', $validated['tanggal_selesai'])
            ->where('pr.tanggal_selesai', '>=', $validated['tanggal_mulai'])
            ->select('p.nama_produk', 'pr.nama_promo')
            ->get();

        if ($overlap->isNotEmpty()) {
            $errors['produk'] =
                'Produk sudah ikut promo lain pada tanggal yang sama: '
                .$overlap->map(fn ($r) => $r->nama_produk.' ('.$r->nama_promo.')')->implode(', ').'.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }
}
