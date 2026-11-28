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
 * Master data sederhana: kategori, satuan (+ kemasan), kategori keuangan.
 *
 * Tiga tabel ini struktur dan perawatannya sama persis (nama unik,
 * tambah/ubah/hapus), jadi satu controller suffice. Yang membedakan
 * hanya cara kode barangnya dibuat:
 *
 * - Kategori punya "Kode Barang" 3 karakter (mis. "AAA") yang jadi
 *   prefiks Kode Barang produk ("AAA-001").
 * - Satuan dan Satuan Kemasan tidak punya kode; identitasnya namanya.
 *
 * Kenapa halaman-halaman ini perlu ada: sebelumnya opsi kategori dan
 * satuan ditulis bebas sebagai teks di form produk. Satu produk bisa
 * punya kategori "Makanan" dan produk lain "makanan " (ada spasi),
 * sehingga laporan per-kategori terpecah dan filter tidak akurat.
 */
class MasterDataController extends Controller
{
    public function kategori(Request $request)
    {
        $daftar = Kategori::withCount('produk')
            ->orderBy('nama')
            ->paginate(25)
            ->withQueryString();

        return view('master.kategori', [
            'daftar' => $daftar,
            'cari' => trim((string) $request->get('cari', '')),
        ]);
    }

    public function simpanKategori(Request $request)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('kategoris', 'nama'),
            ],
            'kode_barang' => [
                'nullable', 'string', 'min:3', 'max:3',
                'regex:/^[A-Za-z0-9]{3}$/',
                Rule::unique('kategoris', 'kode_barang'),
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

        Kategori::create([
            'nama' => huruf_awal_besar($data['nama']),
            'kode_barang' => $kode,
        ]);

        return redirect()
            ->route('master.kategori')
            ->with('success', "Kategori '{$data['nama']}' berhasil ditambahkan.");
    }

    public function ubahKategori(Request $request, Kategori $kategori)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('kategoris', 'nama')->ignore($kategori->id),
            ],
            'kode_barang' => [
                'nullable', 'string', 'min:3', 'max:3',
                'regex:/^[A-Za-z0-9]{3}$/',
                Rule::unique('kategoris', 'kode_barang')->ignore($kategori->id),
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

        return redirect()
            ->route('master.kategori')
            ->with('success', "Kategori '{$kategori->nama}' berhasil diperbarui.");
    }

    public function hapusKategori(Kategori $kategori)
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

        return redirect()
            ->route('master.kategori')
            ->with('success', "Kategori '{$nama}' berhasil dihapus.{$catatan}");
    }

    public function satuan(Request $request)
    {
        // Dua daftar di satu laman: satuan dasar dan satuan kemasan. Nama
        // halaman paginasi dibedakan supaya menggulir satu daftar tidak
        // menggeser daftar lainnya.
        $daftar = Satuan::orderBy('nama')->paginate(25, ['*'], 'pageSatuan')->withQueryString();
        $daftarKemasan = SatuanKemasan::orderBy('nama')->paginate(25, ['*'], 'pageKemasan')->withQueryString();

        return view('master.satuan', [
            'daftar' => $daftar,
            'daftarKemasan' => $daftarKemasan,
            'cari' => trim((string) $request->get('cari', '')),
        ]);
    }

    /**
     * Satu pasang aksi untuk satuan dasar dan satuan kemasan.
     *
     * Keduanya sudah digabung di satu laman, jadi form kemasan mengirim
     * `tipe=kemasan` dan aksi ini memilih tabel yang tepat. Rute
     * satuan-kemasan tersendiri dihapus supaya tidak ada dua pintu untuk
     * data yang sama.
     */
    public function simpanSatuan(Request $request)
    {
        if ($request->input('tipe') === 'kemasan') {
            $data = $request->validate([
                'nama' => ['required', 'string', 'max:50', Rule::unique('satuan_kemisans', 'nama')],
            ], [
                'nama.unique' => 'Satuan kemasan ini sudah ada.',
            ]);

            SatuanKemasan::create(['nama' => huruf_awal_besar($data['nama'])]);

            return redirect()
                ->route('master.satuan')
                ->with('success', "Satuan kemasan '{$data['nama']}' berhasil ditambahkan.");
        }

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:50', Rule::unique('satuans', 'nama')],
        ], [
            'nama.unique' => 'Satuan ini sudah ada.',
        ]);

        Satuan::create(['nama' => huruf_awal_besar($data['nama'])]);

        return redirect()
            ->route('master.satuan')
            ->with('success', "Satuan '{$data['nama']}' berhasil ditambahkan.");
    }

    public function ubahSatuan(Request $request, int $id)
    {
        if ($request->input('tipe') === 'kemasan') {
            $satuanKemasan = SatuanKemasan::findOrFail($id);
            $data = $request->validate([
                'nama' => [
                    'required', 'string', 'max:50',
                    Rule::unique('satuan_kemisans', 'nama')->ignore($satuanKemasan->id),
                ],
            ], [
                'nama.unique' => 'Satuan kemasan ini sudah ada.',
            ]);

            $satuanKemasan->update(['nama' => huruf_awal_besar($data['nama'])]);

            return redirect()
                ->route('master.satuan')
                ->with('success', "Satuan kemasan '{$satuanKemasan->nama}' berhasil diperbarui.");
        }

        $satuan = Satuan::findOrFail($id);
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique('satuans', 'nama')->ignore($satuan->id),
            ],
        ], [
            'nama.unique' => 'Satuan ini sudah ada.',
        ]);

        $satuan->update(['nama' => huruf_awal_besar($data['nama'])]);

        return redirect()
            ->route('master.satuan')
            ->with('success', "Satuan '{$satuan->nama}' berhasil diperbarui.");
    }

    public function hapusSatuan(Request $request, int $id)
    {
        if ($request->input('tipe') === 'kemasan') {
            $satuanKemasan = SatuanKemasan::findOrFail($id);
            $nama = $satuanKemasan->nama;
            $satuanKemasan->delete();

            return redirect()
                ->route('master.satuan')
                ->with('success', "Satuan kemasan '{$nama}' berhasil dihapus.");
        }

        $satuan = Satuan::findOrFail($id);
        $nama = $satuan->nama;

        // Produk yang memakainya tidak ikut terhapus; kolom satuan di
        // produk tetap berisi nama satuan lamanya (produk masih punya
        // satuan yang valid).
        $satuan->delete();

        return redirect()
            ->route('master.satuan')
            ->with('success', "Satuan '{$nama}' berhasil dihapus.");
    }

    public function kategoriPengeluaran(Request $request)
    {
        return view('master.kategori-keuangan', [
            'daftar' => KategoriPengeluaran::withCount('pengeluaran')
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => trim((string) $request->get('cari', '')),
            'judul' => 'Kategori Pengeluaran',
            'prefix' => 'master.kategori-pengeluaran',
            'pakaiPrive' => true,
        ]);
    }

    public function simpanKategoriPengeluaran(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('kategori_pengeluarans', 'nama')],
        ], [
            'nama.unique' => 'Kategori pengeluaran ini sudah ada.',
        ]);

        KategoriPengeluaran::create([
            'nama' => huruf_awal_besar($data['nama']),
            // Prive bukan pilihan bebas: hanya kategori bernama "prive".
            'adalah_prive' => strtolower($data['nama']) === 'prive',
        ]);

        return redirect()
            ->route('master.kategori-pengeluaran')
            ->with('success', "Kategori pengeluaran '{$data['nama']}' berhasil ditambahkan.");
    }

    public function ubahKategoriPengeluaran(Request $request, KategoriPengeluaran $kategoriPengeluaran)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:60',
                Rule::unique('kategori_pengeluarans', 'nama')->ignore($kategoriPengeluaran->id),
            ],
        ], [
            'nama.unique' => 'Kategori pengeluaran ini sudah ada.',
        ]);

        $kategoriPengeluaran->update([
            'nama' => huruf_awal_besar($data['nama']),
            'adalah_prive' => strtolower($data['nama']) === 'prive',
        ]);

        return redirect()
            ->route('master.kategori-pengeluaran')
            ->with('success', "Kategori pengeluaran '{$kategoriPengeluaran->nama}' berhasil diperbarui.");
    }

    public function hapusKategoriPengeluaran(KategoriPengeluaran $kategoriPengeluaran)
    {
        $nama = $kategoriPengeluaran->nama;

        // Pengeluaran lama tetap ada; kategori_id jadi kosong dan kolom
        // teks `kategori` tetap menyimpan nama lamanya sebagai tampilan.
        $kategoriPengeluaran->delete();

        return redirect()
            ->route('master.kategori-pengeluaran')
            ->with('success', "Kategori pengeluaran '{$nama}' berhasil dihapus.");
    }

    public function kategoriPemasukan(Request $request)
    {
        return view('master.kategori-keuangan', [
            'daftar' => KategoriPemasukan::withCount('pemasukan')
                ->orderBy('nama')
                ->paginate(25)
                ->withQueryString(),
            'cari' => trim((string) $request->get('cari', '')),
            'judul' => 'Kategori Pemasukan',
            'prefix' => 'master.kategori-pemasukan',
            'pakaiPrive' => false,
        ]);
    }

    public function simpanKategoriPemasukan(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('kategori_pemasukans', 'nama')],
        ], [
            'nama.unique' => 'Kategori pemasukan ini sudah ada.',
        ]);

        KategoriPemasukan::create(['nama' => huruf_awal_besar($data['nama'])]);

        return redirect()
            ->route('master.kategori-pemasukan')
            ->with('success', "Kategori pemasukan '{$data['nama']}' berhasil ditambahkan.");
    }

    public function ubahKategoriPemasukan(Request $request, KategoriPemasukan $kategoriPemasukan)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:60',
                Rule::unique('kategori_pemasukans', 'nama')->ignore($kategoriPemasukan->id),
            ],
        ], [
            'nama.unique' => 'Kategori pemasukan ini sudah ada.',
        ]);

        $kategoriPemasukan->update(['nama' => huruf_awal_besar($data['nama'])]);

        return redirect()
            ->route('master.kategori-pemasukan')
            ->with('success', "Kategori pemasukan '{$kategoriPemasukan->nama}' berhasil diperbarui.");
    }

    public function hapusKategoriPemasukan(KategoriPemasukan $kategoriPemasukan)
    {
        $nama = $kategoriPemasukan->nama;
        $kategoriPemasukan->delete();

        return redirect()
            ->route('master.kategori-pemasukan')
            ->with('success', "Kategori pemasukan '{$nama}' berhasil dihapus.");
    }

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
     * Validasi bersama untuk tambah & ubah metode bayar.
     *
     * @return array<string, mixed>
     */
    private function validasiMetodeBayar(Request $request, ?MetodeBayar $metodeBayar = null): array
    {
        $aturan = [
            'nama' => [
                'required', 'string', 'max:50',
                Rule::unique('metode_bayars', 'nama')->ignore($metodeBayar?->id),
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
                Rule::unique('metode_bayars', 'kode'),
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
