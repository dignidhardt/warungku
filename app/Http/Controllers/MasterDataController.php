<?php

namespace App\Http\Controllers;

use App\Models\Kategori;
use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\MetodeBayar;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Master data sederhana: kategori, satuan (jual/beli), kategori keuangan.
 *
 * Tabel-tabel ini struktur dan perawatannya sama (nama unik,
 * tambah/ubah/hapus), jadi satu controller suffice. Yang membedakan
 * hanya cara kode barangnya dibuat:
 *
 * - Kategori punya "Kode Barang" 3 karakter (mis. "AAA") yang jadi
 *   prefiks Kode Barang produk ("AAA-001").
 * - Satuan dan Satuan Kemasan tidak punya kode; identitasnya namanya.
 *
 * Laman satuan dipecah dua mengikuti istilah warung:
 * - **Satuan Jual** = `satuan_kemisans` (karung, dus, renceng — yang
 *   dipakai saat menjual).
 * - **Satuan Beli** = `satuans` (pcs, kg, liter — satuan dasar yang
 *   dipakai saat membeli dan menyimpan stok).
 *
 * Aksi simpan/ubah/hapus menjawab JSON saat dipanggil AJAX (tabel inline
 * memakai fetch) dan tetap redirect biasa untuk submit form tanpa JS.
 */
class MasterDataController extends Controller
{
    /**
     * Laman gabungan "Data Warung": satu container berisi tautan ke tujuh
     * laman master data. Sidebar hanya menampilkan satu tombol, bukan tujuh.
     */
    public function dataWarung()
    {
        $daftar = [
            ['label' => 'Kategori Produk', 'rute' => 'master.kategori', 'ket' => 'Opsi kategori & Kode Barang produk'],
            ['label' => 'Kategori Pengeluaran', 'rute' => 'master.kategori-pengeluaran', 'ket' => 'Opsi kategori biaya & prive'],
            ['label' => 'Kategori Pemasukan', 'rute' => 'master.kategori-pemasukan', 'ket' => 'Opsi kategori uang masuk'],
            ['label' => 'Satuan Jual', 'rute' => 'master.satuan-jual', 'ket' => 'Kemasan saat menjual (dus, karung)'],
            ['label' => 'Satuan Beli', 'rute' => 'master.satuan-beli', 'ket' => 'Satuan dasar saat membeli (pcs, kg)'],
            ['label' => 'Metode Bayar', 'rute' => 'master.metode-bayar', 'ket' => 'Tunai, QRIS, dan metode custom'],
            ['label' => 'Pemasok', 'rute' => 'master.supplier', 'ket' => 'Daftar supplier barang dagangan'],
        ];

        return view('master.data-warung', ['daftar' => $daftar]);
    }

    public function kategori(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        $daftar = Kategori::withCount('produk')
            ->when($cari !== '', function ($query) use ($cari) {
                $query->where('nama', 'like', '%'.$cari.'%');
            })
            ->orderBy('nama')
            ->paginate(25)
            ->withQueryString();

        return view('master.kategori', [
            'daftar' => $daftar,
            'cari' => $cari,
        ]);
    }

    public function simpanKategori(Request $request)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('kategoris', 'nama')->where('warung_id', currentWarung()?->getKey()),
            ],
            'kode_barang' => [
                'nullable', 'string', 'min:3', 'max:3',
                'regex:/^[A-Za-z0-9]{3}$/',
                Rule::unique('kategoris', 'kode_barang')->where('warung_id', currentWarung()?->getKey()),
            ],
        ], [
            'kode_barang.regex' => 'Kode Barang harus 3 karakter (angka dan huruf), mis. AAA.',
            'kode_barang.min' => 'Kode Barang harus 3 karakter.',
            'kode_barang.max' => 'Kode Barang harus 3 karakter.',
            'nama.unique' => 'Kategori dengan nama ini sudah ada.',
            'kode_barang.unique' => 'Kode Barang ini sudah dipakai kategori lain.',
        ]);

        $kode = strtoupper(trim((string) ($data['kode_barang'] ?? '')));

        // Kode Barang kosong -> buat otomatis dari nama (3 huruf pertama).
        if ($kode === '') {
            $kode = $this->kodeKategoriOtomatis($data['nama']);
        }

        $kategori = Kategori::create([
            'nama' => huruf_awal_besar($data['nama']),
            'kode_barang' => $kode,
        ]);

        return $this->jawab($request, 'master.kategori', "Kategori '{$kategori->nama}' berhasil ditambahkan.", [
            'item' => ['id' => $kategori->id, 'nama' => $kategori->nama, 'kode_barang' => $kategori->kode_barang],
        ]);
    }

    public function ubahKategori(Request $request, Kategori $kategori)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('kategoris', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($kategori->id),
            ],
            'kode_barang' => [
                'nullable', 'string', 'min:3', 'max:3',
                'regex:/^[A-Za-z0-9]{3}$/',
                Rule::unique('kategoris', 'kode_barang')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($kategori->id),
            ],
        ], [
            'kode_barang.regex' => 'Kode Barang harus 3 karakter (angka dan huruf), mis. AAA.',
            'nama.unique' => 'Kategori dengan nama ini sudah ada.',
            'kode_barang.unique' => 'Kode Barang ini sudah dipakai kategori lain.',
        ]);

        $kode = strtoupper(trim((string) ($data['kode_barang'] ?? '')));

        $kategori->update([
            'nama' => huruf_awal_besar($data['nama']),
            'kode_barang' => $kode !== '' ? $kode : $kategori->kode_barang,
        ]);

        return $this->jawab($request, 'master.kategori', "Kategori '{$kategori->nama}' berhasil diperbarui.", [
            'item' => ['id' => $kategori->id, 'nama' => $kategori->nama, 'kode_barang' => $kategori->kode_barang],
        ]);
    }

    public function hapusKategori(Request $request, Kategori $kategori)
    {
        $nama = $kategori->nama;
        $jumlahProduk = $kategori->produk()->count();

        // Produk tidak ikut terhapus: foreign key-nya nullOnDelete, jadi
        // produk tetap ada tapi kategorinya kosong. Hapus kategori tidak
        // boleh membuat produk hilang.
        $kategori->delete();

        $catatan = $jumlahProduk > 0
            ? " {$jumlahProduk} produk yang memakainya jadi tanpa kategori."
            : '';

        return $this->jawab($request, 'master.kategori', "Kategori '{$nama}' berhasil dihapus.{$catatan}");
    }

    /* ---------------- Satuan Jual (satuan kemasan) ---------------- */

    public function satuanJual(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        return view('master.satuan-jual', [
            'daftar' => SatuanKemasan::query()
                ->when($cari !== '', fn ($q) => $q->where('nama', 'like', "%{$cari}%"))
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => $cari,
        ]);
    }

    public function simpanSatuanJual(Request $request)
    {
        return $this->simpanSatuanKe($request, true, 'master.satuan-jual');
    }

    public function ubahSatuanJual(Request $request, int $id)
    {
        return $this->ubahSatuanKe($request, $id, true, 'master.satuan-jual');
    }

    public function hapusSatuanJual(Request $request, int $id)
    {
        return $this->hapusSatuanKe($request, $id, true, 'master.satuan-jual');
    }

    /* ---------------- Satuan Beli (satuan dasar) ---------------- */

    public function satuanBeli(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        return view('master.satuan-beli', [
            'daftar' => Satuan::query()
                ->when($cari !== '', fn ($q) => $q->where('nama', 'like', "%{$cari}%"))
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => $cari,
        ]);
    }

    public function simpanSatuanBeli(Request $request)
    {
        return $this->simpanSatuanKe($request, false, 'master.satuan-beli');
    }

    public function ubahSatuanBeli(Request $request, int $id)
    {
        return $this->ubahSatuanKe($request, $id, false, 'master.satuan-beli');
    }

    public function hapusSatuanBeli(Request $request, int $id)
    {
        return $this->hapusSatuanKe($request, $id, false, 'master.satuan-beli');
    }

    /*
     * Alias lama (`master.satuan.*`) tetap hidup supaya tautan dan
     * pemanggil lama tidak mati. Tipe tetap dibaca dari input `tipe`
     * (kemasan/dasar) seperti sebelumnya, dan jawabannya diarahkan
     * langsung ke laman barunya (bukan lewat `master.satuan` yang kini
     * sendiri berupa redirect, agar tidak terjadi redirect ganda).
     */
    public function simpanSatuan(Request $request)
    {
        $kemasan = $request->input('tipe') === 'kemasan';

        return $this->simpanSatuanKe($request, $kemasan, $kemasan ? 'master.satuan-jual' : 'master.satuan-beli');
    }

    public function ubahSatuan(Request $request, int $id)
    {
        $kemasan = $request->input('tipe') === 'kemasan';

        return $this->ubahSatuanKe($request, $id, $kemasan, $kemasan ? 'master.satuan-jual' : 'master.satuan-beli');
    }

    public function hapusSatuan(Request $request, int $id)
    {
        $kemasan = $request->input('tipe') === 'kemasan';

        return $this->hapusSatuanKe($request, $id, $kemasan, $kemasan ? 'master.satuan-jual' : 'master.satuan-beli');
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function simpanSatuanKe(Request $request, bool $kemasan, string $rute)
    {
        $tabel = $kemasan ? 'satuan_kemisans' : 'satuans';
        $istilah = $kemasan ? 'Satuan jual' : 'Satuan beli';

        // Normalisasi DULU, baru validasi unique. "karung" dan "Karung"
        // adalah nama yang sama bagi warung, tapi Rule::unique membandingkan
        // apa adanya (di SQLite case-sensitive): tanpa langkah ini varian
        // huruf lolos validasi lalu gagal saat INSERT (500).
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique($tabel, 'nama')->where('warung_id', currentWarung()?->getKey()),
            ],
        ], [
            'nama.unique' => "{$istilah} dengan nama ini sudah ada.",
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $model = $kemasan ? SatuanKemasan::create(['nama' => $data['nama']])
            : Satuan::create(['nama' => $data['nama']]);

        return $this->jawab($request, $rute, "{$istilah} '{$model->nama}' berhasil ditambahkan.", [
            'item' => ['id' => $model->id, 'nama' => $model->nama],
        ]);
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function ubahSatuanKe(Request $request, int $id, bool $kemasan, string $rute)
    {
        $model = $kemasan ? SatuanKemasan::findOrFail($id) : Satuan::findOrFail($id);
        $tabel = $kemasan ? 'satuan_kemisans' : 'satuans';
        $istilah = $kemasan ? 'Satuan jual' : 'Satuan beli';

        // Sama seperti simpan: normalisasi dulu supaya unique membandingkan
        // nilai yang benar-benar akan disimpan.
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique($tabel, 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($model->id),
            ],
        ], [
            'nama.unique' => "{$istilah} dengan nama ini sudah ada.",
            'nama.required' => 'Nama wajib diisi.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $model->update(['nama' => $data['nama']]);

        return $this->jawab($request, $rute, "{$istilah} '{$model->nama}' berhasil diperbarui.", [
            'item' => ['id' => $model->id, 'nama' => $model->nama],
        ]);
    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function hapusSatuanKe(Request $request, int $id, bool $kemasan, string $rute)
    {
        $model = $kemasan ? SatuanKemasan::findOrFail($id) : Satuan::findOrFail($id);
        $istilah = $kemasan ? 'Satuan jual' : 'Satuan beli';
        $nama = $model->nama;

        // Produk yang memakainya tidak ikut terhapus: FK nullOnDelete, dan
        // kolom teks lama tetap menyimpan nama satuan sebagai tampilan.
        $model->delete();

        return $this->jawab($request, $rute, "{$istilah} '{$nama}' berhasil dihapus.", [
            'id' => $id,
        ]);
    }

    /* ---------------- Kategori pengeluaran ---------------- */

    public function kategoriPengeluaran(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        return view('master.kategori-keuangan', [
            'daftar' => KategoriPengeluaran::query()
                ->when($cari !== '', fn ($q) => $q->where('nama', 'like', "%{$cari}%"))
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => $cari,
            'judul' => 'Kategori Pengeluaran',
            'prefix' => 'master.kategori-pengeluaran',
            'pakaiPrive' => true,
        ]);
    }

    public function simpanKategoriPengeluaran(Request $request)
    {
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('kategori_pengeluarans', 'nama')->where('warung_id', currentWarung()?->getKey())],
        ], [
            'nama.unique' => 'Kategori pengeluaran ini sudah ada.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $kategori = KategoriPengeluaran::create([
            'nama' => $data['nama'],
            // Prive bukan pilihan bebas: hanya kategori bernama "prive".
            'adalah_prive' => strtolower($data['nama']) === 'prive',
        ]);

        return $this->jawab($request, 'master.kategori-pengeluaran', "Kategori pengeluaran '{$kategori->nama}' berhasil ditambahkan.", [
            'item' => ['id' => $kategori->id, 'nama' => $kategori->nama, 'prive' => (bool) $kategori->adalah_prive],
        ]);
    }

    public function ubahKategoriPengeluaran(Request $request, KategoriPengeluaran $kategoriPengeluaran)
    {
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:60',
                Rule::unique('kategori_pengeluarans', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($kategoriPengeluaran->id),
            ],
        ], [
            'nama.unique' => 'Kategori pengeluaran ini sudah ada.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $kategoriPengeluaran->update([
            'nama' => $data['nama'],
            'adalah_prive' => strtolower($data['nama']) === 'prive',
        ]);

        return $this->jawab($request, 'master.kategori-pengeluaran', "Kategori pengeluaran '{$kategoriPengeluaran->nama}' berhasil diperbarui.", [
            'item' => ['id' => $kategoriPengeluaran->id, 'nama' => $kategoriPengeluaran->nama, 'prive' => (bool) $kategoriPengeluaran->adalah_prive],
        ]);
    }

    public function hapusKategoriPengeluaran(Request $request, KategoriPengeluaran $kategoriPengeluaran)
    {
        $nama = $kategoriPengeluaran->nama;

        // Pengeluaran lama tetap ada; kategori_id jadi kosong dan kolom
        // teks `kategori` tetap menyimpan nama lamanya sebagai tampilan.
        $kategoriPengeluaran->delete();

        return $this->jawab($request, 'master.kategori-pengeluaran', "Kategori pengeluaran '{$nama}' berhasil dihapus.", [
            'id' => $kategoriPengeluaran->id,
        ]);
    }

    /* ---------------- Kategori pemasukan ---------------- */

    public function kategoriPemasukan(Request $request)
    {
        $cari = trim((string) $request->get('cari', ''));

        return view('master.kategori-keuangan', [
            'daftar' => KategoriPemasukan::query()
                ->when($cari !== '', fn ($q) => $q->where('nama', 'like', "%{$cari}%"))
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => $cari,
            'judul' => 'Kategori Pemasukan',
            'prefix' => 'master.kategori-pemasukan',
            'pakaiPrive' => false,
        ]);
    }

    public function simpanKategoriPemasukan(Request $request)
    {
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('kategori_pemasukans', 'nama')->where('warung_id', currentWarung()?->getKey())],
        ], [
            'nama.unique' => 'Kategori pemasukan ini sudah ada.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $kategori = KategoriPemasukan::create(['nama' => $data['nama']]);

        return $this->jawab($request, 'master.kategori-pemasukan', "Kategori pemasukan '{$kategori->nama}' berhasil ditambahkan.", [
            'item' => ['id' => $kategori->id, 'nama' => $kategori->nama, 'prive' => false],
        ]);
    }

    public function ubahKategoriPemasukan(Request $request, KategoriPemasukan $kategoriPemasukan)
    {
        $this->normalisasiNama($request);

        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:60',
                Rule::unique('kategori_pemasukans', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($kategoriPemasukan->id),
            ],
        ], [
            'nama.unique' => 'Kategori pemasukan ini sudah ada.',
            'nama.max' => 'Nama terlalu panjang.',
        ]);

        $kategoriPemasukan->update(['nama' => $data['nama']]);

        return $this->jawab($request, 'master.kategori-pemasukan', "Kategori pemasukan '{$kategoriPemasukan->nama}' berhasil diperbarui.", [
            'item' => ['id' => $kategoriPemasukan->id, 'nama' => $kategoriPemasukan->nama, 'prive' => false],
        ]);
    }

    public function hapusKategoriPemasukan(Request $request, KategoriPemasukan $kategoriPemasukan)
    {
        $nama = $kategoriPemasukan->nama;
        $kategoriPemasukan->delete();

        return $this->jawab($request, 'master.kategori-pemasukan', "Kategori pemasukan '{$nama}' berhasil dihapus.", [
            'id' => $kategoriPemasukan->id,
        ]);
    }

    /* ---------------- Metode bayar ---------------- */

    public function metodeBayar(Request $request)
    {
        return view('master.metode-bayar', [
            // Default (QRIS) tampil paling depan, lalu Tunai, baru metode
            // custom. Hanya metode terkunci yang tidak punya aksi.
            'daftar' => MetodeBayar::orderByDesc('is_default')
                ->orderBy('id')
                ->paginate(25)
                ->withQueryString(),
            'cari' => trim((string) $request->get('cari', '')),
        ]);
    }

    public function simpanMetodeBayar(Request $request)
    {
        $data = $this->validasiMetodeBayar($request);

        MetodeBayar::create([
            'nama' => huruf_awal_besar($data['nama']),
            'kode' => $this->kodeMetodeUnik($data['kode'] ?? null, $data['nama']),
            'tipe' => $data['tipe'] ?? MetodeBayar::TIPE_TUNAI,
            'deskripsi' => $data['deskripsi'] ?? null,
            'gambar' => $this->simpanGambar($request),
            'aktif' => true,
            'is_default' => false,
        ]);

        return redirect()
            ->route('master.metode-bayar')
            ->with('success', "Metode bayar '{$data['nama']}' berhasil ditambahkan.");
    }

    public function ubahMetodeBayar(Request $request, MetodeBayar $metodeBayar)
    {
        if ($metodeBayar->terkunci) {
            return redirect()
                ->route('master.metode-bayar')
                ->with('error', 'Metode pembayaran default terkunci dan tidak bisa diubah.');
        }

        $data = $this->validasiMetodeBayar($request, $metodeBayar);

        // Kode sengaja tidak diubah: transaksi lama menyimpan kode ini.
        $perubahan = [
            'nama' => huruf_awal_besar($data['nama']),
            'tipe' => $data['tipe'] ?? $metodeBayar->tipe,
            'deskripsi' => $data['deskripsi'] ?? null,
        ];

        $gambarBaru = $this->simpanGambar($request);

        if ($gambarBaru !== null) {
            $this->hapusGambar($metodeBayar->gambar);
            $perubahan['gambar'] = $gambarBaru;
        } elseif ($request->boolean('hapus_gambar')) {
            // Checkbox "Hapus gambar" di modal edit: kosongkan kolom gambar.
            $this->hapusGambar($metodeBayar->gambar);
            $perubahan['gambar'] = null;
        }

        $metodeBayar->update($perubahan);

        return redirect()
            ->route('master.metode-bayar')
            ->with('success', "Metode bayar '{$metodeBayar->nama}' berhasil diperbarui.");
    }

    public function toggleMetodeBayar(MetodeBayar $metodeBayar)
    {
        if ($metodeBayar->terkunci) {
            return redirect()
                ->route('master.metode-bayar')
                ->with('error', 'Metode pembayaran default selalu aktif dan tidak bisa diubah.');
        }

        $metodeBayar->update(['aktif' => ! $metodeBayar->aktif]);

        $status = $metodeBayar->aktif ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('master.metode-bayar')
            ->with('success', "Metode bayar '{$metodeBayar->nama}' {$status}.");
    }

    public function hapusMetodeBayar(MetodeBayar $metodeBayar)
    {
        if ($metodeBayar->terkunci) {
            return redirect()
                ->route('master.metode-bayar')
                ->with('error', 'Metode pembayaran default tidak bisa dihapus.');
        }

        // Tunai adalah metode dasar yang selalu harus ada.
        if ($metodeBayar->kode === 'tunai') {
            return redirect()
                ->route('master.metode-bayar')
                ->with('error', 'Metode Tunai tidak bisa dihapus.');
        }

        $nama = $metodeBayar->nama;
        $this->hapusGambar($metodeBayar->gambar);
        $metodeBayar->delete();

        return redirect()
            ->route('master.metode-bayar')
            ->with('success', "Metode bayar '{$nama}' berhasil dihapus. Transaksi lama tetap terbaca.");
    }

    /**
     * Jawaban seragam untuk aksi master data: JSON saat AJAX, redirect saat
     * submit form biasa.
     *
     * @param  array<string, mixed>  $data
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    private function jawab(Request $request, string $rute, string $pesan, array $data = [])
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'success' => true,
                'message' => $pesan,
            ], $data));
        }

        return redirect()->route($rute)->with('success', $pesan);
    }

    /**
     * Validasi bersama untuk tambah & ubah metode bayar.
     *
     * @return array<string, mixed>
     */
    private function validasiMetodeBayar(Request $request, ?MetodeBayar $metodeBayar = null): array
    {
        $aturan = [
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique('metode_bayars', 'nama')
                    ->where('warung_id', currentWarung()?->getKey())
                    ->ignore($metodeBayar?->id),
            ],
            'tipe' => ['nullable', Rule::in([MetodeBayar::TIPE_TUNAI, MetodeBayar::TIPE_QRIS])],
            'deskripsi' => ['nullable', 'string', 'max:255'],
            'gambar' => ['nullable', 'image', 'max:2048'],
            'hapus_gambar' => ['nullable', 'boolean'],
        ];

        // Kolom kode tidak tampil di UI. Bila tetap dikirim (mis. klien lama),
        // nilainya dipakai; kalau tidak, dibuat otomatis dari nama.
        if ($metodeBayar === null) {
            $aturan['kode'] = [
                'nullable', 'string', 'max:20', 'regex:/^[a-z0-9_-]+$/',
                Rule::unique('metode_bayars', 'kode')->where('warung_id', currentWarung()?->getKey()),
            ];
        }

        return $request->validate($aturan, [
            'nama.unique' => 'Metode bayar dengan nama ini sudah ada.',
            'kode.unique' => 'Kode metode ini sudah dipakai.',
            'kode.regex' => 'Kode hanya boleh huruf kecil, angka, garis bawah, atau tanda hubung.',
            'gambar.image' => 'Gambar harus berupa file gambar.',
            'gambar.max' => 'Gambar maksimal 2MB.',
            'tipe.in' => 'Metode bayar harus Tunai atau QRIS.',
        ]);
    }

    /**
     * Kode metode: pakai kiriman klien bila ada, kalau tidak slug unik dari
     * nama (mis. "Kartu Debit" -> "kartu-debit", bentrok -> "kartu-debit-2").
     */
    private function kodeMetodeUnik(?string $kode, string $nama): string
    {
        if ($kode !== null && trim($kode) !== '') {
            return Str::lower(trim($kode));
        }

        $dasar = Str::slug($nama) ?: 'metode';
        $kode = $dasar;
        $urut = 2;

        while (MetodeBayar::where('kode', $kode)->exists()) {
            $kode = $dasar.'-'.$urut;
            $urut++;
        }

        return $kode;
    }

    /**
     * Simpan gambar QRIS ke disk public ("metode-bayar/") dan kembalikan
     * path relatifnya. Null bila tidak ada file yang diunggah.
     */
    private function simpanGambar(Request $request): ?string
    {
        if (! $request->hasFile('gambar')) {
            return null;
        }

        return $request->file('gambar')->store('metode-bayar', 'public');
    }

    private function hapusGambar(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Tulis ulang input `nama` dengan bentuk normalnya (huruf awal besar)
     * sebelum validasi, supaya aturan unique membandingkan nilai yang
     * benar-benar akan disimpan dan varian huruf dijawab 422 yang ramah,
     * bukan 500 dari pelanggaran unique index.
     */
    private function normalisasiNama(Request $request): void
    {
        if ($request->filled('nama') && is_string($request->input('nama'))) {
            $request->merge(['nama' => huruf_awal_besar($request->input('nama'))]);
        }
    }

    /**
     * Kode Barang 3 karakter dari nama kategori.
     *
     * Coba 3 huruf/angka pertama dari nama. Kalau tidak menghasilkan 3
     * karakter atau sudah dipakai, lanjut ke urutan AAA, AAB, AAC, ...
     */
    private function kodeKategoriOtomatis(string $nama): string
    {
        $huruf = Str::upper(Str::of($nama)->replaceMatches('/[^A-Za-z0-9]/', '')->substr(0, 3));

        if (strlen($huruf) === 3 && ! Kategori::where('kode_barang', $huruf)->exists()) {
            return $huruf;
        }

        return $this->kodeKategoriBerikutnya();
    }

    private function kodeKategoriBerikutnya(): string
    {
        $huruf = range('A', 'Z');

        for ($a = 0; $a < 26; $a++) {
            for ($b = 0; $b < 26; $b++) {
                for ($c = 0; $c < 26; $c++) {
                    $kode = $huruf[$a].$huruf[$b].$huruf[$c];

                    if (! Kategori::where('kode_barang', $kode)->exists()) {
                        return $kode;
                    }
                }
            }
        }

        return 'ZZ'.random_int(0, 9);
    }
}
