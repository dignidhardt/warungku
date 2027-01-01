<?php

namespace App\Services;

use App\Models\Pemasukan;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\Retur;
use App\Models\Stok;
use App\Models\Transaksi;
use App\Support\GrafikMetrik;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan laporan dipisah dari controller supaya angka yang tampil di
 * halaman, Excel, dan PDF dihitung dengan cara yang sama.
 */
class LaporanService
{
    /**
     * Ambil transaksi pada rentang tanggal tertentu.
     *
     * Memakai whereBetween, bukan whereMonth/whereYear/YEAR(), agar portabel
     * dan tetap memakai index created_at.
     */
    public function transaksiPeriode(int $bulan, int $tahun): Collection
    {
        [$mulai, $selesai] = $this->rentangBulan($bulan, $tahun);

        return $this->transaksiRentang($mulai, $selesai);
    }

    public function transaksiRentang(Carbon $mulai, Carbon $selesai): Collection
    {
        return Transaksi::aktif()
            ->whereBetween('created_at', [$mulai, $selesai])
            ->with('kasir')
            ->latest()
            ->get();
    }

    public function transaksiHariIni(): Collection
    {
        return Transaksi::aktif()
            ->whereBetween('created_at', [Carbon::today(), Carbon::today()->endOfDay()])
            ->with('kasir')
            ->latest()
            ->get();
    }

    /**
     * Ringkasan penjualan untuk satu periode.
     *
     * @return array{omzet:int, laba:int, jumlah_transaksi:int, jumlah_item:int, retur:int, diskon:int}
     */
    public function ringkasan(Collection $transaksi): array
    {
        $hargaBeli = $this->petaHargaBeli();

        $omzet = 0;
        $laba = 0;
        $jumlahItem = 0;
        $retur = 0;
        $diskon = 0;

        foreach ($transaksi as $row) {
            $omzet += (int) $row->grand_total;
            $laba += $row->hitungLaba($hargaBeli);
            $retur += (int) $row->dikembalikan;
            $diskon += (int) $row->diskon;

            foreach ($row->items as $item) {
                $jumlahItem += (int) ($item['qty'] ?? 0);
            }
        }

        return [
            'omzet' => $omzet,
            'laba' => $laba,
            'jumlah_transaksi' => $transaksi->count(),
            'jumlah_item' => $jumlahItem,
            'retur' => $retur,
            'diskon' => $diskon,
        ];
    }

    /**
     * Laporan laba rugi lengkap untuk satu periode.
     *
     * Susunannya:
     *   Omzet bersih      = penjualan - retur
     *   Harga pokok       = harga beli barang yang terjual
     *   Laba kotor        = omzet bersih - harga pokok
     *   Biaya operasional = pengeluaran non-prive
     *   Laba bersih       = laba kotor - biaya operasional
     *
     * Prive sengaja tidak masuk biaya: itu pengambilan uang pribadi pemilik,
     * bukan ongkos menjalankan usaha. Kalau dimasukkan, laba terlihat lebih
     * kecil dari kenyataan dan pemilik salah menilai usahanya.
     *
     * @return array<string, int|array>
     */
    public function labaRugi(int $bulan, int $tahun): array
    {
        [$mulai, $selesai] = $this->rentangBulan($bulan, $tahun);

        return $this->labaRugiRentang($mulai, $selesai);
    }

    public function labaRugiRentang(Carbon $mulai, Carbon $selesai): array
    {
        $transaksi = $this->transaksiRentang($mulai, $selesai);

        $penjualan = (int) $transaksi->sum('grand_total');
        $retur = (int) $transaksi->sum('dikembalikan');
        $omzetBersih = $penjualan - $retur;

        // Harga pokok penjualan dihitung dari harga beli yang TERSIMPAN di
        // rincian nota, bukan harga beli produk saat ini. Kalau memakai harga
        // sekarang, laporan bulan lalu berubah setiap kali harga kulakan naik.
        $hpp = 0;
        foreach ($transaksi as $row) {
            foreach ($row->items as $item) {
                $hpp += (int) ($item['harga_beli'] ?? 0) * (int) ($item['qty'] ?? 0);
            }
        }

        $labaKotor = $omzetBersih - $hpp;

        $pengeluaran = Pengeluaran::with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get();

        $biayaOperasional = (int) $pengeluaran->filter(fn ($row) => ! $row->adalah_prive)->sum('jumlah');
        $prive = (int) $pengeluaran->filter(fn ($row) => $row->adalah_prive)->sum('jumlah');

        $labaBersih = $labaKotor - $biayaOperasional;

        // Rincian biaya per kategori untuk ditampilkan di laporan.
        $perKategori = $pengeluaran
            ->filter(fn ($row) => ! $row->adalah_prive)
            ->groupBy('kategori')
            ->map(fn (Collection $rows) => (int) $rows->sum('jumlah'))
            ->sortDesc();

        $pembelian = (int) Pembelian::whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->sum('total');

        return [
            'penjualan' => $penjualan,
            'retur' => $retur,
            'omzet_bersih' => $omzetBersih,
            'hpp' => $hpp,
            'laba_kotor' => $labaKotor,
            'biaya_operasional' => $biayaOperasional,
            'prive' => $prive,
            'laba_bersih' => $labaBersih,
            'pembelian' => $pembelian,
            'per_kategori' => $perKategori,
            'jumlah_transaksi' => $transaksi->count(),
        ];
    }

    /**
     * Seri harian satu bulan kalender untuk grafik Beranda.
     *
     * @return array{
     *     bulan: string,
     *     jumlah_hari: int,
     *     harian: array<int, array<string, int>|null>
     * }
     */
    public function seriHarianBulan(Carbon $awalBulan): array
    {
        $mulai = $awalBulan->copy()->startOfMonth()->startOfDay();
        $selesai = $mulai->copy()->endOfMonth()->endOfDay();
        $jumlahHari = (int) $mulai->daysInMonth;
        $hariIni = Carbon::today();

        $harian = [];
        for ($hari = 1; $hari <= 31; $hari++) {
            if ($hari > $jumlahHari || $mulai->copy()->day($hari)->greaterThan($hariIni)) {
                $harian[$hari] = null;

                continue;
            }

            $harian[$hari] = [
                'penjualan' => 0,
                'retur' => 0,
                'omzet_bersih' => 0,
                'hpp' => 0,
                'laba_kotor' => 0,
                'biaya_operasional' => 0,
                'prive' => 0,
                'laba_bersih' => 0,
                'jumlah_transaksi' => 0,
            ];
        }

        foreach ($this->transaksiRentang($mulai, $selesai) as $row) {
            $hari = (int) $row->created_at->day;

            if (! is_array($harian[$hari] ?? null)) {
                continue;
            }

            $harian[$hari]['penjualan'] += (int) $row->grand_total;
            $harian[$hari]['retur'] += (int) $row->dikembalikan;
            $harian[$hari]['jumlah_transaksi']++;

            foreach ($row->items as $item) {
                $harian[$hari]['hpp'] += (int) ($item['harga_beli'] ?? 0) * (int) ($item['qty'] ?? 0);
            }
        }

        $pengeluaran = Pengeluaran::query()
            ->with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get(['tanggal', 'jumlah', 'kategori_id']);

        foreach ($pengeluaran as $row) {
            $hari = (int) $row->tanggal->day;

            if (! is_array($harian[$hari] ?? null)) {
                continue;
            }

            if ($row->adalah_prive) {
                $harian[$hari]['prive'] += (int) $row->jumlah;
            } else {
                $harian[$hari]['biaya_operasional'] += (int) $row->jumlah;
            }
        }

        foreach ($harian as $hari => $data) {
            if ($data === null) {
                continue;
            }

            $harian[$hari]['omzet_bersih'] = $data['penjualan'] - $data['retur'];
            $harian[$hari]['laba_kotor'] = $harian[$hari]['omzet_bersih'] - $data['hpp'];
            $harian[$hari]['laba_bersih'] = $harian[$hari]['laba_kotor'] - $data['biaya_operasional'];
        }

        return [
            'bulan' => $mulai->format('Y-m'),
            'jumlah_hari' => $jumlahHari,
            'harian' => $harian,
        ];
    }

    /**
     * Seri harian untuk rentang inklusif arbitrary (grafik Ringkasan).
     *
     * Sumber sama persis dengan seriHarianBulan(): transaksiRentang untuk
     * penjualan/retur/HPP/jumlah transaksi, pengeluaran per tanggal untuk
     * biaya operasional/prive; turunan per hari dihitung dengan rumus sama.
     * Kunci memakai string tanggal `Y-m-d`; tanggal masa depan bernilai null.
     *
     * @return array{
     *     label: string,
     *     jumlah_hari: int,
     *     harian: array<string, array<string, int>|null>
     * }
     */
    public function seriHarianRentang(Carbon $dari, Carbon $sampai): array
    {
        $mulai = $dari->copy()->startOfDay();
        $selesaiHari = $sampai->copy()->startOfDay();
        $hariIni = Carbon::today();

        $harian = [];
        for ($t = $mulai->copy(); $t->lessThanOrEqualTo($selesaiHari); $t->addDay()) {
            $kunci = $t->toDateString();
            $harian[$kunci] = $t->greaterThan($hariIni) ? null : [
                'penjualan' => 0,
                'retur' => 0,
                'omzet_bersih' => 0,
                'hpp' => 0,
                'laba_kotor' => 0,
                'biaya_operasional' => 0,
                'prive' => 0,
                'laba_bersih' => 0,
                'jumlah_transaksi' => 0,
            ];
        }

        foreach ($this->transaksiRentang($dari, $sampai) as $row) {
            $kunci = $row->created_at->toDateString();
            if (! is_array($harian[$kunci] ?? null)) {
                continue;
            }
            $harian[$kunci]['penjualan'] += (int) $row->grand_total;
            $harian[$kunci]['retur'] += (int) $row->dikembalikan;
            $harian[$kunci]['jumlah_transaksi']++;
            foreach ($row->items as $item) {
                $harian[$kunci]['hpp'] += (int) ($item['harga_beli'] ?? 0) * (int) ($item['qty'] ?? 0);
            }
        }

        $pengeluaran = Pengeluaran::query()
            ->with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesaiHari->toDateString()])
            ->get(['tanggal', 'jumlah', 'kategori_id']);

        foreach ($pengeluaran as $row) {
            $kunci = $row->tanggal->toDateString();
            if (! is_array($harian[$kunci] ?? null)) {
                continue;
            }
            if ($row->adalah_prive) {
                $harian[$kunci]['prive'] += (int) $row->jumlah;
            } else {
                $harian[$kunci]['biaya_operasional'] += (int) $row->jumlah;
            }
        }

        foreach ($harian as $kunci => $data) {
            if ($data === null) {
                continue;
            }
            $harian[$kunci]['omzet_bersih'] = $data['penjualan'] - $data['retur'];
            $harian[$kunci]['laba_kotor'] = $harian[$kunci]['omzet_bersih'] - $data['hpp'];
            $harian[$kunci]['laba_bersih'] = $harian[$kunci]['laba_kotor'] - $data['biaya_operasional'];
        }

        $label = $mulai->isSameDay($selesaiHari)
            ? $mulai->translatedFormat('j M Y')
            : $mulai->translatedFormat('j M Y').' – '.$selesaiHari->translatedFormat('j M Y');

        return [
            'label' => $label,
            'jumlah_hari' => count($harian),
            'harian' => $harian,
        ];
    }

    /**
     * Metrik ringkas untuk grafik Beranda pada satu rentang tanggal.
     *
     * @return array{
     *     metrik: list<array{kunci:string, judul:string, nilai:int, rupiah:bool, info:string|null, seri:array<int, int|null>, grafik:array, banding:array{persen:float|null, selisih:int, label:string}|null}>,
     *     bulanGrafik: string
     * }
     *
     * @param  array{dari: Carbon, sampai: Carbon, label: string}|null  $pembanding
     */
    public function metrikDashboard(Carbon $dari, Carbon $sampai, ?array $pembanding = null): array
    {
        $labaRugi = $this->labaRugiRentang($dari, $sampai);
        $bandingTotal = $pembanding !== null
            ? $this->labaRugiRentang($pembanding['dari'], $pembanding['sampai'])
            : null;

        $seri = $this->seriHarianRentang($dari, $sampai);

        $definisi = [
            'omzet' => ['judul' => 'Omzet', 'kolom' => 'penjualan'],
            'omzet_bersih' => ['judul' => 'Omzet Bersih', 'kolom' => 'omzet_bersih'],
            'laba_kotor' => ['judul' => 'Laba Kotor', 'kolom' => 'laba_kotor'],
            'laba_bersih' => ['judul' => 'Laba Bersih', 'kolom' => 'laba_bersih'],
        ];

        $info = [
            'omzet' => null,
            'omzet_bersih' => $labaRugi['jumlah_transaksi'].' nota',
            'laba_kotor' => 'HPP '.uang($labaRugi['hpp']),
            'laba_bersih' => 'Setelah biaya operasional',
        ];

        $metrik = [];

        foreach ($definisi as $kunci => $baris) {
            $seriMetrik = [];
            foreach ($seri['harian'] as $tanggal => $dataHari) {
                $seriMetrik[$tanggal] = $dataHari === null ? null : (int) $dataHari[$baris['kolom']];
            }

            $nilai = (int) $labaRugi[$baris['kolom']];
            $banding = null;
            if ($pembanding !== null && $bandingTotal !== null) {
                $pembandingNilai = (int) $bandingTotal[$baris['kolom']];
                $banding = [
                    'persen' => $pembandingNilai !== 0
                        ? round(($nilai - $pembandingNilai) / abs($pembandingNilai) * 100, 1)
                        : null,
                    'selisih' => $nilai - $pembandingNilai,
                    'label' => $pembanding['label'],
                ];
            }

            $metrik[] = [
                'kunci' => $kunci,
                'judul' => $baris['judul'],
                'nilai' => $nilai,
                'rupiah' => true,
                'info' => $info[$kunci],
                'seri' => $seriMetrik,
                'grafik' => GrafikMetrik::susunRentang($seriMetrik, $dari, $sampai),
                'banding' => $banding,
            ];
        }

        return [
            'metrik' => $metrik,
            'bulanGrafik' => $seri['label'],
        ];
    }

    /**
     * Buku kas: seluruh uang masuk dan keluar pada satu periode, urut waktu.
     *
     * @return Collection<int, array{tanggal:string, keterangan:string, masuk:int, keluar:int, jenis:string}>
     */
    public function bukuKas(int $bulan, int $tahun): Collection
    {
        [$mulai, $selesai] = $this->rentangBulan($bulan, $tahun);

        return $this->bukuKasRentang($mulai, $selesai);
    }

    /**
     * Buku kas: seluruh uang masuk dan keluar pada satu periode, urut waktu.
     *
     * Tiap baris membawa kunci lama (tanggal, keterangan, masuk, keluar,
     * jenis) plus `nomor` dan `kategori` untuk kolom tabel Semua — termasuk
     * pemasukan manual, yang sebelumnya tidak ikut terhitung di tab Semua.
     *
     * @return Collection<int, array{tanggal:string, keterangan:string, masuk:int, keluar:int, jenis:string, nomor:?string, kategori:string}>
     */
    public function bukuKasRentang(Carbon $mulai, Carbon $selesai): Collection
    {
        $baris = collect();

        foreach ($this->transaksiRentang($mulai, $selesai) as $trx) {
            $baris->push([
                'tanggal' => $trx->created_at->toDateTimeString(),
                'keterangan' => 'Penjualan '.$trx->nomor_transaksi.' ('.$trx->label_metode.')',
                'masuk' => (int) $trx->grand_total,
                'keluar' => 0,
                'jenis' => 'penjualan',
                'nomor' => $trx->nomor_transaksi,
                'kategori' => 'Penjualan',
            ]);
        }

        foreach (Retur::whereBetween('tanggal', [$mulai, $selesai])->get() as $retur) {
            $baris->push([
                'tanggal' => $retur->tanggal->toDateTimeString(),
                'keterangan' => 'Retur '.$retur->nomor_retur,
                'masuk' => 0,
                'keluar' => (int) $retur->total,
                'jenis' => 'retur',
                'nomor' => $retur->nomor_retur,
                'kategori' => 'Retur',
            ]);
        }

        foreach (Pembelian::whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])->get() as $beli) {
            $baris->push([
                'tanggal' => $beli->tanggal->toDateTimeString(),
                'keterangan' => 'Pembelian '.$beli->nomor_pembelian.($beli->supplier ? ' - '.$beli->supplier : ''),
                'masuk' => 0,
                'keluar' => (int) $beli->total,
                'jenis' => 'pembelian',
                'nomor' => $beli->nomor_pembelian,
                'kategori' => 'Pembelian',
            ]);
        }

        foreach (Pengeluaran::with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get() as $keluar) {
            $prive = (bool) $keluar->kategoriPengeluaran?->adalah_prive;

            $baris->push([
                'tanggal' => $keluar->tanggal->toDateTimeString(),
                'keterangan' => $keluar->kategori.($prive ? ' - Prive' : ''),
                'masuk' => 0,
                'keluar' => (int) $keluar->jumlah,
                'jenis' => $prive ? 'prive' : 'pengeluaran',
                'nomor' => $keluar->nomor_transaksi,
                'kategori' => $keluar->kategori,
            ]);
        }

        foreach (Pemasukan::whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get() as $masuk) {
            $baris->push([
                'tanggal' => $masuk->tanggal->toDateTimeString(),
                'keterangan' => $masuk->keterangan ?: '—',
                'masuk' => (int) $masuk->jumlah,
                'keluar' => 0,
                'jenis' => 'pemasukan',
                'nomor' => $masuk->nomor_transaksi,
                'kategori' => $masuk->kategori,
            ]);
        }

        return $baris->sortBy('tanggal')->values();
    }

    /**
     * Produk terlaris pada satu periode, diagregasi dari rincian nota.
     *
     * @return Collection<int, array{nama:string, qty:int, omzet:int}>
     */
    public function produkTerlaris(Collection $transaksi, int $batas = 10): Collection
    {
        $akumulasi = [];

        foreach ($transaksi as $row) {
            foreach ($row->items as $item) {
                $nama = $item['nama'] ?? 'Tanpa nama';
                $qty = (int) ($item['qty'] ?? 0);
                $subtotal = (int) ($item['subtotal'] ?? (($item['harga'] ?? 0) * $qty));

                $akumulasi[$nama] ??= ['nama' => $nama, 'qty' => 0, 'omzet' => 0];
                $akumulasi[$nama]['qty'] += $qty;
                $akumulasi[$nama]['omzet'] += $subtotal;
            }
        }

        return collect($akumulasi)
            ->sortByDesc('qty')
            ->take($batas)
            ->values();
    }

    /**
     * Daftar tahun yang benar-benar punya transaksi, untuk pilihan filter.
     *
     * Sengaja tidak memakai YEAR(created_at): fungsi itu MySQL-only, sehingga
     * query yang sama gagal di SQLite (dipakai saat test) maupun Postgres.
     */
    public function daftarTahun(): Collection
    {
        $tahun = Transaksi::query()
            ->select('created_at')
            ->orderByDesc('created_at')
            ->pluck('created_at')
            ->map(fn ($tanggal) => (int) Carbon::parse($tanggal)->year)
            ->unique()
            ->sortDesc()
            ->values();

        if ($tahun->isEmpty()) {
            return collect([(int) date('Y')]);
        }

        return $tahun;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function rentangBulan(int $bulan, int $tahun): array
    {
        $mulai = Carbon::create($tahun, $bulan, 1)->startOfDay();

        return [$mulai, $mulai->copy()->endOfMonth()->endOfDay()];
    }

    /**
     * Peta id produk => harga beli, cadangan bila rincian nota lama belum
     * menyimpan harga_beli.
     *
     * @return array<int, int>
     */
    private function petaHargaBeli(): array
    {
        return Stok::query()
            ->select('id', 'harga_beli')
            ->pluck('harga_beli', 'id')
            ->map(fn ($harga) => (int) $harga)
            ->all();
    }
}
