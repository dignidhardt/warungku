<?php

namespace App\Services;

use App\Models\Pengeluaran;
use App\Models\Transaksi;
use App\Models\TutupBuku;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tutup buku harian (cash opname).
 *
 * Inti fiturnya bukan menyimpan angka, tapi MEMBANDINGKAN dua angka: uang tunai
 * yang seharusnya ada menurut catatan, dengan uang fisik yang dihitung kasir.
 * Selisihnya sengaja disimpan apa adanya. Kalau sistem hanya menyimpan "sudah
 * cocok", selisih kecil yang berulang (tanda uang hilang) tidak akan pernah
 * terlihat.
 */
class TutupBukuService
{
    /**
     * Uang tunai yang seharusnya ada pada satu tanggal.
     *
     * Rumus: penjualan tunai - retur tunai - pengeluaran tunai - prive.
     * Penjualan non-tunai tidak dihitung karena uangnya tidak ada di laci.
     */
    public function kasSeharusnya(Carbon $tanggal): int
    {
        return array_sum($this->rincianKas($tanggal)['total']);
    }

    /**
     * Rincian perhitungan kas, supaya kasir bisa memastikan sendiri angka yang
     * muncul di layar bukan angka misterius.
     *
     * @return array{penjualan:int, retur:int, pengeluaran:int, prive:int, total:array<string,int>}
     */
    public function rincianKas(Carbon $tanggal): array
    {
        $mulai = $tanggal->copy()->startOfDay();
        $selesai = $tanggal->copy()->endOfDay();
        $dari = $mulai->toDateString();
        $sampai = $selesai->toDateString();

        $penjualanTunai = (int) Transaksi::aktif()
            ->tunai()
            ->whereBetween('created_at', [$mulai, $selesai])
            ->sum('grand_total');

        $returTunai = (int) Transaksi::aktif()
            ->tunai()
            ->whereBetween('created_at', [$mulai, $selesai])
            ->sum('dikembalikan');

        $pengeluarans = Pengeluaran::with('kategoriPengeluaran')
            ->whereBetween('tanggal', [$dari, $sampai])
            ->get();

        $operasional = (int) $pengeluarans->filter(fn ($row) => ! $row->adalah_prive)->sum('jumlah');
        $prive = (int) $pengeluarans->filter(fn ($row) => $row->adalah_prive)->sum('jumlah');

        return [
            'penjualan' => $penjualanTunai,
            'retur' => $returTunai,
            'operasional' => $operasional,
            'prive' => $prive,
            'total' => [
                'Penjualan tunai' => $penjualanTunai,
                'Retur tunai' => -$returTunai,
                'Pengeluaran operasional' => -$operasional,
                'Prive' => -$prive,
            ],
        ];
    }

    /**
     * Simpan tutup buku satu hari.
     *
     * Alasan selisih dipisah dari catatan: alasan menjawab "kenapa angkanya
     * beda", sedangkan catatan bebas untuk hal lain. Saat kas pas, alasan
     * otomatis dikosongkan supaya tidak ada penjelasan untuk selisih yang
     * tidak ada.
     *
     * Rincian kas dan daftar nota hari itu ikut di-SNAPSHOT. Keduanya bisa
     * berubah setelah tutup buku (retur, pembatalan, pengeluaran susulan),
     * sehingga angka yang dulu disetujui tidak lagi bisa direkonstruksi bila
     * hanya disimpan sebagai hasil hitung ulang.
     *
     * @throws RuntimeException
     */
    public function simpan(
        Carbon $tanggal,
        int $kasFisik,
        ?string $alasanSelisih,
        ?string $catatan = null,
        ?User $oleh = null
    ): TutupBuku {
        if ($kasFisik < 0) {
            throw new RuntimeException('Uang fisik tidak boleh negatif.');
        }

        return DB::transaction(function () use ($tanggal, $kasFisik, $alasanSelisih, $catatan, $oleh) {
            $rincian = $this->rincianKas($tanggal);
            $seharusnya = array_sum($rincian['total']);
            $selisih = $kasFisik - $seharusnya;

            $alasan = trim((string) $alasanSelisih);

            if ($selisih === 0) {
                $alasan = '';
            } elseif ($alasan === '') {
                // Pagar terakhir: controller sudah memvalidasi, tetapi service
                // ini juga dipanggil dari tempat lain. Selisih tanpa alasan
                // tidak bisa ditelusuri.
                throw new RuntimeException('Alasan selisih wajib diisi kalau uang fisik tidak cocok.');
            }

            // Daftar nota hari itu: nomor + id, supaya tiap baris bisa
            // ditautkan ke laman struk yang sudah ada.
            $daftarKode = Transaksi::whereBetween('created_at', [
                $tanggal->copy()->startOfDay(),
                $tanggal->copy()->endOfDay(),
            ])
                ->orderBy('id')
                ->get(['id', 'nomor_transaksi'])
                ->map(fn (Transaksi $trx) => [
                    'id' => $trx->id,
                    'nomor' => $trx->nomor_transaksi,
                ])
                ->values()
                ->all();

            // unique(tanggal) menolak tutup buku ganda untuk hari yang sama.
            // Tanpa ini, satu hari bisa punya dua catatan dengan selisih
            // berbeda dan tidak ada yang tahu mana yang benar.
            $tutup = TutupBuku::updateOrCreate(
                ['tanggal' => $tanggal->toDateString()],
                [
                    'kas_seharusnya' => $seharusnya,
                    'kas_fisik' => $kasFisik,
                    'selisih' => $selisih,
                    'alasan_selisih' => $alasan !== '' ? $alasan : null,
                    'rincian' => $rincian,
                    'daftar_kode_transaksi' => $daftarKode,
                    'catatan' => $catatan,
                    'user_id' => $oleh?->id,
                ]
            );

            // Tandai transaksi hari itu sebagai sudah masuk tutup buku, supaya
            // perubahan setelah tutup buku bisa dideteksi.
            Transaksi::whereBetween('created_at', [
                $tanggal->copy()->startOfDay(),
                $tanggal->copy()->endOfDay(),
            ])->update(['tutup_buku_id' => $tutup->id]);

            return $tutup;
        });
    }

    /**
     * Tutup buku yang sudah tersimpan pada satu tanggal, bila ada.
     *
     * Dipakai laman Tutup Buku supaya hari yang sudah ditutup menampilkan
     * angka tersimpan, bukan form kosong yang mengundang simpan ganda.
     */
    public function untukTanggal(Carbon $tanggal): ?TutupBuku
    {
        return TutupBuku::where('tanggal', $tanggal->toDateString())
            ->with('user')
            ->first();
    }
}
