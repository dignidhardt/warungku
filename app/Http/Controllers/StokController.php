<?php

namespace App\Http\Controllers;

use App\Models\Kategori;
use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\Pemasukan;
use App\Models\Pembelian;
use App\Models\PembelianItem;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use App\Models\Stok;
use App\Models\StokMutasi;
use App\Models\Supplier;
use App\Rules\MilikWarungRule;
use App\Services\PembelianService;
use App\Services\TransaksiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

class StokController extends Controller
{
    public function index(Request $request)
    {
        $keyword = trim((string) $request->get('cari', ''));
        $status = (string) $request->get('status', '');

        // Parameter filter yang ikut dibawa ke link paginasi. Yang kosong
        // sengaja dibuang supaya URL tidak penuh "cari=&status=".
        $filter = array_filter([
            'cari' => $keyword,
            'status' => $status,
        ]);

        $produk = Stok::query()
            ->with(['kategoriRelasi', 'supplier'])
            ->when($keyword !== '', function ($query) use ($keyword) {
                // Dikelompokkan dalam satu closure: tanpa itu, orWhere milik
                // LIKE bisa lolos dari filter lain yang ditambahkan nanti.
                $query->where(function ($q) use ($keyword) {
                    $q->where('nama_produk', 'like', "%{$keyword}%")
                        ->orWhere('barcode', 'like', "%{$keyword}%")
                        ->orWhere('kategori', 'like', "%{$keyword}%");
                });
            })
            ->when($status === 'menipis', fn ($q) => $q->whereColumn('stok', '<=', 'stok_minimal')->where('stok', '>', 0))
            ->when($status === 'habis', fn ($q) => $q->where('stok', '<=', 0))
            ->orderBy('stok')
            ->orderBy('nama_produk')
            ->paginate(20, ['*'], 'pageProduk')
            ->appends($filter);

        return view('stok.index', [
            'produk' => $produk,
            'keyword' => $keyword,
            'status' => $status,
            'totalHabis' => Stok::where('stok', '<=', 0)->count(),
            'totalMenipis' => Stok::whereColumn('stok', '<=', 'stok_minimal')->where('stok', '>', 0)->count(),
            // Pilihan satuan untuk popup restok: satuan dasar tiap produk plus
            // satuan jual (kemasan) bila ada, supaya konversi "2 karung" bisa
            // dipakai dari UI. Dikelompokkan per id produk untuk JavaScript.
            'pilihanSatuan' => $this->pilihanSatuanUntukRestok($produk->getCollection()),
        ]);
    }

    /**
     * Peta "produk id -> daftar satuan" untuk popup restok.
     *
     * Satuan dasar selalu ada; satuan jual (kemasan) ditambahkan bila produk
     * punya `isi_kemasan`, sehingga kasir bisa memasukkan jumlah dalam
     * kemasan dan server mengubahnya ke satuan dasar lewat `keSatuanDasar()`.
     *
     * @param  \Illuminate\Support\Collection<int, Stok>  $produk
     * @return array<int, array<int, array{nama: string, keterangan: string}>>
     */
    private function pilihanSatuanUntukRestok($produk): array
    {
        $peta = [];

        foreach ($produk as $item) {
            $daftar = [[
                'nama' => $item->nama_satuan,
                'keterangan' => 'Satuan dasar',
            ]];

            if ($item->punya_kemasan) {
                $daftar[] = [
                    'nama' => $item->nama_satuan_kemasan,
                    'keterangan' => '1 '.$item->nama_satuan_kemasan.' = '.$item->isi_kemasan.' '.$item->nama_satuan,
                ];
            }

            $peta[$item->id] = $daftar;
        }

        return $peta;
    }

    /**
     * Riwayat seluruh mutasi stok masuk dan keluar, terbaru lebih dulu.
     */
    public function riwayat()
    {
        $mutasis = StokMutasi::query()
            ->with(['produk', 'user'])
            ->latest('id')
            ->paginate(25, ['*'], 'pageMutasi');

        return view('stok.riwayat', ['mutasis' => $mutasis]);
    }

    /**
     * Pengeluaran biasa dicatat dari Inventaris. Pembelian punya pintunya
     * sendiri (`PembelianController::store`), bukan lewat aksi ini lagi.
     */
    public function simpanPengeluaran(Request $request)
    {
        $data = $request->validate([
            'kategori_id' => ['required', 'integer', new MilikWarungRule(KategoriPengeluaran::class)],
            'tanggal' => ['required', 'date'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [
            'jumlah.min' => 'Jumlah pengeluaran harus lebih dari nol.',
            'kategori_id.required' => 'Pilih kategori pengeluaran.',
        ]);

        $kategori = KategoriPengeluaran::findOrFail($data['kategori_id']);

        Pengeluaran::create([
            'kategori_id' => $kategori->id,
            'kategori' => $kategori->nama,
            'tanggal' => $data['tanggal'],
            'jumlah' => $data['jumlah'],
            'keterangan' => $data['keterangan'] ?? null,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Pengeluaran dicatat.');
    }

    /**
     * Pemasukan hanya mencatat uang masuk di luar penjualan. Khusus admin.
     */
    public function simpanPemasukan(Request $request)
    {
        $data = $request->validate([
            'kategori_id' => ['required', 'integer', new MilikWarungRule(KategoriPemasukan::class)],
            'tanggal' => ['required', 'date'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [
            'jumlah.min' => 'Jumlah pemasukan harus lebih dari nol.',
            'kategori_id.required' => 'Pilih kategori pemasukan.',
        ]);

        $kategori = KategoriPemasukan::findOrFail($data['kategori_id']);

        Pemasukan::create([
            'kategori_id' => $kategori->id,
            'kategori' => $kategori->nama,
            'tanggal' => $data['tanggal'],
            'jumlah' => $data['jumlah'],
            'keterangan' => $data['keterangan'] ?? null,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Pemasukan dicatat.');
    }

    public function show(Stok $stok)
    {
        return view('stok.show', [
            'produk' => $stok,
            'mutasis' => $stok->mutasis()->with('user')->latest()->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        $kategoriTerpilih = null;

        // Kalau datang dari halaman kategori ("tambah produk di kategori
        // ini"), kategori langsung terisi.
        if ($request->filled('kategori_id')) {
            $kategoriTerpilih = Kategori::find($request->integer('kategori_id'));
        }

        $daftarKategori = Kategori::orderBy('nama')->get();

        return view('stok.create', [
            'produk' => new Stok(['stok_minimal' => 5]),
            'kategoriTerpilih' => $kategoriTerpilih,
            'kodeBarangOtomatis' => Stok::kodeBarangOtomatis($kategoriTerpilih),
            'daftarKategori' => $daftarKategori,
            'petaKodeBarang' => $this->petaKodeBarang($daftarKategori),
            'daftarSatuan' => Satuan::orderBy('nama')->get(),
            'daftarSatuanKemasan' => SatuanKemasan::orderBy('nama')->get(),
            'daftarSupplier' => Supplier::orderBy('nama')->get(),
        ]);
    }

    public function store(Request $request, PembelianService $pembelianService)
    {
        $data = $this->validasi($request);

        return DB::transaction(function () use ($request, $data, $pembelianService) {
            // Produk dibuat dengan stok 0, lalu stok awal dicatat sebagai
            // dokumen Pembelian. `array_merge` dipakai (bukan `+`) karena
            // operator `+` TIDAK menimpa key yang sudah ada — `$data` sudah
            // berisi 'stok' dari validasi, jadi `$data + ['stok' => 0]` akan
            // tetap memakai angka dari form dan stok jadi dobel.
            $produk = Stok::create(array_merge($data, ['stok' => 0]));

            // Stok awal berharga ikut tercatat di Riwayat Pembelian supaya
            // jejaknya tidak hanya ada di mutasi stok.
            if ((int) $request->input('stok', 0) > 0) {
                $pembelianService->catatStokMasuk(
                    $produk,
                    (int) $request->input('stok'),
                    (int) $data['harga_beli'],
                    null,
                    now()->toDateString(),
                    'Stok awal produk',
                    $request->user(),
                    Pembelian::SUMBER_STOK_AWAL
                );
            }

            return redirect()
                ->route('stok.index')
                ->with('success', "Produk '{$produk->nama_produk}' berhasil ditambahkan.");
        });
    }

    public function edit(Stok $stok)
    {
        $daftarKategori = Kategori::orderBy('nama')->get();

        return view('stok.edit', [
            'produk' => $stok,
            'kategoriTerpilih' => $stok->kategoriRelasi,
            'kodeBarangOtomatis' => Stok::kodeBarangOtomatis($stok->kategoriRelasi),
            'daftarKategori' => $daftarKategori,
            'petaKodeBarang' => $this->petaKodeBarang($daftarKategori),
            'daftarSatuan' => Satuan::orderBy('nama')->get(),
            'daftarSatuanKemasan' => SatuanKemasan::orderBy('nama')->get(),
            'daftarSupplier' => Supplier::orderBy('nama')->get(),
        ]);
    }

    /**
     * Peta "kategori id -> Kode Barang berikutnya".
     *
     * Dikirim ke browser supaya pilihan kategori langsung menghasilkan kode
     * yang benar tanpa perlu reload halaman.
     *
     * @param  \Illuminate\Support\Collection<int, Kategori>  $daftarKategori
     * @return array<int, string>
     */
    private function petaKodeBarang($daftarKategori): array
    {
        $peta = [];

        foreach ($daftarKategori as $kategori) {
            $peta[$kategori->id] = Stok::kodeBarangOtomatis($kategori);
        }

        return $peta;
    }

    public function update(Request $request, Stok $stok)
    {
        $data = $this->validasi($request, $stok->id);

        // Kolom `stok` sengaja TIDAK ikut di-update di sini: perubahan stok
        // harus lewat penyesuaian agar tercatat di riwayat mutasi.
        unset($data['stok']);

        $stok->update($data);

        return redirect()
            ->route('stok.index')
            ->with('success', "Produk '{$stok->nama_produk}' berhasil diperbarui.");
    }

    public function destroy(Stok $stok)
    {
        if (PembelianItem::where('stok_id', $stok->id)->exists()) {
            return back()->with('error', "Produk '{$stok->nama_produk}' punya riwayat pembelian; tidak bisa dihapus.");
        }

        $nama = $stok->nama_produk;
        $stok->delete();

        return redirect()
            ->route('stok.index')
            ->with('success', "Produk '{$nama}' berhasil dihapus.");
    }

    /**
     * Stok opname: menetapkan jumlah akhir beserta alasannya.
     */
    public function sesuaikan(Request $request, Stok $stok, TransaksiService $service)
    {
        $data = $request->validate([
            'stok_baru' => ['required', 'integer', 'min:0'],
            'keterangan' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->sesuaikanStok($stok, (int) $data['stok_baru'], $data['keterangan'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Stok '{$stok->nama_produk}' disesuaikan menjadi {$data['stok_baru']}.");
    }

    /**
     * Barang datang: menambah stok sekaligus mencatat dokumen Pembelian.
     *
     * `satuan` opsional: kalau produk punya kemasan (mis. karung 25 kg), kasir
     * boleh memasukkan "2" dengan satuan "karung" dan sistem mengubahnya jadi
     * 50 kg; harga beli yang diinput adalah harga per kemasan.
     */
    public function tambah(Request $request, Stok $stok, PembelianService $pembelianService)
    {
        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'satuan' => ['nullable', 'string', 'max:20'],
            'harga_beli' => ['required', 'integer', 'min:0'],
            'tanggal' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'harga_beli.required' => 'Harga beli wajib diisi.',
            'harga_beli.integer' => 'Harga beli harus berupa angka.',
        ]);

        try {
            $pembelian = $pembelianService->catatStokMasuk(
                $stok,
                (int) $data['jumlah'],
                (int) $data['harga_beli'],
                $data['satuan'] ?? null,
                $data['tanggal'] ?? now()->toDateString(),
                $data['keterangan'] ?? null,
                $request->user(),
                Pembelian::SUMBER_RESTOK
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $stok->refresh();
        $jumlahDasar = $stok->keSatuanDasar((int) $data['jumlah'], $data['satuan'] ?? null);

        return back()->with(
            'success',
            "Stok '{$stok->nama_produk}' ditambah ".$stok->labelStok($jumlahDasar)
                .' (Pembelian '.$pembelian->nomor_pembelian.').'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, ?int $idProduk = null): array
    {
        $data = $request->validate([
            'barcode' => [
                'required', 'string', 'max:64',
                // Barcode unik: dua produk berkode sama membuat pemindaian di
                // kasir memilih barang yang salah.
                Rule::unique('stok', 'barcode')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($idProduk),
            ],
            'nama_produk' => ['required', 'string', 'max:255'],
            'satuan' => [
                'required', 'integer',
                // Satuan dipilih dari master data; nilainya berupa ID milik
                // warung aktif (lookup lewat model ter-scope).
                new MilikWarungRule(Satuan::class),
            ],
            'satuan_kemasan' => [
                'nullable', 'integer',
                new MilikWarungRule(SatuanKemasan::class),
                'required_with:isi_kemasan',
            ],
            'isi_kemasan' => ['nullable', 'integer', 'min:1', 'required_with:satuan_kemasan'],
            'kategori_id' => ['required', 'integer', new MilikWarungRule(Kategori::class)],
            'supplier_id' => ['required', 'integer', new MilikWarungRule(Supplier::class)],
            'harga_beli' => ['required', 'integer', 'min:0'],
            'harga_jual' => ['required', 'integer', 'min:0', 'gte:harga_beli'],
            'stok' => ['nullable', 'integer', 'min:0'],
            'stok_minimal' => ['nullable', 'integer', 'min:0'],
        ], [
            'harga_jual.gte' => 'Harga jual tidak boleh lebih rendah dari harga beli.',
            'barcode.unique' => 'Kode Barang ini sudah dipakai produk lain.',
            'satuan.required' => 'Satuan wajib diisi (pcs, kg, liter, dll).',
            'satuan.exists' => 'Satuan ini belum terdaftar di master data Satuan.',
            'satuan_kemasan.exists' => 'Satuan jual ini belum terdaftar di master data Satuan Jual.',
            'satuan_kemasan.required_with' => 'Isi kemasan wajib diisi kalau nama kemasan diisi.',
            'isi_kemasan.required_with' => 'Nama kemasan wajib diisi kalau isi kemasan diisi.',
            'kategori_id.required' => 'Kategori wajib dipilih.',
            'kategori_id.exists' => 'Kategori ini tidak ditemukan.',
            'supplier_id.required' => 'Supplier wajib dipilih.',
            'supplier_id.exists' => 'Supplier ini tidak ditemukan.',
        ]);

        // Kolom teks `kategori` disimpan sebagai salinan tampilan supaya
        // laporan per-kategori dan pencarian lama tetap bekerja.
        $data['kategori'] = Kategori::find($data['kategori_id'])?->nama;

        // Sama untuk satuan: kolom ID adalah sumber kebenaran, kolom teks
        // (`satuan`, `satuan_kemasan`) tetap diisi sebagai salinan tampilan
        // agar struk/laporan lama dan pembaca yang belum dimigrasi tetap
        // terbaca walau satuan kelak dihapus dari master data.
        $satuanId = (int) $data['satuan'];
        $data['satuan'] = Satuan::find($satuanId)?->nama ?? 'pcs';
        $data['satuan_id'] = $satuanId;

        $kemasanId = isset($data['satuan_kemasan']) ? (int) $data['satuan_kemasan'] : null;
        $data['satuan_kemasan'] = $kemasanId !== null
            ? SatuanKemasan::find($kemasanId)?->nama
            : null;
        $data['satuan_kemisan_id'] = $kemasanId;

        return $data;
    }
}
