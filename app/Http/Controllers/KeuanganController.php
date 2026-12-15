<?php

namespace App\Http\Controllers;

use App\Models\KategoriPemasukan;
use App\Models\KategoriPengeluaran;
use App\Models\Pemasukan;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Transaksi;
use App\Services\LaporanService;
use App\Services\TutupBukuService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;

class KeuanganController extends Controller
{
    public function __construct(
        private readonly LaporanService $laporan,
        private readonly TutupBukuService $tutupBuku,
    ) {}

    /**
     * Beranda keuangan: satu laman, tiga tab (Ringkasan, Laba Rugi, Buku
     * Kas). Data hanya dihitung untuk tab yang aktif, logikanya tetap
     * memanggil LaporanService seperti laporan mandiri sebelumnya.
     */
    public function index(Request $request)
    {
        // Rentang tanggal dari field Dari/Sampai (YYYY-MM-DD). Keduanya
        // harus valid; bila tidak, fallback ke periode bulanan lama
        // (`periode` YYYY-MM, untuk tautan lama), lalu ke bulan berjalan.
        // Rentang tidak boleh setengah-setengah: satu kosong/tidak valid
        // berarti keduanya diambil dari sumber berikutnya.
        $dariInput = trim((string) $request->query('dari', ''));
        $sampaiInput = trim((string) $request->query('sampai', ''));

        $dariValid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dariInput, $cocokDari)
            && checkdate((int) $cocokDari[2], (int) $cocokDari[3], (int) $cocokDari[1]);
        $sampaiValid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $sampaiInput, $cocokSampai)
            && checkdate((int) $cocokSampai[2], (int) $cocokSampai[3], (int) $cocokSampai[1]);

        $rentang = trim((string) $request->query('rentang', ''));
        $presetRentang = [
            '31-hari' => [Carbon::today()->subDays(31), Carbon::today()],
            'hari-ini' => [Carbon::today(), Carbon::today()],
            'bulan-ini' => [Carbon::today()->startOfMonth(), Carbon::today()],
            'minggu-ini' => [Carbon::today()->startOfWeek(Carbon::MONDAY), Carbon::today()],
            '7-hari' => [Carbon::today()->subDays(7), Carbon::today()],
        ];

        if (isset($presetRentang[$rentang])) {
            [$dari, $sampai] = $presetRentang[$rentang];
            $sampai = $sampai->copy()->endOfDay();
        } elseif ($dariValid && $sampaiValid) {
            $dari = Carbon::createFromFormat('Y-m-d', $dariInput)->startOfDay();
            $sampai = Carbon::createFromFormat('Y-m-d', $sampaiInput)->startOfDay();

            if ($dari->gt($sampai)) {
                [$dari, $sampai] = [$sampai, $dari];
            }

            $sampai = $sampai->copy()->endOfDay();
        } elseif (preg_match('/^(\d{4})-(\d{2})$/', trim((string) $request->query('periode', '')), $cocokPeriode)
            && (int) $cocokPeriode[2] >= 1 && (int) $cocokPeriode[2] <= 12) {
            [$dari, $sampai] = $this->laporan->rentangBulan((int) $cocokPeriode[2], (int) $cocokPeriode[1]);
        } else {
            $dari = now()->startOfMonth()->startOfDay();
            $sampai = now()->endOfMonth()->endOfDay();
        }

        $tab = in_array($request->input('tab'), ['ringkasan', 'laba-rugi', 'buku-kas'], true)
            ? $request->input('tab')
            : 'ringkasan';

        $data = [];

        if ($tab === 'laba-rugi') {
            $data['data'] = $this->laporan->labaRugiRentang($dari, $sampai);
        } elseif ($tab === 'buku-kas') {
            $baris = $this->laporan->bukuKasRentang($dari, $sampai);
            $data['baris'] = $baris;
            $data['totalMasuk'] = (int) $baris->sum('masuk');
            $data['totalKeluar'] = (int) $baris->sum('keluar');
        } else {
            $data['labaRugi'] = $this->laporan->labaRugiRentang($dari, $sampai);
            $data['pengeluaranTerbaru'] = Pengeluaran::with('kategoriPengeluaran')
                ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
                ->latest('tanggal')
                ->limit(5)
                ->get();
            $data['pembelianTerbaru'] = Pembelian::whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
                ->latest('tanggal')->limit(5)->get();
        }

        return view('keuangan.index', $data + [
            'bulan' => (int) $dari->month,
            'tahun' => (int) $dari->year,
            'periode' => $dari->format('Y-m'),
            'tab' => $tab,
            'daftarTahun' => $this->laporan->daftarTahun(),
            'dari' => $dari,
            'sampai' => $sampai,
            'dariInput' => $dari->toDateString(),
            'sampaiInput' => $sampai->toDateString(),
        ]);
    }

    /**
     * Rute lama /keuangan/laba-rugi: kini hanya redirect ke tab Laba Rugi
     * di laman Keuangan. Nama rute dipertahankan agar tautan lama tidak mati.
     */
    public function labaRugi(Request $request)
    {
        return redirect()->route('keuangan.index', array_merge($request->query(), ['tab' => 'laba-rugi']));
    }

    /**
     * Rute lama /keuangan/buku-kas: redirect ke tab Buku Kas.
     */
    public function bukuKas(Request $request)
    {
        return redirect()->route('keuangan.index', array_merge($request->query(), ['tab' => 'buku-kas']));
    }

    /**
     * Log pengeluaran. Pencatatan dilakukan dari laman ini sendiri; tabel
     * default menampilkan SEMUA entri, dan filter bulan hanya aktif kalau
     * pengguna benar-benar memilihnya (query param `bulan`/`tahun`).
     */
    public function pengeluaran(Request $request)
    {
        $filter = $this->filterTanggal($request);

        return view('keuangan.pengeluaran', [
            'tanggal' => $filter['tanggal'],
            'adaFilter' => $filter['aktif'],
            'pengeluarans' => $this->daftarPeriode(Pengeluaran::with('kategoriPengeluaran'), $filter)
                ->latest('tanggal')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'daftarTahun' => $this->laporan->daftarTahun(),
            'kategori' => KategoriPengeluaran::orderBy('nama')->get(),
        ]);
    }

    public function hapusPengeluaran(Pengeluaran $pengeluaran)
    {
        $pengeluaran->delete();

        return back()->with('success', 'Pengeluaran dihapus.');
    }

    /**
     * Pemasukan hanya mencatat uang masuk di luar penjualan. Sengaja tidak
     * diintegrasikan ke laba rugi/buku kas pada tahap ini. Sama seperti
     * pengeluaran: default semua entri, filter bulan opsional.
     */
    public function pemasukan(Request $request)
    {
        $filter = $this->filterTanggal($request);

        return view('keuangan.pemasukan', [
            'tanggal' => $filter['tanggal'],
            'adaFilter' => $filter['aktif'],
            'pemasukans' => $this->daftarPeriode(Pemasukan::query(), $filter)
                ->latest('tanggal')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'daftarTahun' => $this->laporan->daftarTahun(),
            'kategori' => KategoriPemasukan::orderBy('nama')->get(),
        ]);
    }

    public function hapusPemasukan(Pemasukan $pemasukan)
    {
        $pemasukan->delete();

        return back()->with('success', 'Pemasukan dihapus.');
    }

    /**
     * Tanggal dari query param `tanggal` (format Y-m-d). Filter hanya
     * dianggap aktif bila nilainya tanggal yang valid; tanpa itu, tabel
     * menampilkan semua entri.
     *
     * @return array{tanggal: ?string, aktif: bool}
     */
    private function filterTanggal(Request $request): array
    {
        $tanggal = (string) $request->input('tanggal', '');

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tanggal, $cocok)
            || ! checkdate((int) $cocok[2], (int) $cocok[3], (int) $cocok[1])) {
            return ['tanggal' => null, 'aktif' => false];
        }

        return ['tanggal' => $tanggal, 'aktif' => true];
    }

    /**
     * Terapkan filter tanggal ke query bila aktif; kalau tidak, kembalikan
     * query apa adanya (semua entri).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>  $query
     * @param  array{tanggal: ?string, aktif: bool}  $filter
     * @return \Illuminate\Database\Eloquent\Builder<*>
     */
    private function daftarPeriode($query, array $filter)
    {
        if (! $filter['aktif']) {
            return $query;
        }

        return $query->whereDate('tanggal', $filter['tanggal']);
    }

    /**
     * Laman Tutup Buku: satu container, angka hari ini, dan form isian.
     *
     * Pindah dari kartu kecil di laman Kasir ke laman sendiri supaya kasir
     * bisa fokus menghitung uang tanpa terganggu keranjang, dan supaya
     * ukuran container-nya bisa dipakai sebagai patokan standar P1.
     */
    public function tutupBuku(Request $request)
    {
        $tanggal = Carbon::today();
        $rincian = $this->tutupBuku->rincianKas($tanggal);

        $transaksiHariIni = Transaksi::whereBetween('created_at', [
            $tanggal->copy()->startOfDay(),
            $tanggal->copy()->endOfDay(),
        ])
            ->orderBy('id')
            ->get(['id', 'nomor_transaksi', 'grand_total']);

        return view('keuangan.tutup-buku', [
            'tanggal' => $tanggal,
            'rincian' => $rincian,
            'kasSeharusnya' => array_sum($rincian['total']),
            'transaksiHariIni' => $transaksiHariIni,
            'tersimpan' => $this->tutupBuku->untukTanggal($tanggal),
        ]);
    }

    public function simpanTutupBuku(Request $request)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'kas_fisik' => ['required', 'integer', 'min:0'],
            'alasan_selisih' => ['nullable', 'string', 'max:200'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'kas_fisik.min' => 'Uang fisik tidak boleh negatif.',
        ]);

        // Alasan selisih WAJIB saat uang tidak cocok. Selisih yang tercatat
        // tanpa penjelasan tidak bisa ditelusuri, dan justru di situlah
        // selisih paling perlu dijelaskan.
        $seharusnya = $this->tutupBuku->kasSeharusnya(Carbon::parse($data['tanggal']));
        $selisih = (int) $data['kas_fisik'] - $seharusnya;

        if ($selisih !== 0 && blank($data['alasan_selisih'] ?? null)) {
            return back()->withInput()->with(
                'error',
                'Uang fisik tidak sama dengan seharusnya ('
                .uang(abs($selisih)).'). Tulis alasan selisihnya.'
            );
        }

        try {
            $hasil = $this->tutupBuku->simpan(
                Carbon::parse($data['tanggal']),
                (int) $data['kas_fisik'],
                $data['alasan_selisih'] ?? null,
                $data['catatan'] ?? null,
                $request->user()
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $pesan = $hasil->selisih === 0
            ? 'Tutup buku tersimpan. Kas cocok.'
            : 'Tutup buku tersimpan. Selisih '.uang(abs($hasil->selisih)).' ('.($hasil->selisih > 0 ? 'lebih' : 'kurang').').';

        return redirect()->route('keuangan.tutup-buku')->with('success', $pesan);
    }
}
