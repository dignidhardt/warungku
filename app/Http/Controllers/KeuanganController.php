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
            $jenis = (string) $request->query('jenis', 'semua');
            $jenis = in_array($jenis, ['semua', 'pemasukan', 'pengeluaran'], true) ? $jenis : 'semua';
            $cari = trim((string) $request->query('cari', ''));

            $data['jenisBukuKas'] = $jenis;
            $data['cari'] = $cari;
            // Modal simpan dimuat di semua jenis tab (untuk sidebar kanan),
            // jadi kedua daftar kategori selalu tersedia.
            $data['kategoriPemasukan'] = KategoriPemasukan::orderBy('nama')->get();
            $data['kategoriPengeluaran'] = KategoriPengeluaran::orderBy('nama')->get();

            if ($jenis === 'pemasukan') {
                $data['pemasukans'] = Pemasukan::query()
                    ->whereBetween('tanggal', [$dariInput, $sampaiInput])
                    ->when($cari !== '', fn ($q) => $q->where(function ($q) use ($cari) {
                        $q->where('kategori', 'like', '%'.$cari.'%')
                            ->orWhere('keterangan', 'like', '%'.$cari.'%')
                            ->orWhere('nomor_transaksi', 'like', '%'.$cari.'%');
                    }))
                    ->latest('tanggal')
                    ->latest('id')
                    ->paginate(25)
                    ->withQueryString();
                $data['kategori'] = KategoriPemasukan::orderBy('nama')->get();

                // Baris ternormalisasi untuk renderer tabel tunggal.
                $data['barisBukuKas'] = $data['pemasukans']->getCollection()->map(fn ($item) => [
                    'tanggal' => $item->tanggal,
                    'nomor' => $item->nomor_transaksi,
                    'kategori' => $item->kategori,
                    'keterangan' => $item->keterangan,
                    'jumlah' => (int) $item->jumlah,
                    'arah' => null,
                    'prive' => false,
                    'aksi' => 'hapus-pemasukan',
                    'model' => $item,
                    'jenisSumber' => 'pemasukan',
                ]);
                $data['paginasiBukuKas'] = $data['pemasukans'];
                $data['pesanKosongBukuKas'] = 'Belum ada pemasukan.';
            } elseif ($jenis === 'pengeluaran') {
                $data['riwayat'] = $this->riwayatPengeluaranGabungan($request, $dariInput, $sampaiInput, $cari);
                $data['kategori'] = KategoriPengeluaran::orderBy('nama')->get();

                $data['barisBukuKas'] = $data['riwayat']->getCollection()->map(fn ($item) => [
                    'tanggal' => $item['tanggal'],
                    'nomor' => $item['nomor'],
                    'kategori' => $item['kategori'],
                    'keterangan' => $item['keterangan'],
                    'jumlah' => (int) $item['jumlah'],
                    'arah' => null,
                    'prive' => (bool) ($item['adalah_prive'] ?? false),
                    'aksi' => ($item['jenis'] ?? null) === 'pengeluaran' ? 'hapus-pengeluaran' : 'detail-pembelian',
                    'model' => $item['model'] ?? null,
                    'jenisSumber' => $item['jenis'] ?? null,
                ]);
                $data['paginasiBukuKas'] = $data['riwayat'];
                $data['pesanKosongBukuKas'] = 'Belum ada pengeluaran.';
            } else {
                $baris = $this->laporan->bukuKasRentang($dari, $sampai);
                if ($cari !== '') {
                    $kata = mb_strtolower($cari);
                    $baris = $baris->filter(fn ($row) => str_contains(
                        mb_strtolower((string) (($row['nomor'] ?? '').' '.($row['kategori'] ?? '').' '.($row['keterangan'] ?? ''))),
                        $kata
                    ))->values();
                }
                $data['baris'] = $baris;

                // Di tab Semua, aksi tampil sesuai sumber baris (hapus hanya
                // untuk pemasukan/pengeluaran manual; pembelian bisa detail;
                // penjualan/retur tanpa aksi). Butuh modelnya: bukuKasRentang
                // tidak membawanya, jadi dipasangkan ulang per nomor+kategori
                // hanya untuk baris yang memang punya aksi.
                $pemasukanPerNomor = Pemasukan::whereBetween('tanggal', [$dariInput, $sampaiInput])
                    ->whereNotNull('nomor_transaksi')->get()
                    ->keyBy('nomor_transaksi');
                $pengeluaranPerNomor = Pengeluaran::with('kategoriPengeluaran')
                    ->whereBetween('tanggal', [$dariInput, $sampaiInput])
                    ->whereNotNull('nomor_transaksi')->get()
                    ->keyBy('nomor_transaksi');
                $pembelianPerNomor = Pembelian::whereBetween('tanggal', [$dariInput, $sampaiInput])
                    ->get()->keyBy('nomor_pembelian');

                $data['barisBukuKas'] = $baris->map(function ($row) use ($pemasukanPerNomor, $pengeluaranPerNomor, $pembelianPerNomor) {
                    $aksi = null;
                    $model = null;
                    $nomor = $row['nomor'] ?? null;
                    if ($nomor !== null && $nomor !== '') {
                        if (isset($pemasukanPerNomor[$nomor])) {
                            $aksi = 'hapus-pemasukan';
                            $model = $pemasukanPerNomor[$nomor];
                        } elseif (isset($pengeluaranPerNomor[$nomor])) {
                            $aksi = 'hapus-pengeluaran';
                            $model = $pengeluaranPerNomor[$nomor];
                        } elseif (isset($pembelianPerNomor[$nomor])) {
                            $aksi = 'detail-pembelian';
                            $model = $pembelianPerNomor[$nomor];
                        }
                    }

                    return [
                        'tanggal' => $row['tanggal'],
                        'nomor' => $nomor,
                        'kategori' => $row['kategori'],
                        'keterangan' => $row['keterangan'],
                        'jumlah' => (int) ($row['masuk'] > 0 ? $row['masuk'] : $row['keluar']),
                        'arah' => $row['masuk'] > 0 ? 'masuk' : 'keluar',
                        'prive' => ($row['jenis'] ?? null) === 'prive',
                        'aksi' => $aksi,
                        'model' => $model,
                        'jenisSumber' => $row['jenis'] ?? null,
                    ];
                });
                $data['paginasiBukuKas'] = null;
                $data['pesanKosongBukuKas'] = 'Belum ada arus kas pada periode ini.';
            }
        } else {
            $pembanding = null;
            $presetRentang = (string) $request->query('rentang', '');
            $labelPembanding = match ($presetRentang) {
                '31-hari' => '31 hari sebelumnya',
                'bulan-ini' => 'bulan lalu',
                'hari-ini' => 'kemarin',
                'minggu-ini' => 'minggu lalu',
                '7-hari' => '7 hari sebelumnya',
                default => null,
            };

            if ($labelPembanding !== null) {
                // Periode pembanding: sama panjang (hari kalender inklusif)
                // tepat sebelum periode terpilih. Tanpa preset tidak ada
                // baris perbandingan (keputusan pemilik 28 Des 2026).
                $panjangHari = (int) $dari->copy()->startOfDay()->diffInDays($sampai->copy()->startOfDay()) + 1;
                $pembandingDari = $dari->copy()->subDays($panjangHari)->startOfDay();
                $pembandingSampai = $dari->copy()->subDay()->endOfDay();
                $pembanding = [
                    'dari' => $pembandingDari,
                    'sampai' => $pembandingSampai,
                    'label' => $labelPembanding,
                ];
            }

            $hasilMetrik = $this->laporan->metrikDashboard($dari, $sampai, $pembanding);
            $data['metrik'] = $hasilMetrik['metrik'];
            $data['bulanGrafik'] = $hasilMetrik['bulanGrafik'];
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
    private function riwayatPengeluaranGabungan(Request $request, string $dariInput, string $sampaiInput, string $cari)
    {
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

        if ($cari !== '') {
            $cariRendah = mb_strtolower($cari);
            $baris = $baris->filter(function ($row) use ($cariRendah) {
                return str_contains(mb_strtolower((string) ($row['keterangan'] ?? '')), $cariRendah)
                    || str_contains(mb_strtolower((string) ($row['nomor'] ?? '')), $cariRendah)
                    || str_contains(mb_strtolower((string) ($row['kategori'] ?? '')), $cariRendah);
            })->values();
        }

        $halaman = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator(
            $baris->forPage($halaman, 20)->values(),
            $baris->count(),
            20,
            $halaman,
            ['path' => $request->url(), 'query' => $request->query()]
        );
    }

    public function hapusPengeluaran(Pengeluaran $pengeluaran)
    {
        $pengeluaran->delete();

        return back()->with('success', 'Pengeluaran dihapus.');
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
