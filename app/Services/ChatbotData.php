<?php

namespace App\Services;

use App\Models\Warung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alat baca-data chatbot: skema tools OpenAI + eksekutor read-only.
 *
 * Semua query dipaksa ke warung aktif lewat `where warung_id` di SQL
 * (bukan filter PHP sesudah fetch). `baca_tabel` HANYA boleh membaca
 * whitelist di bawah; tabel sensitif (password, token, OTP) tidak pernah
 * terpilih karena kolom output `users`/`penggunas`/`warungs` dipilih
 * eksplisit lewat `select([...])`.
 */
class ChatbotData
{
    /**
     * Peta whitelist `baca_tabel`: tabel => [kolom tanggal|null, kolom cari].
     *
     * `notifikasis` sengaja TIDAK masuk (tidak punya kolom `warung_id`).
     * `users`, `penggunas`, dan `warungs` adalah kasus khusus yang di-query
     * bukan lewat `where warung_id` langsung (lihat `bacaTabel()`).
     *
     * @var array<string, array{tanggal: ?string, cari: list<string>}>
     */
    private const PETA_TABEL = [
        'anggota_warung'       => ['tanggal' => 'created_at', 'cari' => ['peran', 'status']],
        'kategori_pemasukans'  => ['tanggal' => null,         'cari' => ['nama']],
        'kategori_pengeluarans'=> ['tanggal' => null,         'cari' => ['nama']],
        'kategoris'            => ['tanggal' => null,         'cari' => ['nama', 'kode_barang']],
        'login_logs'           => ['tanggal' => 'logged_in_at', 'cari' => ['role', 'ip']],
        'metode_bayars'        => ['tanggal' => null,         'cari' => ['nama', 'kode']],
        'pemasukans'           => ['tanggal' => 'tanggal',    'cari' => ['kategori', 'keterangan']],
        'pembelian_items'      => ['tanggal' => 'created_at', 'cari' => []],
        'pembelians'           => ['tanggal' => 'tanggal',    'cari' => ['nomor_pembelian', 'supplier']],
        'pengeluarans'         => ['tanggal' => 'tanggal',    'cari' => ['kategori', 'keterangan']],
        'qris_orders'          => ['tanggal' => 'created_at', 'cari' => ['nomor_draft', 'status']],
        'retur_items'          => ['tanggal' => 'created_at', 'cari' => ['nama_produk']],
        'returs'               => ['tanggal' => 'tanggal',    'cari' => ['nomor_retur', 'alasan']],
        'satuan_kemisans'      => ['tanggal' => null,         'cari' => ['nama']],
        'satuans'              => ['tanggal' => null,         'cari' => ['nama']],
        'stok'                 => ['tanggal' => null,         'cari' => ['nama_produk', 'barcode', 'kategori']],
        'stok_mutasis'         => ['tanggal' => 'created_at', 'cari' => ['jenis', 'keterangan']],
        'suppliers'            => ['tanggal' => null,         'cari' => ['nama', 'kode', 'telepon', 'email']],
        'transaksis'           => ['tanggal' => 'created_at', 'cari' => ['nomor_transaksi']],
        'tutup_bukus'          => ['tanggal' => 'tanggal',    'cari' => ['catatan']],
        'users'                => ['tanggal' => 'created_at', 'cari' => ['name', 'username', 'email']],
        'penggunas'            => ['tanggal' => 'penggunas.created_at', 'cari' => ['nama', 'telepon', 'email', 'uid']],
        'warungs'              => ['tanggal' => null,         'cari' => ['nama']],
    ];

    /** @var list<string> Kolom output users — tanpa password/google_id/remember_token. */
    private const KOLOM_USERS = ['id', 'name', 'username', 'email', 'role', 'warung_id', 'pengguna_id', 'created_at', 'updated_at'];

    /** @var list<string> Kolom output penggunas — tanpa password/google_id/remember_token. */
    private const KOLOM_PENGGUNAS = ['penggunas.id', 'penggunas.uid', 'penggunas.nama', 'penggunas.telepon', 'penggunas.email', 'penggunas.email_terverifikasi', 'penggunas.created_at', 'penggunas.updated_at'];

    /** @var list<string> Kolom output warungs — tanpa password/google_id. */
    private const KOLOM_WARUNGS = ['id', 'nama', 'telepon', 'email', 'email_terverifikasi', 'aktif', 'created_at', 'updated_at'];

    /**
     * Definisi tools untuk payload chat/completions (style OpenAI).
     *
     * @return list<array<string, mixed>>
     */
    public function tools(): array
    {
        $tabelWhitelist = array_keys(self::PETA_TABEL);

        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'ringkasan_warung',
                    'description' => 'Ringkasan kondisi warung aktif: penjualan hari ini & bulan ini, pengeluaran/pemasukan bulan ini, jumlah produk, stok menipis/habis, jumlah anggota aktif.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => new \stdClass(),
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'laporan_penjualan',
                    'description' => 'Laporan penjualan untuk rentang tanggal: omzet, jumlah transaksi & item, diskon, 10 produk terlaris, total pembelian, pemasukan, pengeluaran. Tanggal format YYYY-MM-DD; kosong = bulan berjalan.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'dari' => ['type' => 'string', 'description' => 'Tanggal mulai YYYY-MM-DD'],
                            'sampai' => ['type' => 'string', 'description' => 'Tanggal akhir YYYY-MM-DD'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'baca_tabel',
                    'description' => 'Baca baris dari satu tabel warung aktif (read-only). Tabel hanya boleh: '.implode(', ', $tabelWhitelist).'.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'tabel' => ['type' => 'string', 'enum' => $tabelWhitelist],
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                            'dari' => ['type' => 'string', 'description' => 'Tanggal mulai YYYY-MM-DD (bila tabel punya kolom tanggal)'],
                            'sampai' => ['type' => 'string', 'description' => 'Tanggal akhir YYYY-MM-DD (bila tabel punya kolom tanggal)'],
                            'kata_kunci' => ['type' => 'string', 'description' => 'Kata kunci pencarian pada kolom teks tabel'],
                        ],
                        'required' => ['tabel'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'tambah_pemasukan',
                    'description' => 'Siapkan draf pemasukan di luar penjualan. Hanya membuat draf; pengguna harus membalas "ya" untuk menyimpan. Data boleh parsial; kekurangan akan ditanyakan.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'kategori_id' => ['type' => 'integer', 'description' => 'Id kategori pemasukan dari baca_tabel kategori_pemasukans'],
                            'tanggal' => ['type' => 'string', 'description' => 'Tanggal YYYY-MM-DD'],
                            'jumlah' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Nominal uang masuk (bulat, minimal 1)'],
                            'keterangan' => ['type' => 'string', 'description' => 'Keterangan singkat (opsional)'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'tambah_pengeluaran',
                    'description' => 'Siapkan draf pengeluaran. Hanya membuat draf; pengguna harus membalas "ya" untuk menyimpan. Data boleh parsial; kekurangan akan ditanyakan.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'kategori_id' => ['type' => 'integer', 'description' => 'Id kategori pengeluaran dari baca_tabel kategori_pengeluarans'],
                            'tanggal' => ['type' => 'string', 'description' => 'Tanggal YYYY-MM-DD'],
                            'jumlah' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Nominal uang keluar (bulat, minimal 1)'],
                            'keterangan' => ['type' => 'string', 'description' => 'Keterangan singkat (opsional)'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'tambah_master',
                    'description' => 'Siapkan draf penambahan master data. Hanya membuat draf; pengguna harus membalas "ya" untuk menyimpan.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'tipe' => [
                                'type' => 'string',
                                'enum' => ['kategori_produk', 'kategori_pengeluaran', 'kategori_pemasukan', 'satuan_jual', 'satuan_beli', 'metode_bayar', 'pemasok'],
                                'description' => 'Jenis master data yang ditambahkan',
                            ],
                            'nama' => ['type' => 'string', 'description' => 'Nama master data'],
                            'kode_barang' => ['type' => 'string', 'description' => 'Kode 3 karakter alfanumerik, opsional untuk kategori_produk'],
                            'telepon' => ['type' => 'string', 'description' => 'Nomor telepon pemasok (opsional)'],
                            'email' => ['type' => 'string', 'description' => 'Email pemasok (opsional)'],
                            'alamat' => ['type' => 'string', 'description' => 'Alamat pemasok (opsional)'],
                            'tipe_metode' => ['type' => 'string', 'enum' => ['tunai', 'qris'], 'description' => 'Tipe metode bayar (opsional)'],
                            'deskripsi' => ['type' => 'string', 'description' => 'Deskripsi metode bayar (opsional)'],
                        ],
                        'required' => ['tipe', 'nama'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'siapkan_chat_pemasok',
                    'description' => 'Siapkan draf pesan WhatsApp ke pemasok. Hanya membuat draf; pengguna harus membalas "ya" untuk mengirim. Hanya untuk pemasok dengan nomor telepon.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'supplier_id' => ['type' => 'integer', 'description' => 'Id pemasok dari baca_tabel suppliers'],
                            'pesan' => ['type' => 'string', 'description' => 'Isi pesan WhatsApp (maksimal 1000 karakter)'],
                        ],
                        'required' => ['supplier_id', 'pesan'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'buat_unduhan',
                    'description' => 'Siapkan draf tautan unduh laporan penjualan (PDF/Excel). Hanya membuat draf; pengguna harus membalas "ya" untuk mendapat tautan.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'format' => ['type' => 'string', 'enum' => ['pdf', 'excel'], 'description' => 'Format berkas laporan'],
                            'dari' => ['type' => 'string', 'description' => 'Tanggal mulai YYYY-MM-DD; kosong = awal bulan berjalan'],
                            'sampai' => ['type' => 'string', 'description' => 'Tanggal akhir YYYY-MM-DD; kosong = akhir bulan berjalan'],
                        ],
                        'required' => ['format'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * Jalankan satu tool call. Argumen berasal dari model (tidak tepercaya):
     * semua input divalidasi/dibatasi di sini; hasil galat dikembalikan
     * sebagai array `galat`, tidak melempar exception tak tertangani.
     *
     * @param  array<string, mixed>  $argumen
     * @return array<string, mixed>
     */
    public function jalankan(Warung $warung, string $nama, array $argumen): array
    {
        return match ($nama) {
            'ringkasan_warung' => $this->ringkasanWarung($warung),
            'laporan_penjualan' => $this->laporanPenjualan($warung, $argumen),
            'baca_tabel' => $this->bacaTabel($warung, $argumen),
            default => ['galat' => 'Alat tidak dikenal'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasanWarung(Warung $warung): array
    {
        $hariIni = Carbon::now('Asia/Jakarta');
        $awalBulan = $hariIni->copy()->startOfMonth()->toDateString();
        $akhirBulan = $hariIni->copy()->endOfMonth()->toDateString();
        $tanggalHariIni = $hariIni->toDateString();
        $id = $warung->getKey();

        $penjualanHariIni = DB::table('transaksis')
            ->where('warung_id', $id)
            ->whereNull('dibatalkan_pada')
            ->whereDate('created_at', $tanggalHariIni)
            ->sum('grand_total');

        $transaksiBulanIni = DB::table('transaksis')
            ->where('warung_id', $id)
            ->whereNull('dibatalkan_pada')
            ->whereDate('created_at', '>=', $awalBulan)
            ->whereDate('created_at', '<=', $akhirBulan);

        $stokMenipis = DB::table('stok')
            ->where('warung_id', $id)
            ->whereColumn('stok', '<=', 'stok_minimal')
            ->where('stok', '>', 0)
            ->limit(10)
            ->pluck('nama_produk')
            ->all();

        $stokHabis = DB::table('stok')
            ->where('warung_id', $id)
            ->where('stok', '<=', 0)
            ->limit(10)
            ->pluck('nama_produk')
            ->all();

        return [
            'nama_warung' => $this->potongString((string) $warung->nama),
            'tanggal_hari_ini' => $tanggalHariIni,
            'penjualan_hari_ini' => (int) $penjualanHariIni,
            'jumlah_transaksi_hari_ini' => (int) (clone $transaksiBulanIni)
                ->whereDate('created_at', $tanggalHariIni)
                ->count(),
            'penjualan_bulan_ini' => (int) $transaksiBulanIni->sum('grand_total'),
            'jumlah_transaksi_bulan_ini' => (int) $transaksiBulanIni->count(),
            'total_pemasukan_bulan_ini' => (int) DB::table('pemasukans')
                ->where('warung_id', $id)
                ->whereBetween('tanggal', [$awalBulan, $akhirBulan])
                ->sum('jumlah'),
            'total_pengeluaran_bulan_ini' => (int) DB::table('pengeluarans')
                ->where('warung_id', $id)
                ->whereBetween('tanggal', [$awalBulan, $akhirBulan])
                ->sum('jumlah'),
            'jumlah_produk' => (int) DB::table('stok')->where('warung_id', $id)->count(),
            'produk_stok_menipis' => $stokMenipis,
            'produk_stok_habis' => $stokHabis,
            'anggota_aktif' => (int) DB::table('anggota_warung')
                ->where('warung_id', $id)
                ->where('status', 'AKTIF')
                ->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array<string, mixed>
     */
    private function laporanPenjualan(Warung $warung, array $argumen): array
    {
        $saatIni = Carbon::now('Asia/Jakarta');
        $dari = $this->validasiTanggal($argumen['dari'] ?? null) ?? $saatIni->copy()->startOfMonth()->toDateString();
        $sampai = $this->validasiTanggal($argumen['sampai'] ?? null) ?? $saatIni->copy()->endOfMonth()->toDateString();

        if ($dari === false || $sampai === false) {
            return ['galat' => 'Format tanggal harus YYYY-MM-DD'];
        }

        /** @var string $dari */
        /** @var string $sampai */
        $id = $warung->getKey();

        $transaksis = DB::table('transaksis')
            ->where('warung_id', $id)
            ->whereNull('dibatalkan_pada')
            ->whereDate('created_at', '>=', $dari)
            ->whereDate('created_at', '<=', $sampai)
            ->get(['nomor_transaksi', 'detail_produk', 'diskon', 'grand_total']);

        $omzet = 0;
        $diskon = 0;
        $jumlahItem = 0;
        $produkTerlaris = [];

        foreach ($transaksis as $transaksi) {
            $omzet += (int) $transaksi->grand_total;
            $diskon += (int) $transaksi->diskon;

            $detail = is_string($transaksi->detail_produk)
                ? json_decode($transaksi->detail_produk, true)
                : $transaksi->detail_produk;
            if (! is_array($detail)) {
                continue;
            }

            foreach ($detail as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $qty = (int) ($item['qty'] ?? 0);
                $jumlahItem += $qty;
                $nama = $this->potongString((string) ($item['nama'] ?? ''));
                if ($nama === '') {
                    continue;
                }
                $produkTerlaris[$nama] = ($produkTerlaris[$nama] ?? 0) + $qty;
            }
        }

        arsort($produkTerlaris);
        $terlaris = [];
        foreach (array_slice($produkTerlaris, 0, 10, true) as $nama => $qty) {
            $terlaris[] = ['nama' => $nama, 'qty' => (int) $qty];
        }

        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'total_omzet' => (int) $omzet,
            'jumlah_transaksi' => $transaksis->count(),
            'jumlah_item' => (int) $jumlahItem,
            'total_diskon' => (int) $diskon,
            'produk_terlaris' => $terlaris,
            'total_pembelian' => (int) DB::table('pembelians')
                ->where('warung_id', $id)
                ->whereBetween('tanggal', [$dari, $sampai])
                ->sum('total'),
            'total_pemasukan' => (int) DB::table('pemasukans')
                ->where('warung_id', $id)
                ->whereBetween('tanggal', [$dari, $sampai])
                ->sum('jumlah'),
            'total_pengeluaran' => (int) DB::table('pengeluarans')
                ->where('warung_id', $id)
                ->whereBetween('tanggal', [$dari, $sampai])
                ->sum('jumlah'),
            'catatan' => 'Angka di atas adalah agregat dari catatan transaksi, pembelian, pemasukan, dan pengeluaran warung aktif. Laba tidak dihitung di sini.',
        ];
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array<string, mixed>
     */
    private function bacaTabel(Warung $warung, array $argumen): array
    {
        $tabel = $argumen['tabel'] ?? null;
        if (! is_string($tabel) || ! isset(self::PETA_TABEL[$tabel])) {
            return ['galat' => 'Tabel tidak diizinkan'];
        }

        $peta = self::PETA_TABEL[$tabel];
        $limit = isset($argumen['limit']) && is_numeric($argumen['limit'])
            ? max(1, min(50, (int) $argumen['limit']))
            : 10;

        $dari = $this->validasiTanggal($argumen['dari'] ?? null);
        $sampai = $this->validasiTanggal($argumen['sampai'] ?? null);
        if ($dari === false || $sampai === false) {
            return ['galat' => 'Format tanggal harus YYYY-MM-DD'];
        }

        $kataKunci = isset($argumen['kata_kunci']) && is_string($argumen['kata_kunci'])
            ? trim($argumen['kata_kunci'])
            : '';

        $query = $this->queryTabel($warung, $tabel);

        if ($peta['tanggal'] !== null) {
            if (is_string($dari)) {
                $query->whereDate($peta['tanggal'], '>=', $dari);
            }
            if (is_string($sampai)) {
                $query->whereDate($peta['tanggal'], '<=', $sampai);
            }
        }

        if ($kataKunci !== '' && $peta['cari'] !== []) {
            $prefiks = $tabel === 'penggunas' ? 'penggunas.' : '';
            $query->where(function ($q) use ($peta, $kataKunci, $prefiks) {
                foreach ($peta['cari'] as $kolom) {
                    $q->orWhere($prefiks.$kolom, 'like', '%'.$kataKunci.'%');
                }
            });
        }

        $baris = $query->limit($limit)->get()
            ->map(fn ($b) => $this->sensorBaris((object) $b, $tabel))
            ->all();

        return [
            'tabel' => $tabel,
            'limit' => $limit,
            'jumlah' => count($baris),
            'data' => $baris,
        ];
    }

    /**
     * Query dasar per tabel — selalu terikat warung aktif di SQL.
     */
    private function queryTabel(Warung $warung, string $tabel): mixed
    {
        $id = $warung->getKey();

        return match ($tabel) {
            'users' => DB::table('users')
                ->where('warung_id', $id)
                ->select(self::KOLOM_USERS),
            'penggunas' => DB::table('penggunas')
                ->join('anggota_warung', 'anggota_warung.pengguna_id', '=', 'penggunas.id')
                ->where('anggota_warung.warung_id', $id)
                ->where('anggota_warung.status', 'AKTIF')
                ->select(self::KOLOM_PENGGUNAS),
            'warungs' => DB::table('warungs')
                ->where('id', $id)
                ->select(self::KOLOM_WARUNGS),
            default => DB::table($tabel)->where('warung_id', $id),
        };
    }

    /**
     * Potong string panjang (maks 500 char) — termasuk detail_produk
     * transaksis yang berisi JSON panjang. Kolom sensitif untuk
     * users/penggunas/warungs tidak pernah terpilih (select eksplisit).
     *
     * @return array<string, mixed>
     */
    private function sensorBaris(object $baris, string $tabel): array
    {
        $hasil = [];
        foreach (get_object_vars($baris) as $kolom => $nilai) {
            if (is_string($nilai)) {
                $hasil[$kolom] = $this->potongString($nilai);
            } elseif (is_int($nilai) || is_float($nilai) || is_bool($nilai) || $nilai === null) {
                $hasil[$kolom] = $nilai;
            } else {
                $hasil[$kolom] = $this->potongString((string) json_encode($nilai, JSON_UNESCAPED_UNICODE));
            }
        }

        return $hasil;
    }

    private function potongString(string $teks): string
    {
        return mb_strlen($teks) > 500 ? mb_substr($teks, 0, 500) : $teks;
    }

    /**
     * Validasi tanggal YYYY-MM-DD ketat: null bila argumen kosong,
     * false bila format salah, string bila valid.
     */
    private function validasiTanggal(mixed $nilai): string|false|null
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }
        if (! is_string($nilai) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return false;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $nilai)->toDateString();
        } catch (\Throwable) {
            return false;
        }
    }
}
