<?php

namespace App\Http\Controllers;

use App\Models\Stok;
use App\Models\Supplier;
use App\Rules\EmailGmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Supplier barang dagangan (tampil sebagai "Pemasok" di UI).
 *
 * Setiap produk punya satu supplier. Supplier inilah yang dipakai otomatis
 * di form Pembelian: kasir memilih barang, sistem mengambil supplier dari
 * produk itu. Jadi admin cukup merawat daftar supplier sekali, bukan
 * mengetik ulang nama supplier tiap kali mencatat pembelian.
 */
class SupplierController extends Controller
{
    /** Kolom yang boleh diubah per-field dari tabel pemasok. */
    private const KOLOM_FIELD = ['nama', 'telepon', 'email', 'alamat'];

    public function index(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        $daftar = Supplier::withCount('produk')
            ->when($cari !== '', function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('nama', 'like', "%{$cari}%")
                        ->orWhere('kode', 'like', "%{$cari}%")
                        ->orWhere('email', 'like', "%{$cari}%")
                        ->orWhere('telepon', 'like', "%{$cari}%");
                });
            })
            ->orderBy('nama')
            ->paginate(25)
            ->withQueryString();

        return view('master.supplier', [
            'daftar' => $daftar,
            'cari' => $cari,
            'produkMenipis' => $this->produkMenipisPerSupplier($daftar->pluck('id')->all()),
        ]);
    }

    /**
     * Produk milik tiap pemasok yang stoknya sudah menyentuh ambang aman
     * (`stok <= stok_minimal`), dikelompokkan per supplier_id.
     *
     * Dipakai tombol WhatsApp/Email di tabel pemasok untuk menyusun pesan
     * permintaan restok. Qty saran dihitung di sini supaya view tinggal
     * menampilkan: butuh mengisi ulang sampai ambang, lalu dikali dua
     * sebagai pembulatan pesanan warung.
     *
     * @param  array<int, int>  $idSupplier
     * @return array<int, array<int, array{nama_produk: string, stok: int, label_satuan: string, qty: int}>>
     */
    private function produkMenipisPerSupplier(array $idSupplier): array
    {
        if ($idSupplier === []) {
            return [];
        }

        $hasil = [];

        $produk = Stok::with('satuanRelasi')
            ->whereIn('supplier_id', $idSupplier)
            ->whereColumn('stok', '<=', 'stok_minimal')
            ->orderBy('nama_produk')
            ->get(['supplier_id', 'nama_produk', 'stok', 'stok_minimal', 'satuan', 'satuan_id']);

        foreach ($produk as $item) {
            $ambang = (int) $item->stok_minimal;
            $stok = (int) $item->stok;

            $hasil[$item->supplier_id][] = [
                'nama_produk' => $item->nama_produk,
                'stok' => $stok,
                'label_satuan' => $item->nama_satuan,
                'qty' => max(1, $ambang - $stok) * 2,
            ];
        }

        return $hasil;
    }

    public function create()
    {
        return view('master.supplier-form', [
            'supplier' => new Supplier(),
        ]);
    }

    public function store(Request $request)
    {
        // Normalisasi telepon DULU, sebelum validasi/simpan, supaya nomor
        // yang diketik dengan spasi/tanda hubung tersimpan dalam bentuk baku.
        $this->normalisasiTelepon($request);

        $data = $this->validasi($request);

        $supplier = Supplier::create([
            'nama' => huruf_awal_besar($data['nama']),
            // Kode supplier otomatis (SUP-001, SUP-002, dst) supaya admin
            // tidak perlu menghafal urutannya.
            'kode' => Supplier::kodeBerikutnya(),
            'email' => $data['email'] ?? null,
            'telepon' => $data['telepon'] ?? null,
            'alamat' => $data['alamat'] ?? null,
        ]);

        return redirect()
            ->route('master.supplier')
            ->with('success', "Supplier '{$supplier->nama}' ({$supplier->kode}) berhasil ditambahkan.");
    }

    public function edit(Supplier $supplier)
    {
        return view('master.supplier-form', [
            'supplier' => $supplier,
        ]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $this->normalisasiTelepon($request);

        $data = $this->validasi($request, $supplier->id);

        $supplier->update([
            'nama' => huruf_awal_besar($data['nama']),
            'email' => $data['email'] ?? null,
            'telepon' => $data['telepon'] ?? null,
            'alamat' => $data['alamat'] ?? null,
        ]);

        return redirect()
            ->route('master.supplier')
            ->with('success', "Supplier '{$supplier->nama}' berhasil diperbarui.");
    }

    /**
     * Ubah SATU kolom dari tabel pemasok (klik pena -> input inline ->
     * Enter/blur).
     *
     * Dipisah dari `update()` supaya validasi hanya berjalan untuk kolom itu:
     * kalau memakai update penuh, tabel harus mengirim nama yang valid
     * setiap kali mengubah telepon, dan satu kolom salah mengosongkan field
     * lain. Payload: `field` + `value`.
     */
    public function ubahField(Request $request, Supplier $supplier)
    {
        $field = (string) $request->input('field');

        abort_unless(in_array($field, self::KOLOM_FIELD, true), 422, 'Kolom tidak dikenal.');

        // Nama dinormalisasi sebelum validasi supaya aturan unique
        // membandingkan nilai yang akan disimpan ("toko a" vs "Toko A"
        // adalah supplier yang sama), bukan 500 dari unique index.
        if ($field === 'nama' && is_string($request->input('value'))) {
            $request->merge(['value' => huruf_awal_besar($request->input('value'))]);
        }

        // Telepon juga dinormalisasi sebelum validasi/simpan, sama seperti
        // store/update, supaya edit per-field menghasilkan format yang sama.
        if ($field === 'telepon') {
            $this->normalisasiTeleponField($request);
        }

        $data = $request->validate([
            'value' => $this->aturanField($field, $supplier->id),
        ], [
            'value.required' => 'Nilai tidak boleh kosong.',
            'value.unique' => 'Supplier dengan nama ini sudah ada.',
            'value.max' => 'Nilai terlalu panjang.',
            'value.email' => 'Format email tidak valid.',
        ]);

        $nilai = $data['value'] ?? null;

        if ($field === 'nama') {
            $nilai = huruf_awal_besar((string) $nilai);
        } else {
            // Kolom opsional: nilai kosong disimpan sebagai NULL supaya
            // tampilan memakai "—" dan bukan string kosong.
            $nilai = is_string($nilai) ? trim($nilai) : $nilai;
            $nilai = $nilai === '' ? null : $nilai;
        }

        $supplier->update([$field => $nilai]);

        $pesan = "Kolom {$field} supplier '{$supplier->nama}' berhasil diperbarui.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $pesan,
                'field' => $field,
                'value' => $supplier->{$field},
            ]);
        }

        return redirect()
            ->route('master.supplier')
            ->with('success', $pesan);
    }

    public function destroy(Supplier $supplier)
    {
        $nama = $supplier->nama;

        // Produk yang memakai supplier ini TIDAK ikut terhapus. Foreign
        // key-nya nullOnDelete, jadi produk tetap ada tapi suppliernya
        // kosong — lebih baik daripada produk ikut hilang.
        $jumlahProduk = $supplier->produk()->count();

        $supplier->delete();

        $catatan = $jumlahProduk > 0
            ? " {$jumlahProduk} produk yang memakainya jadi tanpa supplier."
            : '';

        return redirect()
            ->route('master.supplier')
            ->with('success', "Supplier '{$nama}' berhasil dihapus.{$catatan}");
    }

    /**
     * Normalisasi input `telepon` (form penuh) ke bentuk baku sebelum
     * validasi. Nilai kosong dibiarkan kosong agar tersimpan sebagai NULL.
     */
    private function normalisasiTelepon(Request $request): void
    {
        if (! $request->has('telepon')) {
            return;
        }

        $nilai = $request->input('telepon');

        if ($nilai === null || $nilai === '') {
            $request->merge(['telepon' => null]);

            return;
        }

        $request->merge(['telepon' => formatTelepon((string) $nilai) ?: null]);
    }

    /**
     * Sama untuk payload per-field: `value` adalah nomor telepon yang diketik.
     */
    private function normalisasiTeleponField(Request $request): void
    {
        $nilai = $request->input('value');

        if ($nilai === null || $nilai === '') {
            return;
        }

        $request->merge(['value' => formatTelepon((string) $nilai) ?: null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, ?int $idSupplier = null): array
    {
        return $request->validate([
            'nama' => [
                'required', 'string', 'max:120',
                Rule::unique('suppliers', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($idSupplier),
            ],
            'email' => ['nullable', 'string', 'max:120', 'email', new EmailGmail()],
            'telepon' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:255'],
        ], [
            'nama.unique' => 'Supplier dengan nama ini sudah ada.',
            'email.email' => 'Format email tidak valid.',
        ]);
    }

    /**
     * Aturan validasi untuk satu kolom pada `ubahField`.
     *
     * @return array<int, mixed>
     */
    private function aturanField(string $field, int $idSupplier): array
    {
        return match ($field) {
            'nama' => [
                'required', 'string', 'max:120',
                Rule::unique('suppliers', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($idSupplier),
            ],
            'email' => ['nullable', 'string', 'max:120', 'email', new EmailGmail()],
            'telepon' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:255'],
        };
    }
}
