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
use App\Support\RentangTanggal;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use RuntimeException;

class KeuanganController extends Controller
{
    public function __construct(
        private readonly LaporanService $laporan,
        private readonly TutupBukuService $tutupBuku,
    ) {}

    /**
     * Ringkasan keuangan. Query lama ?tab=laba-rugi|buku-kas diarahkan ke
     * route kanoniknya; ?tab=ringkasan diabaikan.
     */
    public function index(Request $request)
    {
        $tab = $request->query('tab');

        if (in_array($tab, ['laba-rugi', 'buku-kas'], true)) {
            return redirect()->route(
                $tab === 'laba-rugi' ? 'keuangan.laba-rugi' : 'keuangan.buku-kas',
                $request->except('tab')
            );
        }

        return $this->halaman($request, 'ringkasan');
    }

    /**
     * Laman Laba Rugi mandiri.
     */
    public function labaRugi(Request $request)
    {
        return $this->halaman($request, 'laba-rugi');
    }

    /**
     * Laman Buku Kas mandiri.
     */
    public function bukuKas(Request $request)
    {
        return $this->halaman($request, 'buku-kas');
    }

    private function halaman(Request $request, string $tab)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dari = $rentang['dari'];
        $sampai = $rentang['sampai'];
        $dariInput = $rentang['dariInput'];
        $sampaiInput = $rentang['sampaiInput'];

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

        $judulHalaman = match ($tab) {
            'laba-rugi' => 'Laba Rugi',
            'buku-kas' => 'Buku Kas',
            default => 'Ringkasan',
        };

        return view('keuangan.index', $data + [
            'bulan' => (int) $dari->month,
            'tahun' => (int) $dari->year,
            'periode' => $dari->format('Y-m'),
            'tab' => $tab,
            'judulHalaman' => $judulHalaman,
            'daftarTahun' => $this->laporan->daftarTahun(),
            'dari' => $dari,
            'sampai' => $sampai,
            'dariInput' => $dariInput,
            'sampaiInput' => $sampaiInput,
        ]);
    }

    /**
     * Riwayat pengeluaran gabungan (Pengeluaran + Pembelian) pada rentang
     * sama, diurutkan terbaru dan dibagi 20 entri per halaman. Pembelian
     * sengaja tidak ditulis ke pengeluarans supaya biaya tidak terhitung dua
     * kali di Laba Rugi (HPP + biaya operasional); nomor_transaksi Pengeluaran
     * hanya diisi sistem. Default rentang bulan berjalan.
     */
    public function pengeluaran(Request $request)
    {
        $rentang = RentangTanggal::putuskan($request);
        $dariInput = $rentang['dariInput'];
        $sampaiInput = $rentang['sampaiInput'];

        $baris = Pengeluaran::with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$dariInput, $sampaiInput])
            ->get()
            ->map(fn ($item) => [
                'jenis' => 'pengeluaran',
                'model' => $item,
                'tanggal' => $item->tanggal,
                'created_at' => $item->created_at,
                'id' => $item->id,
                'nomor' => $item->nomor_transaksi,
                'kategori' => $item->kategori,
                'adalah_prive' => $item->adalah_prive,
                'keterangan' => $item->keterangan,
                'jumlah' => (int) $item->jumlah,
            ])
            ->concat(
                Pembelian::query()
                    ->whereBetween('tanggal', [$dariInput, $sampaiInput])
                    ->get()
                    ->map(fn ($item) => [
                        'jenis' => 'pembelian',
                        'model' => $item,
                        'tanggal' => $item->tanggal,
                        'created_at' => $item->created_at,
                        'id' => $item->id,
                        'nomor' => $item->nomor_pembelian,
                        'kategori' => 'Pembelian',
                        'adalah_prive' => false,
                        'keterangan' => trim(($item->supplier ?: '—') . ($item->keterangan ? ' — '.$item->keterangan : '')),
                        'jumlah' => (int) $item->total,
                    ])
            )
            ->sort(function ($a, $b) {
                $waktu = fn ($nilai) => $nilai ? $nilai->getTimestamp() : 0;

                return [$waktu($b['tanggal']), $waktu($b['created_at']), $b['id'], $b['jenis']]
                    <=> [$waktu($a['tanggal']), $waktu($a['created_at']), $a['id'], $a['jenis']];
            })
            ->values();

        $halaman = max(1, (int) $request->query('page', 1));
        $riwayat = new LengthAwarePaginator(
            $baris->forPage($halaman, 20)->values(),
            $baris->count(),
            20,
            $halaman,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('keuangan.pengeluaran', [
            'dariInput' => $dariInput,
            'sampaiInput' => $sampaiInput,
            'riwayat' => $riwayat,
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
     * pengeluaran: default rentang bulan berjalan, filter Dari/Sampai
     * lewat partial filter-rentang.
     */
    public function pemasukan(Request $request)
    {
        $rentang = RentangTanggal::putuskan($request);

        return view('keuangan.pemasukan', [
            'dariInput' => $rentang['dariInput'],
            'sampaiInput' => $rentang['sampaiInput'],
            'pemasukans' => Pemasukan::query()
                ->whereBetween('tanggal', [$rentang['dariInput'], $rentang['sampaiInput']])
                ->latest('tanggal')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'kategori' => KategoriPemasukan::orderBy('nama')->get(),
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
