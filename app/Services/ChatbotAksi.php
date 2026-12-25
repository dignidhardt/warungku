<?php

namespace App\Services;

use App\Models\ChatbotDraf;
use App\Models\Kategori;
use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\MetodeBayar;
use App\Models\Pemasukan;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\SatuanKemasan;
use App\Models\Supplier;
use App\Models\Warung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Aksi tulis chatbot lewat draf + konfirmasi pengguna.
 *
 * Model hanya boleh membuat draf; tidak ada satu pun tulisan ke data warung
 * sebelum pengguna membalas konfirmasi "ya". Semua input model tidak
 * tepercaya dan divalidasi ulang saat eksekusi.
 */
class ChatbotAksi
{
    public const TOOLS = [
        'tambah_pemasukan',
        'tambah_pengeluaran',
        'tambah_master',
        'siapkan_chat_pemasok',
        'buat_unduhan',
    ];

    private const TIPE_MASTER = [
        'kategori_produk',
        'kategori_pengeluaran',
        'kategori_pemasukan',
        'satuan_jual',
        'satuan_beli',
        'metode_bayar',
        'pemasok',
    ];

    private const KONFIRMASI = '/^(ya+|iya+|yap|setuju|ok(e)?|simpan|kirim|lanjut(kan)?|benar|betul|catat|proses)[\s!.,]*$/iu';

    private const BATAL = '/^(batal|batalkan|jangan|tidak|tdk|gak|nggak|ndak|nanti dulu|batalin)[\s!.,]*$/iu';

    /**
     * @param  array<string, mixed>  $argumen
     * @return array<string, mixed>
     */
    public function jalankan(Warung $warung, int $penggunaId, int $sesiId, string $nama, array $argumen): array
    {
        if (! in_array($nama, self::TOOLS, true)) {
            return ['galat' => 'Alat tidak dikenal'];
        }

        $peran = $this->peran((int) $warung->getKey(), $penggunaId);
        $tipeMaster = $nama === 'tambah_master' ? $this->teks($argumen['tipe'] ?? '') : null;

        if (! $this->boleh($peran, $nama, $tipeMaster)) {
            return ['galat' => 'Peran Anda tidak bisa melakukan aksi ini.'];
        }

        $this->bersihkanDrafLama((int) $warung->getKey(), $penggunaId, $sesiId);

        $payload = $this->susunPayload($nama, $argumen);
        $kurang = $this->periksaKelengkapan($warung, $penggunaId, $nama, $payload);

        $draf = ChatbotDraf::create([
            'warung_id' => $warung->getKey(),
            'pengguna_id' => $penggunaId,
            'sesi_id' => $sesiId,
            'tipe' => $nama,
            'payload' => $payload,
            'siap' => $kurang === [],
            'dibuat_pada' => now(),
        ]);

        if ($kurang !== []) {
            return [
                'status' => 'draf_belum_lengkap',
                'draf_id' => (int) $draf->id,
                'tipe' => $nama,
                'kurang' => $kurang,
                'pesan' => 'Data belum lengkap. Tanyakan satu per satu ke pengguna.',
            ];
        }

        return [
            'status' => 'draf_siap',
            'draf_id' => (int) $draf->id,
            'tipe' => $nama,
            'ringkasan' => $this->ringkasan($warung, $nama, $payload),
            'instruksi' => 'Minta pengguna membalas "ya" untuk konfirmasi atau "batal".',
        ];
    }

    /**
     * @return array{jawaban: string}|null
     */
    public function tanganiKonfirmasi(Warung $warung, int $penggunaId, int $sesiId, string $pesan): ?array
    {
        $draf = ChatbotDraf::withoutGlobalScope('warung')
            ->where('warung_id', $warung->getKey())
            ->where('pengguna_id', $penggunaId)
            ->where('sesi_id', $sesiId)
            ->orderByDesc('id')
            ->first();

        if ($draf === null) {
            return null;
        }

        $menit = (int) config('chatbot.draf_menit', 10);
        if ($draf->dibuat_pada !== null && $draf->dibuat_pada->lt(now()->subMinutes($menit))) {
            $draf->delete();

            return null;
        }

        if (preg_match(self::BATAL, $pesan) === 1) {
            $draf->delete();

            return ['jawaban' => 'Baik, dibatalkan. Tidak ada yang disimpan.'];
        }

        if (preg_match(self::KONFIRMASI, $pesan) !== 1) {
            return null;
        }

        if (! $draf->siap) {
            return null;
        }

        return ['jawaban' => $this->eksekusi($warung, $penggunaId, $sesiId, $draf)];
    }

    private function eksekusi(Warung $warung, int $penggunaId, int $sesiId, ChatbotDraf $draf): string
    {
        $payload = is_array($draf->payload) ? $draf->payload : [];
        $tipe = (string) $draf->tipe;
        $peran = $this->peran((int) $warung->getKey(), $penggunaId);

        try {
            if (! $this->boleh($peran, $tipe, $this->teks($payload['tipe'] ?? ''))) {
                return 'Peran Anda tidak bisa melakukan aksi ini.';
            }

            if ($this->periksaKelengkapan($warung, $penggunaId, $tipe, $payload) !== []) {
                return 'Gagal: data draf tidak lengkap atau tidak valid.';
            }

            $jawaban = match ($tipe) {
                'tambah_pemasukan' => $this->simpanArusUang($warung, $penggunaId, $payload, true),
                'tambah_pengeluaran' => $this->simpanArusUang($warung, $penggunaId, $payload, false),
                'tambah_master' => $this->simpanMaster($warung, $payload),
                'siapkan_chat_pemasok' => $this->kirimChatPemasok($warung, $payload),
                'buat_unduhan' => $this->buatTautanUnduhan($payload),
                default => 'Gagal: aksi tidak dikenal.',
            };
        } catch (Throwable) {
            $jawaban = 'Gagal: aksi tidak bisa diselesaikan. Coba lagi.';
        } finally {
            $draf->delete();
        }

        return $jawaban;
    }

    private function peran(int $warungId, int $penggunaId): ?string
    {
        $nilai = DB::table('users')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->orderByDesc('id')
            ->value('role');

        return is_string($nilai) ? $nilai : null;
    }

    private function boleh(?string $peran, string $tipe, ?string $tipeMaster): bool
    {
        if ($peran === 'admin') {
            return true;
        }

        if ($peran === 'gudang') {
            return $tipe === 'tambah_pengeluaran'
                || $tipe === 'siapkan_chat_pemasok'
                || ($tipe === 'tambah_master' && $tipeMaster === 'pemasok');
        }

        return false;
    }

    private function bersihkanDrafLama(int $warungId, int $penggunaId, int $sesiId): void
    {
        $bas = now()->subMinutes((int) config('chatbot.draf_menit', 10));

        ChatbotDraf::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->where('sesi_id', $sesiId)
            ->where(function ($q) use ($bas) {
                $q->whereNull('dibuat_pada')->orWhere('dibuat_pada', '<', $bas);
            })
            ->delete();

        ChatbotDraf::withoutGlobalScope('warung')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->where('sesi_id', $sesiId)
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $argumen
     * @return array<string, mixed>
     */
    private function susunPayload(string $nama, array $argumen): array
    {
        $kunciPerTool = [
            'tambah_pemasukan' => ['kategori_id', 'tanggal', 'jumlah', 'keterangan'],
            'tambah_pengeluaran' => ['kategori_id', 'tanggal', 'jumlah', 'keterangan'],
            'tambah_master' => ['tipe', 'nama', 'kode_barang', 'telepon', 'email', 'alamat', 'tipe_metode', 'deskripsi'],
            'siapkan_chat_pemasok' => ['supplier_id', 'pesan'],
            'buat_unduhan' => ['format', 'dari', 'sampai'],
        ];

        $payload = [];
        foreach ($kunciPerTool[$nama] as $kunci) {
            if (! array_key_exists($kunci, $argumen)) {
                continue;
            }

            $nilai = $argumen[$kunci];
            if (is_string($nilai)) {
                $nilai = trim($nilai);
                if ($nilai === '') {
                    continue;
                }
            }

            $payload[$kunci] = $nilai;
        }

        if ($nama === 'buat_unduhan') {
            $sekarang = Carbon::now('Asia/Jakarta');
            $payload['dari'] = $this->tanggalValid($payload['dari'] ?? null) ?? $sekarang->copy()->startOfMonth()->toDateString();
            $payload['sampai'] = $this->tanggalValid($payload['sampai'] ?? null) ?? $sekarang->copy()->endOfMonth()->toDateString();
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function periksaKelengkapan(Warung $warung, int $penggunaId, string $nama, array $payload): array
    {
        $warungId = (int) $warung->getKey();
        $kurang = [];

        if ($nama === 'tambah_pemasukan' || $nama === 'tambah_pengeluaran') {
            $tabel = $nama === 'tambah_pemasukan' ? 'kategori_pemasukans' : 'kategori_pengeluarans';
            if (! $this->integerPositif($payload['kategori_id'] ?? null)
                || ! DB::table($tabel)->where('warung_id', $warungId)->where('id', (int) $payload['kategori_id'])->exists()) {
                $kurang[] = 'kategori_id';
            }
            if ($this->tanggalValid($payload['tanggal'] ?? null) === null) {
                $kurang[] = 'tanggal';
            }
            if (! $this->integerPositif($payload['jumlah'] ?? null)) {
                $kurang[] = 'jumlah';
            }
            if (isset($payload['keterangan']) && (! is_string($payload['keterangan']) || mb_strlen($payload['keterangan']) > 500)) {
                $kurang[] = 'keterangan';
            }

            return $kurang;
        }

        if ($nama === 'tambah_master') {
            $tipe = $this->teks($payload['tipe'] ?? '');
            if (! in_array($tipe, self::TIPE_MASTER, true)) {
                $kurang[] = 'tipe';
            }
            $namaMaster = $this->teks($payload['nama'] ?? '');
            $batas = $tipe === 'pemasok' ? 120 : ($tipe === 'kategori_produk' || $tipe === 'metode_bayar' ? 100 : 60);
            if ($namaMaster === '' || mb_strlen($namaMaster) > $batas) {
                $kurang[] = 'nama';
            }

            if ($tipe === 'kategori_produk' && isset($payload['kode_barang'])) {
                $kode = $payload['kode_barang'];
                if (! is_string($kode) || preg_match('/^[A-Za-z0-9]{3}$/', $kode) !== 1) {
                    $kurang[] = 'kode_barang';
                }
            }

            if ($tipe === 'pemasok' && isset($payload['email'])) {
                if (! is_string($payload['email']) || filter_var($payload['email'], FILTER_VALIDATE_EMAIL) === false) {
                    $kurang[] = 'email';
                }
            }

            return $kurang;
        }

        if ($nama === 'siapkan_chat_pemasok') {
            $supplierId = $payload['supplier_id'] ?? null;
            $supplier = null;
            if ($this->integerPositif($supplierId)) {
                $supplier = DB::table('suppliers')
                    ->where('warung_id', $warungId)
                    ->where('id', (int) $supplierId)
                    ->first();
            }

            if ($supplier === null) {
                $kurang[] = 'supplier_id';
            } elseif ($this->teks($supplier->telepon ?? '') === '') {
                $kurang[] = 'telepon';
            }

            $pesan = $this->teks($payload['pesan'] ?? '');
            if ($pesan === '' || mb_strlen($pesan) > 1000) {
                $kurang[] = 'pesan';
            }

            return $kurang;
        }

        if ($nama === 'buat_unduhan') {
            if (! in_array($this->teks($payload['format'] ?? ''), ['pdf', 'excel'], true)) {
                $kurang[] = 'format';
            }
            if ($this->tanggalValid($payload['dari'] ?? null) === null) {
                $kurang[] = 'dari';
            }
            if ($this->tanggalValid($payload['sampai'] ?? null) === null) {
                $kurang[] = 'sampai';
            }
        }

        return $kurang;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ringkasan(Warung $warung, string $nama, array $payload): string
    {
        if ($nama === 'tambah_pemasukan' || $nama === 'tambah_pengeluaran') {
            $label = $nama === 'tambah_pemasukan' ? 'Pemasukan' : 'Pengeluaran';
            $kategori = DB::table($nama === 'tambah_pemasukan' ? 'kategori_pemasukans' : 'kategori_pengeluarans')
                ->where('warung_id', $warung->getKey())
                ->where('id', (int) $payload['kategori_id'])
                ->value('nama');

            return $label.' Rp'.number_format((int) $payload['jumlah'], 0, ',', '.')
                .' kategori '.($kategori ?? '?').' tanggal '.$payload['tanggal'].'.';
        }

        if ($nama === 'tambah_master') {
            return 'Master '.$payload['tipe'].' "'.$payload['nama'].'" siap ditambahkan.';
        }

        if ($nama === 'siapkan_chat_pemasok') {
            $supplier = DB::table('suppliers')
                ->where('warung_id', $warung->getKey())
                ->where('id', (int) $payload['supplier_id'])
                ->first();

            return 'Pemasok "'.($supplier->nama ?? '?').'" / telepon '.($supplier->telepon ?? '-')
                .' / pesan: '.$payload['pesan'];
        }

        return 'Unduhan Laporan penjualan '.strtoupper((string) $payload['format'])
            .' '.$payload['dari'].' s.d. '.$payload['sampai'].'.';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function simpanArusUang(Warung $warung, int $penggunaId, array $payload, bool $pemasukan): string
    {
        $tabel = $pemasukan ? 'kategori_pemasukans' : 'kategori_pengeluarans';
        $kategori = DB::table($tabel)
            ->where('warung_id', $warung->getKey())
            ->where('id', (int) $payload['kategori_id'])
            ->first();

        $userId = $this->userIdPanel((int) $warung->getKey(), $penggunaId);
        $data = [
            'kategori_id' => (int) $kategori->id,
            'kategori' => (string) $kategori->nama,
            'tanggal' => (string) $payload['tanggal'],
            'jumlah' => (int) $payload['jumlah'],
            'keterangan' => isset($payload['keterangan']) ? (string) $payload['keterangan'] : null,
            'user_id' => $userId,
        ];

        if ($pemasukan) {
            Pemasukan::create($data);
        } else {
            Pengeluaran::create($data);
        }

        $label = $pemasukan ? 'Pemasukan' : 'Pengeluaran';
        $tanggal = Carbon::createFromFormat('Y-m-d', (string) $payload['tanggal'])->format('d-m-Y');

        return $label.' Rp'.number_format((int) $payload['jumlah'], 0, ',', '.')
            .' ('.$kategori->nama.') tanggal '.$tanggal.' sudah dicatat.';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function simpanMaster(Warung $warung, array $payload): string
    {
        $tipe = (string) $payload['tipe'];
        $nama = (string) $payload['nama'];
        $warungId = (int) $warung->getKey();

        return match ($tipe) {
            'kategori_produk' => $this->simpanKategoriProduk($warungId, $nama, $this->teks($payload['kode_barang'] ?? '')),
            'kategori_pengeluaran' => $this->simpanKategoriKeuangan($warungId, $nama, false),
            'kategori_pemasukan' => $this->simpanKategoriKeuangan($warungId, $nama, true),
            'satuan_jual' => $this->simpanSatuan($warungId, $nama, true),
            'satuan_beli' => $this->simpanSatuan($warungId, $nama, false),
            'metode_bayar' => $this->simpanMetodeBayar($warungId, $nama, $payload),
            'pemasok' => $this->simpanSupplier($warungId, $nama, $payload),
            default => 'Gagal: tipe master tidak dikenal.',
        };
    }

    private function simpanKategoriProduk(int $warungId, string $nama, string $kodeBarang): string
    {
        $namaBaku = huruf_awal_besar($nama);
        if (DB::table('kategoris')->where('warung_id', $warungId)->where('nama', $namaBaku)->exists()) {
            return 'Gagal: kategori produk "'.$namaBaku.'" sudah ada.';
        }

        $kode = strtoupper($kodeBarang);
        if ($kode !== '' && DB::table('kategoris')->where('warung_id', $warungId)->where('kode_barang', $kode)->exists()) {
            return 'Gagal: kode barang "'.$kode.'" sudah dipakai.';
        }
        if ($kode === '') {
            $kode = $this->kodeKategoriOtomatis($warungId, $namaBaku);
        }

        Kategori::create(['nama' => $namaBaku, 'kode_barang' => $kode]);

        return 'Kategori produk "'.$namaBaku.'" ('.$kode.') sudah ditambahkan.';
    }

    private function kodeKategoriOtomatis(int $warungId, string $nama): string
    {
        $huruf = Str::upper(Str::of($nama)->replaceMatches('/[^A-Za-z0-9]/', '')->substr(0, 3));

        if (strlen($huruf) === 3 && ! DB::table('kategoris')->where('warung_id', $warungId)->where('kode_barang', $huruf)->exists()) {
            return $huruf;
        }

        $abjad = range('A', 'Z');
        for ($a = 0; $a < 26; $a++) {
            for ($b = 0; $b < 26; $b++) {
                for ($c = 0; $c < 26; $c++) {
                    $kode = $abjad[$a].$abjad[$b].$abjad[$c];
                    if (! DB::table('kategoris')->where('warung_id', $warungId)->where('kode_barang', $kode)->exists()) {
                        return $kode;
                    }
                }
            }
        }

        return 'AAA';
    }

    private function simpanKategoriKeuangan(int $warungId, string $nama, bool $pemasukan): string
    {
        $namaBaku = huruf_awal_besar($nama);
        $tabel = $pemasukan ? 'kategori_pemasukans' : 'kategori_pengeluarans';
        $label = $pemasukan ? 'Kategori pemasukan' : 'Kategori pengeluaran';

        if (DB::table($tabel)->where('warung_id', $warungId)->where('nama', $namaBaku)->exists()) {
            return 'Gagal: '.$label.' "'.$namaBaku.'" sudah ada.';
        }

        if ($pemasukan) {
            KategoriPemasukan::create(['nama' => $namaBaku]);
        } else {
            KategoriPengeluaran::create([
                'nama' => $namaBaku,
                'adalah_prive' => strtolower($namaBaku) === 'prive',
            ]);
        }

        return $label.' "'.$namaBaku.'" sudah ditambahkan.';
    }

    private function simpanSatuan(int $warungId, string $nama, bool $jual): string
    {
        $namaBaku = huruf_awal_besar($nama);
        $tabel = $jual ? 'satuan_kemisans' : 'satuans';
        $label = $jual ? 'Satuan jual' : 'Satuan beli';

        if (DB::table($tabel)->where('warung_id', $warungId)->where('nama', $namaBaku)->exists()) {
            return 'Gagal: '.$label.' "'.$namaBaku.'" sudah ada.';
        }

        if ($jual) {
            SatuanKemasan::create(['nama' => $namaBaku]);
        } else {
            Satuan::create(['nama' => $namaBaku]);
        }

        return $label.' "'.$namaBaku.'" sudah ditambahkan.';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function simpanMetodeBayar(int $warungId, string $nama, array $payload): string
    {
        $namaBaku = huruf_awal_besar($nama);
        if (DB::table('metode_bayars')->where('warung_id', $warungId)->where('nama', $namaBaku)->exists()) {
            return 'Gagal: metode bayar "'.$namaBaku.'" sudah ada.';
        }

        $tipe = $this->teks($payload['tipe_metode'] ?? '');
        if ($tipe !== MetodeBayar::TIPE_QRIS) {
            $tipe = MetodeBayar::TIPE_TUNAI;
        }

        MetodeBayar::create([
            'nama' => $namaBaku,
            'kode' => $this->kodeMetodeUnik($warungId, $namaBaku),
            'tipe' => $tipe,
            'deskripsi' => isset($payload['deskripsi']) ? $this->teks($payload['deskripsi']) : null,
            'gambar' => null,
            'aktif' => true,
            'is_default' => false,
        ]);

        return 'Metode bayar "'.$namaBaku.'" sudah ditambahkan.';
    }

    private function kodeMetodeUnik(int $warungId, string $nama): string
    {
        $dasar = Str::slug($nama) ?: 'metode';
        $kode = $dasar;
        $urut = 2;

        while (DB::table('metode_bayars')->where('warung_id', $warungId)->where('kode', $kode)->exists()) {
            $kode = $dasar.'-'.$urut;
            $urut++;
        }

        return $kode;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function simpanSupplier(int $warungId, string $nama, array $payload): string
    {
        $namaBaku = huruf_awal_besar($nama);
        if (DB::table('suppliers')->where('warung_id', $warungId)->where('nama', $namaBaku)->exists()) {
            return 'Gagal: pemasok "'.$namaBaku.'" sudah ada.';
        }

        $telepon = isset($payload['telepon']) ? (formatTelepon((string) $payload['telepon']) ?: null) : null;
        $kode = $this->kodeSupplierBerikutnya($warungId);

        Supplier::create([
            'nama' => $namaBaku,
            'kode' => $kode,
            'email' => isset($payload['email']) ? (string) $payload['email'] : null,
            'telepon' => $telepon,
            'alamat' => isset($payload['alamat']) ? (string) $payload['alamat'] : null,
        ]);

        return 'Pemasok "'.$namaBaku.'" ('.$kode.') sudah ditambahkan.';
    }

    private function kodeSupplierBerikutnya(int $warungId): string
    {
        $tertinggi = 0;
        foreach (DB::table('suppliers')->where('warung_id', $warungId)->pluck('kode') as $kode) {
            if (preg_match('/^SUP-(\d+)$/', (string) $kode, $cocok)) {
                $tertinggi = max($tertinggi, (int) $cocok[1]);
            }
        }

        return 'SUP-'.str_pad((string) ($tertinggi + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function kirimChatPemasok(Warung $warung, array $payload): string
    {
        $token = config('services.fonnte.token');
        if (! is_string($token) || trim($token) === '') {
            return 'Gagal: fitur WhatsApp belum siap.';
        }

        $supplier = DB::table('suppliers')
            ->where('warung_id', $warung->getKey())
            ->where('id', (int) $payload['supplier_id'])
            ->first();

        $target = $this->targetWa((string) ($supplier->telepon ?? ''));
        if ($target === '') {
            return 'Gagal: nomor telepon pemasok tidak valid.';
        }

        try {
            $respons = Http::withHeaders(['Authorization' => $token])
                ->asForm()
                ->timeout(20)
                ->post('https://api.fonnte.com/send', [
                    'target' => $target,
                    'message' => (string) $payload['pesan'],
                ]);
        } catch (Throwable) {
            Log::warning('Chatbot WA: pengiriman Fonnte gagal (exception).');

            return 'Gagal mengirim WhatsApp ke pemasok "'.$supplier->nama.'". Coba lagi.';
        }

        if (! $respons->successful() || $respons->json('status') !== true) {
            Log::warning('Chatbot WA: Fonnte menolak (HTTP '.$respons->status().').');

            return 'Gagal mengirim WhatsApp ke pemasok "'.$supplier->nama.'". Coba lagi.';
        }

        return 'Pesan WhatsApp terkirim ke pemasok "'.$supplier->nama.'".';
    }

    private function targetWa(string $telepon): string
    {
        $digit = preg_replace('/\D+/', '', formatTelepon($telepon)) ?? '';
        if ($digit === '' || str_starts_with($digit, '00')) {
            return '';
        }
        if (str_starts_with($digit, '0')) {
            $digit = '62'.substr($digit, 1);
        }

        return preg_match('/^62\d{8,11}$/', $digit) === 1 ? $digit : '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buatTautanUnduhan(array $payload): string
    {
        $url = URL::temporarySignedRoute('chatbot.unduh', now()->addMinutes(10), [
            'tipe' => (string) $payload['format'],
            'dari' => (string) $payload['dari'],
            'sampai' => (string) $payload['sampai'],
        ]);

        return 'Laporan penjualan siap diunduh (berlaku 10 menit):'."\n".$url;
    }

    private function userIdPanel(int $warungId, int $penggunaId): ?int
    {
        $nilai = DB::table('users')
            ->where('warung_id', $warungId)
            ->where('pengguna_id', $penggunaId)
            ->orderByDesc('id')
            ->value('id');

        return $nilai === null ? null : (int) $nilai;
    }

    private function integerPositif(mixed $nilai): bool
    {
        return (is_int($nilai) || (is_string($nilai) && ctype_digit($nilai)))
            && (int) $nilai >= 1;
    }

    private function tanggalValid(mixed $nilai): ?string
    {
        if (! is_string($nilai) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $nilai)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function teks(mixed $nilai): string
    {
        return is_string($nilai) ? trim($nilai) : '';
    }
}
