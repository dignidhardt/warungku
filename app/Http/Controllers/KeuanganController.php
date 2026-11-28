<?php

namespace App\Http\Controllers;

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
        $bulan = (int) $request->input('bulan', now()->month);
        $tahun = (int) $request->input('tahun', now()->year);
        $tab = in_array($request->input('tab'), ['ringkasan', 'laba-rugi', 'buku-kas'], true)
            ? $request->input('tab')
            : 'ringkasan';

        $data = [];

        if ($tab === 'laba-rugi') {
            $data['data'] = $this->laporan->labaRugi($bulan, $tahun);
        } elseif ($tab === 'buku-kas') {
            $baris = $this->laporan->bukuKas($bulan, $tahun);
            $data['baris'] = $baris;
            $data['totalMasuk'] = (int) $baris->sum('masuk');
            $data['totalKeluar'] = (int) $baris->sum('keluar');
        } else {
            $data['labaRugi'] = $this->laporan->labaRugi($bulan, $tahun);
            $data['pengeluaranTerbaru'] = Pengeluaran::with('kategoriPengeluaran')
                ->latest('tanggal')
                ->limit(5)
                ->get();
            $data['pembelianTerbaru'] = Pembelian::latest('tanggal')->limit(5)->get();
        }

        return view('keuangan.index', $data + [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'tab' => $tab,
            'daftarTahun' => $this->laporan->daftarTahun(),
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
     * Log pengeluaran. Pencatatan dilakukan dari menu Inventaris; laman ini
     * hanya menampilkan riwayat per bulan.
     */
    public function pengeluaran(Request $request)
    {
        $bulan = (int) $request->input('bulan', now()->month);
        $tahun = (int) $request->input('tahun', now()->year);
        [$mulai, $selesai] = $this->laporan->rentangBulan($bulan, $tahun);

        return view('keuangan.pengeluaran', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'pengeluarans' => Pengeluaran::with('kategoriPengeluaran')
                ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
                ->latest('tanggal')
                ->paginate(25)
                ->withQueryString(),
            'daftarTahun' => $this->laporan->daftarTahun(),
        ]);
    }

    public function hapusPengeluaran(Pengeluaran $pengeluaran)
    {
        $pengeluaran->delete();

        return back()->with('success', 'Pengeluaran dihapus.');
    }

    /**
     * Pemasukan hanya mencatat uang masuk di luar penjualan. Sengaja tidak
     * diintegrasikan ke laba rugi/buku kas pada tahap ini.
     */
    public function pemasukan(Request $request)
    {
        $bulan = (int) $request->input('bulan', now()->month);
        $tahun = (int) $request->input('tahun', now()->year);
        [$mulai, $selesai] = $this->laporan->rentangBulan($bulan, $tahun);

        return view('keuangan.pemasukan', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'pemasukans' => Pemasukan::whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
                ->latest('tanggal')
                ->paginate(25)
                ->withQueryString(),
            'daftarTahun' => $this->laporan->daftarTahun(),
        ]);
    }

    public function hapusPemasukan(Pemasukan $pemasukan)
    {
        $pemasukan->delete();

        return back()->with('success', 'Pemasukan dihapus.');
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
