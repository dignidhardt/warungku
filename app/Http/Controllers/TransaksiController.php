<?php

namespace App\Http\Controllers;

use App\Models\MetodeBayar;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Services\ReturService;
use App\Services\TransaksiService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class TransaksiController extends Controller
{
    /**
     * Halaman kasir.
     *
     * Laman ini hanya berisi dua hal: keranjang (produk yang dibeli) dan
     * transaksi (grand total, metode bayar, uang diterima, kembalian). Kartu
     * Tutup Buku sudah pindah ke lamannya sendiri.
     */
    public function index()
    {
        // Daftar produk dikirim ke JavaScript sebagai JSON.
        //
        // PENTING: rentai ini TIDAK boleh dibangun di dalam view dengan
        // `@json($produk->map(fn ($p) => [...]))`. Blade mem-parse `=>`
        // dan `[` sebagai directive-nya sendiri, sehingga hasil akhirnya
        // "Unclosed '[' on line 230" — halaman 500. Semua logika PHP
        // diletakkan di sini, view hanya menerima variabel jadi.
        return view('transaksi.index', [
            'produk' => Stok::where('stok', '>', 0)
                ->with('satuanRelasi')
                ->orderBy('nama_produk')
                ->get(['id', 'barcode', 'nama_produk', 'satuan', 'satuan_id', 'harga_jual', 'stok']),
            'metode' => $this->metodeUntukKasir(),
            'daftarProduk' => Stok::where('stok', '>', 0)
                ->with('satuanRelasi')
                ->orderBy('nama_produk')
                ->get(['id', 'barcode', 'nama_produk', 'satuan', 'satuan_id', 'harga_jual', 'stok'])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'nama' => $p->nama_produk,
                    'barcode' => $p->barcode,
                    'harga' => (int) $p->harga_jual,
                    'stok' => (int) $p->stok,
                    // Satuan dari relasi; fallback ke kolom teks lama bila
                    // relasinya kosong (satuan sudah dihapus dari master).
                    'satuan' => $p->nama_satuan,
                ])
                ->values(),
        ]);
    }

    /**
     * Metode bayar aktif untuk kotak pilihan di Kasir.
     *
     * `Transaksi::daftarMetode()` hanya mengembalikan kode => nama; kotak di
     * Kasir butuh tipe (tunai/qris), gambar, dan penanda default untuk
     * memutuskan alur popup. Bila tabel belum ada/belum di-seed, dipakai dua
     * metode dasar supaya halaman tidak mati.
     *
     * @return array<int, array{kode:string, nama:string, tipe:string, gambar:?string, gambar_url:?string, deskripsi:?string, is_default:bool}>
     */
    private function metodeUntukKasir(): array
    {
        try {
            // Tunai paling depan (paling sering dipakai), lalu QRIS Default,
            // baru metode custom sesuai urutan input.
            $daftar = MetodeBayar::query()
                ->where('aktif', true)
                ->orderByRaw("CASE WHEN tipe = ? THEN 0 ELSE 1 END", [MetodeBayar::TIPE_TUNAI])
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            $daftar = collect();
        }

        if ($daftar->isEmpty()) {
            // Fallback HARUS sama dengan `Transaksi::kodeMetodeDiizinkan()`:
            // kalau kotak menampilkan metode yang tidak diterima validasi,
            // kasir memilihnya lalu ditolak 422. Empat metode dasar ini juga
            // yang dipakai validasi saat tabel kosong/semua nonaktif.
            return [
                [
                    'kode' => Transaksi::METODE_TUNAI,
                    'nama' => 'Tunai',
                    'tipe' => MetodeBayar::TIPE_TUNAI,
                    'gambar' => null,
                    'gambar_url' => null,
                    'deskripsi' => null,
                    'is_default' => false,
                ],
                [
                    'kode' => Transaksi::METODE_QRIS,
                    'nama' => 'QRIS (Default)',
                    'tipe' => MetodeBayar::TIPE_QRIS,
                    'gambar' => null,
                    'gambar_url' => null,
                    'deskripsi' => null,
                    'is_default' => true,
                ],
                [
                    'kode' => Transaksi::METODE_TRANSFER,
                    'nama' => 'Transfer',
                    'tipe' => MetodeBayar::TIPE_TUNAI,
                    'gambar' => null,
                    'gambar_url' => null,
                    'deskripsi' => null,
                    'is_default' => false,
                ],
                [
                    'kode' => Transaksi::METODE_DEBIT,
                    'nama' => 'Kartu debit',
                    'tipe' => MetodeBayar::TIPE_TUNAI,
                    'gambar' => null,
                    'gambar_url' => null,
                    'deskripsi' => null,
                    'is_default' => false,
                ],
            ];
        }

        return $daftar->map(fn (MetodeBayar $m) => [
            'kode' => $m->kode,
            'nama' => $m->nama,
            'tipe' => $m->tipe,
            'gambar' => $m->gambar,
            // URL siap pakai: view dan JS tidak perlu menyusun path storage.
            'gambar_url' => $m->gambar ? asset('storage/'.$m->gambar) : null,
            'deskripsi' => $m->deskripsi,
            'is_default' => (bool) $m->is_default,
        ])->values()->all();
    }

    /**
     * Simpan penjualan. Menerima AJAX (JSON) maupun submit form biasa.
     *
     * Keranjang membawa diskon per item: `{id, qty, diskon}`. Diskon dihitung
     * ulang dan di-clamp di TransaksiService, jadi angka dari browser tidak
     * dipercaya mentah-mentah.
     */
    public function store(Request $request, TransaksiService $service)
    {
        $request->validate([
            'keranjang' => ['required', 'string'],
            'bayar' => ['required', 'integer', 'min:0'],
            'metode_bayar' => ['nullable', Rule::in(Transaksi::kodeMetodeDiizinkan())],
        ]);

        $items = json_decode($request->input('keranjang'), true);

        if (! is_array($items)) {
            return $this->gagal($request, 'Data keranjang tidak valid.');
        }

        try {
            $transaksi = $service->simpanPenjualan(
                $items,
                (int) $request->input('bayar'),
                $request->user(),
                0,
                (string) $request->input('metode_bayar', Transaksi::METODE_TUNAI)
            );
        } catch (RuntimeException $e) {
            return $this->gagal($request, $e->getMessage());
        }

        // AJAX: kembalikan hasil tanpa redirect. Struk tidak lagi dibuka
        // otomatis; struk_url tetap disertakan untuk kebutuhan masa depan
        // (mis. tombol "Cetak" di riwayat atau notifikasi).
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi berhasil disimpan.',
                'nomor_transaksi' => $transaksi->nomor_transaksi,
                'grand_total' => $transaksi->grand_total,
                'kembali' => $transaksi->kembali,
                'struk_url' => route('transaksi.struk', $transaksi),
            ]);
        }

        return redirect()
            ->route('transaksi.struk', $transaksi)
            ->with('success', 'Transaksi berhasil disimpan.');
    }

    /**
     * Struk untuk dicetak. Halaman terpisah (tanpa sidebar) agar hasil cetak
     * bersih dan bisa diserahkan ke pembeli.
     */
    public function struk(Transaksi $transaksi)
    {
        return view('transaksi.struk', ['transaksi' => $transaksi]);
    }

    /**
     * Riwayat transaksi dengan filter tanggal dan pencarian nomor nota.
     */
    public function riwayat(Request $request)
    {
        $dari = $request->date('dari') ?? today();
        $sampai = $request->date('sampai') ?? today();

        $transaksi = Transaksi::query()
            ->with(['kasir', 'pembatal'])
            ->when($request->filled('cari'), function ($query) use ($request) {
                $cari = trim((string) $request->get('cari'));
                $query->where('nomor_transaksi', 'like', "%{$cari}%");
            })
            ->whereBetween('created_at', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('transaksi.riwayat', [
            'transaksi' => $transaksi,
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    /**
     * Batalkan transaksi: stok dikembalikan, nota ditandai batal (tidak dihapus).
     */
    public function batal(Request $request, Transaksi $transaksi, TransaksiService $service)
    {
        try {
            $service->batalkan($transaksi, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Transaksi {$transaksi->nomor_transaksi} dibatalkan dan stok dikembalikan.");
    }

    /**
     * Form retur: menampilkan barang dari nota dengan sisa yang bisa diretur.
     */
    public function formRetur(Transaksi $transaksi)
    {
        $transaksi->load(['returs.items', 'kasir']);

        // Hitung sisa per produk: qty dibeli dikurangi yang sudah diretur.
        $sudahRetur = [];
        foreach ($transaksi->returs as $retur) {
            foreach ($retur->items as $item) {
                $sudahRetur[(int) $item->stok_id] = ($sudahRetur[(int) $item->stok_id] ?? 0) + (int) $item->qty;
            }
        }

        $items = [];
        foreach ($transaksi->items as $item) {
            $id = (int) ($item['id'] ?? 0);
            $sisa = (int) ($item['qty'] ?? 0) - ($sudahRetur[$id] ?? 0);

            if ($sisa > 0) {
                $items[] = [
                    'id' => $id,
                    'nama' => $item['nama'] ?? 'Tanpa nama',
                    'harga' => (int) ($item['harga'] ?? 0),
                    'qty' => (int) ($item['qty'] ?? 0),
                    'sisa' => $sisa,
                ];
            }
        }

        return view('transaksi.retur', [
            'transaksi' => $transaksi,
            'items' => $items,
            'returs' => $transaksi->returs,
        ]);
    }

    public function simpanRetur(Request $request, Transaksi $transaksi, ReturService $service)
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:0'],
        ], [
            'alasan.required' => 'Alasan retur wajib diisi.',
            'items.required' => 'Pilih minimal satu barang yang diretur.',
        ]);

        // Buang baris yang qty-nya 0 (kasir biasanya hanya mengisi sebagian).
        $items = array_values(array_filter(
            $data['items'],
            fn ($item) => (int) $item['qty'] > 0
        ));

        if ($items === []) {
            return back()->withInput()->with('error', 'Belum ada jumlah barang yang diisi.');
        }

        try {
            $retur = $service->simpan($transaksi, $items, $data['alasan'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('transaksi.retur', $transaksi)
            ->with('success', 'Retur '.$retur->nomor_retur.' tersimpan. Uang kembali '.uang($retur->total).'.');
    }

    private function gagal(Request $request, string $pesan)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $pesan], 422);
        }

        return back()->withInput()->with('error', $pesan);
    }
}
