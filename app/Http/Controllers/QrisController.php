<?php

namespace App\Http\Controllers;

use App\Models\MetodeBayar;
use App\Models\QrisOrder;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\IpaymuService;
use App\Services\TransaksiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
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

        // Tolak lebih awal bila stok tidak mencukupi: QRIS jangan sampai
        // dibayar untuk barang yang tidak bisa diserahkan (uang masuk tanpa
        // nota). Dicek lagi saat lunas karena stok bisa berubah selama jeda.
        if (($alasanStok = $this->alasanStokKurang($baris)) !== null) {
            return response()->json([
                'success' => false,
                'message' => $alasanStok,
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
        } catch (ConnectionException $e) {
            // Gateway tak terjangkau: draft tidak akan pernah bisa dibayar,
            // jadi tandai gagal (dengan alasan untuk polling ulang) dan balas
            // 503 terkendali — bukan fatal 500.
            $keranjang = $draft->keranjang;
            $keranjang['alasan_gagal'] = 'Tidak dapat menghubungi payment gateway.';

            $draft->update([
                'status' => QrisOrder::STATUS_GAGAL,
                'keranjang' => $keranjang,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghubungi payment gateway. Coba lagi.',
            ], 503);
        } catch (\Throwable $e) {
            Log::warning('QRIS store gagal tak terduga', ['e' => $e->getMessage()]);
            $keranjang = $draft->keranjang;
            $keranjang['alasan_gagal'] = 'Kesalahan tak terduga saat menyiapkan pembayaran.';

            $draft->update([
                'status' => QrisOrder::STATUS_GAGAL,
                'keranjang' => $keranjang,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan tak terduga. Coba lagi.',
            ], 502);
        }

        $draft->update([
            'ipaymu_ref' => $hasil['reference_id'],
            'qris_payload' => $hasil['qris_payload'],
            'qris_url' => $hasil['qris_image_url'],
        ]);

        // Payload EMV diutamakan: itulah yang dirender menjadi QR yang bisa
        // dipindai. qris_image_url hanya pendamping bila gateway memberinya.
        return response()->json([
            'success' => true,
            'draft_id' => $draft->id,
            'qris_payload' => $draft->qris_payload,
            'qris_image_url' => $draft->qris_url,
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
            $alasan = $draft->keranjang['alasan_gagal'] ?? null;

            return response()->json(
                is_string($alasan) && $alasan !== ''
                    ? ['status' => 'gagal', 'alasan' => $alasan]
                    : ['status' => 'gagal']
            );
        }

        if (! $ipaymu->terkonfigurasi()) {
            return $this->belumDikonfigurasi();
        }

        try {
            $status = $ipaymu->cekStatus((string) ($draft->ipaymu_ref ?: $draft->nomor_draft));
        } catch (ConnectionException $e) {
            // Gateway tak terjangkau: jangan fatal 500, biarkan pending supaya
            // polling berikutnya bisa mencoba lagi.
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghubungi payment gateway. Coba lagi.',
                'status' => 'pending',
            ], 503);
        } catch (\Throwable $e) {
            Log::warning('QRIS status gagal tak terduga', ['e' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan tak terduga. Coba lagi.',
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
        $alasanGagal = null;

        try {
            $hasil = DB::transaction(function () use ($draft, $transaksi, &$alasanGagal) {
                $terkunci = QrisOrder::whereKey($draft->id)->lockForUpdate()->first();

                // Polling lain sudah memproses baris ini lebih dulu.
                if (! $terkunci || $terkunci->status === QrisOrder::STATUS_PAID) {
                    return $terkunci;
                }

                $baris = collect($terkunci->keranjang['items'] ?? [])->values()->all();

                // Diskon dibawa PER BARIS dari snapshot draft. TransaksiService
                // menjumlah diskon item sendiri, jadi parameter diskon agregat
                // harus 0 — mengirim keduanya membuat diskon terhitung dua kali
                // dan nota gagal konsisten dengan tagihan gateway.
                $items = array_map(
                    fn ($b) => [
                        'id' => (int) ($b['id'] ?? 0),
                        'qty' => (int) ($b['qty'] ?? 0),
                        'diskon' => (int) ($b['diskon'] ?? 0),
                    ],
                    $baris
                );

                $tagihan = (int) $terkunci->jumlah;

                // Snapshot harga saat order harus konsisten dengan tagihan yang
                // dibayar gateway. Kalau tidak, draft sudah rusak sejak dibuat.
                // Baris lama mungkin belum punya kunci `total`, jadi dihitung
                // ulang dari harga x qty - diskon yang tersimpan.
                $totalSnapshot = (int) collect($baris)->sum(function ($b) {
                    if (array_key_exists('total', $b)) {
                        return (int) $b['total'];
                    }

                    return (int) ($b['harga'] ?? 0) * (int) ($b['qty'] ?? 0) - (int) ($b['diskon'] ?? 0);
                });

                if ($totalSnapshot !== $tagihan) {
                    $alasanGagal = 'Data draft QRIS tidak konsisten (snapshot Rp '
                        .number_format($totalSnapshot, 0, ',', '.')
                        .' vs tagihan Rp '.number_format($tagihan, 0, ',', '.')
                        .'). Nota tidak dibuat; periksa pembayaran secara manual.';

                    throw new RuntimeException($alasanGagal);
                }

                // Stok kurang saat lunas: tandai gagal dengan alasan jelas,
                // JANGAN buat nota parsial (uang sudah masuk lewat gateway,
                // kasir perlu menindaklanjuti secara manual).
                if (($alasan = $this->alasanStokKurang($baris, true)) !== null) {
                    $alasanGagal = $alasan;

                    throw new RuntimeException($alasan);
                }

                // Nominal nota WAJIB sama dengan yang dibayar gateway. Nota
                // dibuat oleh TransaksiService yang membaca harga DB terkini,
                // jadi harga tiap baris snapshot harus MASIH sama dengan DB.
                // Kalau berubah, tolak dengan status gagal terkendali daripada
                // membuat nota bernominal beda.
                if (($alasan = $this->alasanHargaBerubah($baris, $tagihan)) !== null) {
                    $alasanGagal = $alasan;

                    throw new RuntimeException($alasanGagal);
                }

                $nota = $transaksi->simpanPenjualan(
                    $items,
                    $tagihan,
                    $terkunci->kasir,
                    0,
                    $terkunci->metode_kode ?: Transaksi::METODE_QRIS
                );

                // Pagar terakhir: nota yang terbentuk WAJIB bernominal sama
                // dengan yang dibayar gateway. Bila tidak, batalkan seluruh
                // transaksi DB (stok ikut kembali) dan laporkan gagal.
                if ((int) $nota->grand_total !== $tagihan) {
                    $alasanGagal = 'Nominal nota (Rp '.number_format((int) $nota->grand_total, 0, ',', '.')
                        .') tidak sama dengan pembayaran QRIS (Rp '.number_format($tagihan, 0, ',', '.')
                        .'). Nota dibatalkan; periksa pembayaran secara manual.';

                    throw new RuntimeException($alasanGagal);
                }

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
        } catch (\Throwable $e) {
            if ($alasanGagal !== null) {
                // Pembayaran lunas tetapi nota tidak boleh dibuat: tutup draft
                // supaya polling berikutnya tidak mengulang percobaan. Alasan
                // disimpan agar polling ulang tetap menjelaskan kegagalannya.
                $keranjang = $draft->keranjang;
                $keranjang['alasan_gagal'] = $alasanGagal;

                $draft->update([
                    'status' => QrisOrder::STATUS_GAGAL,
                    'keranjang' => $keranjang,
                ]);

                return response()->json([
                    'status' => 'gagal',
                    'alasan' => $alasanGagal,
                ], 422);
            }

            // Gangguan tak terduga: biarkan pending supaya bisa dicoba lagi.
            Log::warning('QRIS lunas gagal tak terduga', ['e' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan tak terduga. Coba lagi.',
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

    /**
     * Kecukupan stok untuk snapshot keranjang.
     *
     * Qty produk yang sama digabung dulu (dua baris 3 pcs tidak boleh lolos
     * bila stok hanya 4). Dipakai dua kali: dini di store() sebelum draft
     * dibuat, dan lagi saat lunas (dengan $kunci=true) karena stok bisa
     * berubah selama pembeli memindai QR.
     *
     * @param  array<int, array<string, mixed>>  $baris
     * @return string|null alasan penolakan, atau null bila stok cukup
     */
    private function alasanStokKurang(array $baris, bool $kunci = false): ?string
    {
        $butuh = [];

        foreach ($baris as $item) {
            $id = (int) ($item['id'] ?? 0);
            $qty = (int) ($item['qty'] ?? 0);

            if ($id < 1 || $qty < 1) {
                return 'Data keranjang tidak valid.';
            }

            $butuh[$id] = ($butuh[$id] ?? 0) + $qty;
        }

        if ($butuh === []) {
            return 'Keranjang masih kosong.';
        }

        $query = Stok::whereIn('id', array_keys($butuh));

        if ($kunci) {
            $query->lockForUpdate();
        }

        $produk = $query->get()->keyBy('id');

        foreach ($butuh as $id => $qty) {
            $item = $produk->get($id);

            if (! $item) {
                return 'Produk pada keranjang sudah tidak tersedia.';
            }

            if ((int) $item->stok < $qty) {
                return "Stok '{$item->nama_produk}' tidak mencukupi. Sisa: ".$item->labelStok($item->stok).'.';
            }
        }

        return null;
    }

    /**
     * Pastikan harga snapshot keranjang masih sama dengan harga DB terkini.
     *
     * TransaksiService membaca harga DB, jadi nominal nota akan sama dengan
     * yang dibayar gateway HANYA bila harga tiap baris tidak berubah sejak
     * draft dibuat. Null bila semua cocok; selain itu alasan penolakan.
     *
     * @param  array<int, array<string, mixed>>  $baris
     */
    private function alasanHargaBerubah(array $baris, int $tagihan): ?string
    {
        $ids = array_values(array_unique(array_map(fn ($b) => (int) ($b['id'] ?? 0), $baris)));
        $produk = Stok::whereIn('id', $ids)->get()->keyBy('id');

        $hargaBerubah = false;

        foreach ($baris as $b) {
            $p = $produk->get((int) ($b['id'] ?? 0));

            if (! $p) {
                return 'Produk pada keranjang QRIS sudah tidak tersedia.';
            }

            if ((int) $p->harga_jual !== (int) ($b['harga'] ?? 0)) {
                $hargaBerubah = true;
            }
        }

        if (! $hargaBerubah) {
            return null;
        }

        // Bandingkan total DB terkini dengan tagihan agar pesannya informatif.
        $hitung = 0;
        $diskonTotal = (int) collect($baris)->sum('diskon');

        foreach ($baris as $b) {
            $p = $produk->get((int) $b['id']);
            $hitung += (int) $p->harga_jual * (int) $b['qty'];
        }

        $hitung = max(0, $hitung - max(0, min($diskonTotal, $hitung)));

        return 'Harga barang berubah sejak QRIS dibuat (tagihan Rp '
            .number_format($tagihan, 0, ',', '.')
            .' vs hitungan sekarang Rp '.number_format($hitung, 0, ',', '.')
            .'). Nota tidak dibuat; periksa pembayaran secara manual.';
    }
}
