<?php

namespace App\Http\Controllers;

use App\Models\MetodeBayar;
use App\Models\QrisOrder;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\IpaymuService;
use App\Services\TransaksiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pembayaran QRIS Default lewat iPaymu.
 *
 * Alur dua langkah:
 *  1. POST /transaksi/qris  -> draft qris_orders + order QRIS ke iPaymu.
 *  2. GET  /transaksi/qris/{draft}/status -> polling status; saat lunas
 *     barulah transaksi sungguhan dibuat (stok berkurang).
 *
 * Jumlah SELALU dihitung di server dari harga di database; browser hanya
 * mengirim id produk, qty, dan diskon per item. Diskon per item dibatasi
 * maksimal sebesar subtotal item itu, jadi total tidak bisa dibuat negatif.
 */
class QrisController extends Controller
{
    /**
     * Buat draft QRIS dan minta payload QR ke iPaymu.
     */
    public function store(Request $request, IpaymuService $ipaymu): JsonResponse
    {
        if (! $this->bolehTransaksi($request->user())) {
            return response()->json(['success' => false, 'message' => 'Tidak berhak.'], 403);
        }

        $request->validate([
            'keranjang' => ['required'],
            'metode' => ['nullable', 'string', 'max:20'],
        ]);

        $items = $this->uraiKeranjang($request->input('keranjang'));

        if ($items === []) {
            return response()->json([
                'success' => false,
                'message' => 'Keranjang masih kosong.',
            ], 422);
        }

        $metodeKode = (string) $request->input('metode', 'qris');

        $metode = MetodeBayar::where('kode', $metodeKode)
            ->where('tipe', MetodeBayar::TIPE_QRIS)
            ->where('aktif', true)
            ->first();

        if (! $metode) {
            return response()->json([
                'success' => false,
                'message' => 'Metode pembayaran QRIS tidak tersedia.',
            ], 422);
        }

        // Gateway wajib dikonfigurasi lebih dulu; jangan simpan draft yang
        // pasti tidak bisa dibayar.
        if (! $ipaymu->terkonfigurasi()) {
            return $this->belumDikonfigurasi();
        }

        $rincian = $this->hitungRincian($items);

        if ($rincian === null) {
            return response()->json([
                'success' => false,
                'message' => 'Data keranjang tidak valid.',
            ], 422);
        }

        [$baris, $jumlah] = $rincian;

        if ($jumlah < 1) {
            return response()->json([
                'success' => false,
                'message' => 'Total pembayaran harus lebih dari nol.',
            ], 422);
        }

        $draft = QrisOrder::create([
            'nomor_draft' => 'QR-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6)),
            'metode_kode' => $metode->kode,
            'jumlah' => $jumlah,
            'keranjang' => ['items' => $baris],
            'status' => QrisOrder::STATUS_PENDING,
            'user_id' => $request->user()?->id,
        ]);

        try {
            $hasil = $ipaymu->buatQris($jumlah, [
                'reference_id' => $draft->nomor_draft,
                'comments' => 'Pembayaran '.config('warungku.nama_toko', 'Warungku'),
            ]);
        } catch (RuntimeException $e) {
            $draft->update(['status' => QrisOrder::STATUS_GAGAL]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 502);
        }

        $draft->update([
            'ipaymu_ref' => $hasil['reference_id'],
            'qris_url' => $hasil['qris_url'],
        ]);

        return response()->json([
            'success' => true,
            'draft_id' => $draft->id,
            'qris_url' => $draft->qris_url,
            'jumlah' => $draft->jumlah,
        ]);
    }

    /**
     * Polling status draft. Saat gateway menyatakan lunas, transaksi dibuat
     * PERSIS SEKALI (idempoten lewat status draft + lockForUpdate).
     */
    public function status(Request $request, QrisOrder $draft, IpaymuService $ipaymu, TransaksiService $transaksi): JsonResponse
    {
        if (! $this->bolehMelihat($request, $draft)) {
            return response()->json(['success' => false, 'message' => 'Tidak berhak.'], 403);
        }

        // Sudah selesai diproses: kembalikan hasil yang tersimpan tanpa
        // menghubungi gateway lagi.
        if ($draft->status === QrisOrder::STATUS_PAID) {
            return $this->balasanLunas($draft);
        }

        if (in_array($draft->status, [QrisOrder::STATUS_GAGAL, QrisOrder::STATUS_EXPIRED], true)) {
            return response()->json(['status' => 'gagal']);
        }

        if (! $ipaymu->terkonfigurasi()) {
            return $this->belumDikonfigurasi();
        }

        try {
            $status = $ipaymu->cekStatus((string) ($draft->ipaymu_ref ?: $draft->nomor_draft));
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'status' => 'pending',
            ], 502);
        }

        if ($status === 'pending') {
            return response()->json(['status' => 'pending']);
        }

        if ($status === 'expired' || $status === 'gagal') {
            $draft->update(['status' => $status === 'expired' ? QrisOrder::STATUS_EXPIRED : QrisOrder::STATUS_GAGAL]);

            return response()->json(['status' => 'gagal']);
        }

        // Lunas: kunci baris draft supaya dua polling bersamaan tidak
        // membuat dua transaksi untuk pembayaran yang sama.
        try {
            $hasil = DB::transaction(function () use ($draft, $transaksi) {
                $terkunci = QrisOrder::whereKey($draft->id)->lockForUpdate()->first();

                // Polling lain sudah memproses baris ini lebih dulu.
                if (! $terkunci || $terkunci->status === QrisOrder::STATUS_PAID) {
                    return $terkunci;
                }

                $items = collect($terkunci->keranjang['items'] ?? [])
                    ->map(fn ($baris) => ['id' => (int) ($baris['id'] ?? 0), 'qty' => (int) ($baris['qty'] ?? 0)])
                    ->all();

                $diskon = (int) collect($terkunci->keranjang['items'] ?? [])->sum('diskon');

                $nota = $transaksi->simpanPenjualan(
                    $items,
                    (int) $terkunci->jumlah,
                    $terkunci->kasir,
                    $diskon,
                    $terkunci->metode_kode ?: Transaksi::METODE_QRIS
                );

                $keranjang = $terkunci->keranjang;
                $keranjang['transaksi'] = [
                    'id' => $nota->id,
                    'nomor' => $nota->nomor_transaksi,
                    'struk_url' => route('transaksi.struk', $nota),
                ];

                $terkunci->update([
                    'status' => QrisOrder::STATUS_PAID,
                    'keranjang' => $keranjang,
                ]);

                return $terkunci->refresh();
            });
        } catch (RuntimeException $e) {
            // Pembayaran sudah lunas tetapi transaksi gagal dibuat (mis.
            // stok habis). Jangan tandai gagal: biarkan draft pending supaya
            // bisa dicoba lagi setelah stok diperbaiki.
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'status' => 'pending',
            ], 422);
        }

        return $this->balasanLunas($hasil ?? $draft->refresh());
    }

    private function balasanLunas(QrisOrder $draft): JsonResponse
    {
        $nota = $draft->keranjang['transaksi'] ?? [];

        return response()->json([
            'status' => 'paid',
            'nomor_transaksi' => $nota['nomor'] ?? null,
            'struk_url' => $nota['struk_url'] ?? null,
        ]);
    }

    private function belumDikonfigurasi(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Payment gateway belum dikonfigurasi.',
        ], 503);
    }

    private function bolehMelihat(Request $request, QrisOrder $draft): bool
    {
        $user = $request->user();

        if (! $user || ! $this->bolehTransaksi($user)) {
            return false;
        }

        // Admin bebas; kasir hanya draft miliknya.
        return $user->isAdmin() || $draft->user_id === null || $draft->user_id === $user->id;
    }

    /**
     * Hanya admin & kasir yang boleh menjual (gudang tidak).
     */
    private function bolehTransaksi(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || $user->role === User::ROLE_KASIR);
    }

    /**
     * Terima keranjang sebagai JSON string atau array.
     *
     * @return array<int, array{id:int|string, qty:int|string, diskon:int|string}>
     */
    private function uraiKeranjang(mixed $keranjang): array
    {
        if (is_string($keranjang)) {
            $keranjang = json_decode($keranjang, true);
        }

        return is_array($keranjang) ? array_values($keranjang) : [];
    }

    /**
     * Hitung rincian server-side dari harga di database.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{0: array<int, array<string, mixed>>, 1: int}|null
     */
    private function hitungRincian(array $items): ?array
    {
        $ids = array_values(array_unique(array_map(
            fn ($item) => (int) ($item['id'] ?? 0),
            $items
        )));

        $produk = Stok::whereIn('id', $ids)->get()->keyBy('id');

        $baris = [];
        $jumlah = 0;

        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            $qty = (int) ($item['qty'] ?? 0);
            $produkItem = $produk->get($id);

            if (! $produkItem || $qty < 1) {
                return null;
            }

            // Harga dari database, bukan dari browser.
            $subtotal = (int) $produkItem->harga_jual * $qty;

            // Diskon per item tidak boleh melebihi subtotal item.
            $diskon = max(0, min((int) ($item['diskon'] ?? 0), $subtotal));

            $total = $subtotal - $diskon;
            $jumlah += $total;

            $baris[] = [
                'id' => $produkItem->id,
                'nama' => $produkItem->nama_produk,
                'harga' => (int) $produkItem->harga_jual,
                'qty' => $qty,
                'subtotal' => $subtotal,
                'diskon' => $diskon,
                'total' => $total,
            ];
        }

        return [$baris, $jumlah];
    }
}
