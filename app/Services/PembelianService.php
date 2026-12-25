<?php

namespace App\Services;

use App\Models\Pembelian;
use App\Models\Stok;
use App\Models\StokMutasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pembelian barang ke supplier: dokumen barang masuk berharga.
 *
 * Dipakai oleh tiga pintu input: form POST /pembelian, "+ Stok" (restok) di
 * Inventaris, dan Tambah Produk dengan stok awal. Semua mencatat qty DAN
 * harga beli, sekaligus memperbarui harga beli produk supaya margin di
 * laporan memakai harga terakhir.
 */
class PembelianService
{
    /**
     * @param  array<int, array{id:int|string, qty:int, harga_beli:int, satuan?:string|null}>  $items
     *
     * @throws RuntimeException
     */
    public function simpan(
        array $items,
        string $tanggal,
        ?string $keterangan,
        ?User $oleh = null
    ): Pembelian {
        if ($items === []) {
            throw new RuntimeException('Belum ada barang yang dibeli.');
        }

        return DB::transaction(function () use ($items, $tanggal, $keterangan, $oleh) {
            $total = 0;
            $baris = [];
            $produkTerkunci = [];

            $terkunci = Stok::whereIn('id', array_column($items, 'id'))
                ->with('supplier')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($items as $item) {
                $produk = $terkunci->get((int) $item['id']);

                if (! $produk) {
                    throw new RuntimeException('Produk tidak ditemukan.');
                }

                $barisItem = $this->barisItem(
                    $produk,
                    (int) $item['qty'],
                    (int) $item['harga_beli'],
                    $item['satuan'] ?? null
                );

                $total += $barisItem['subtotal'];
                $baris[] = $barisItem;
                $produkTerkunci[] = [$produk, $barisItem];
            }

            // Ringkasan supplier untuk header pembelian: nama supplier yang
            // muncul di baris pembelian ini.
            $namaSupplier = collect($baris)
                ->map(fn ($b) => $terkunci->get($b['stok_id'])?->nama_supplier)
                ->filter(fn ($nama) => $nama && $nama !== '—')
                ->unique()
                ->implode(', ');

            $pembelian = Pembelian::create([
                'nomor_pembelian' => $this->nomorBaru(),
                'supplier' => $namaSupplier !== '' ? $namaSupplier : null,
                'sumber' => Pembelian::SUMBER_MANUAL,
                'tanggal' => $tanggal,
                'total' => $total,
                'keterangan' => $keterangan,
                'user_id' => $oleh?->id,
            ]);

            // Baris item WAJIB ikut warung header: hook `MilikWarung` mengisi
            // dari `currentWarung()` (bisa berbeda/tidak ada pada alur
            // script), sedangkan nilai eksplisit di sini selalu sama dengan
            // parent-nya.
            $baris = array_map(
                fn (array $item) => $item + ['warung_id' => $pembelian->warung_id],
                $baris
            );

            $pembelian->items()->createMany($baris);

            foreach ($produkTerkunci as [$produk, $barisItem]) {
                $produk->stok += $barisItem['qty'];
                // Harga beli produk ikut diperbarui: ini yang membuat margin di
                // laporan mengikuti harga kulakan terakhir, bukan harga lama.
                $produk->harga_beli = $barisItem['harga_beli'];
                $produk->save();

                StokMutasi::create([
                    'warung_id' => $produk->warung_id,
                    'stok_id' => $produk->id,
                    'jenis' => StokMutasi::JENIS_MASUK,
                    'jumlah' => $barisItem['qty'],
                    'stok_sesudah' => $produk->stok,
                    'keterangan' => 'Pembelian '.$pembelian->nomor_pembelian,
                    'user_id' => $oleh?->id,
                ]);
            }

            return $pembelian->load('items');
        });
    }

    /**
     * Catat satu barang masuk berharga dari Inventaris (restok / stok awal).
     *
     * @throws RuntimeException
     */
    public function catatStokMasuk(
        Stok $produk,
        int $qtyMasukan,
        int $hargaBeliMasukan,
        ?string $satuan,
        string $tanggal,
        ?string $keterangan,
        ?User $oleh,
        string $sumber = Pembelian::SUMBER_MANUAL
    ): Pembelian {
        return DB::transaction(function () use (
            $produk,
            $qtyMasukan,
            $hargaBeliMasukan,
            $satuan,
            $tanggal,
            $keterangan,
            $oleh,
            $sumber
        ) {
            $terkunci = Stok::whereKey($produk->getKey())
                ->with('supplier')
                ->lockForUpdate()
                ->first();

            if (! $terkunci) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }

            $baris = $this->barisItem($terkunci, $qtyMasukan, $hargaBeliMasukan, $satuan);
            $namaSupplier = $terkunci->nama_supplier;

            $pembelian = Pembelian::create([
                'nomor_pembelian' => $this->nomorBaru(),
                'supplier' => ($namaSupplier && $namaSupplier !== '—') ? $namaSupplier : null,
                'sumber' => $sumber,
                'tanggal' => $tanggal,
                'total' => $baris['subtotal'],
                'keterangan' => $keterangan,
                'user_id' => $oleh?->id,
            ]);

            $pembelian->items()->create($baris + ['warung_id' => $pembelian->warung_id]);

            $terkunci->stok += $baris['qty'];
            $terkunci->harga_beli = $baris['harga_beli'];
            $terkunci->save();

            StokMutasi::create([
                'warung_id' => $terkunci->warung_id,
                'stok_id' => $terkunci->id,
                'jenis' => StokMutasi::JENIS_MASUK,
                'jumlah' => $baris['qty'],
                'stok_sesudah' => $terkunci->stok,
                'keterangan' => 'Pembelian '.$pembelian->nomor_pembelian,
                'user_id' => $oleh?->id,
            ]);

            return $pembelian->load('items');
        });
    }

    /**
     * Satu baris item: qty dalam satuan dasar, harga beli per satuan dasar,
     * dan subtotal = uang yang benar-benar keluar (qty input × harga input).
     *
     * @return array{stok_id:int, supplier_id:int|null, qty:int, harga_beli:int, subtotal:int}
     *
     * @throws RuntimeException
     */
    private function barisItem(Stok $produk, int $qtyMasukan, int $hargaMasukan, ?string $satuan): array
    {
        if ($qtyMasukan < 1) {
            throw new RuntimeException("Jumlah beli '{$produk->nama_produk}' tidak valid.");
        }

        if ($hargaMasukan < 0) {
            throw new RuntimeException("Harga beli '{$produk->nama_produk}' tidak valid.");
        }

        $qtyDasar = $produk->keSatuanDasar($qtyMasukan, $satuan);
        $faktor = max(1, (int) round($qtyDasar / $qtyMasukan));
        $hargaDasar = (int) round($hargaMasukan / $faktor);

        return [
            'stok_id' => $produk->id,
            // Supplier diambil dari produk yang dibeli, bukan diketik
            // manual: satu pembelian bisa berisi barang dari beberapa
            // supplier berbeda.
            'supplier_id' => $produk->supplier_id,
            'qty' => $qtyDasar,
            'harga_beli' => $hargaDasar,
            'subtotal' => $qtyMasukan * $hargaMasukan,
        ];
    }

    /**
     * Batal pembelian: tarik kembali stoknya, lalu dokumen dihapus.
     *
     * Jejaknya tertinggal di Riwayat Stok sebagai mutasi keluar
     * "Pembatalan pembelian <nomor>". Kalau stok sudah terlanjur terjual,
     * pembatalan ditolak — lebih baik pemilik tahu daripada stok jadi minus.
     */
    public function batalkan(Pembelian $pembelian, User $oleh): Pembelian
    {
        return DB::transaction(function () use ($pembelian, $oleh) {
            foreach ($pembelian->items as $item) {
                $produk = Stok::whereKey($item->stok_id)->lockForUpdate()->first();

                if (! $produk) {
                    continue;
                }

                if ($produk->stok < $item->qty) {
                    throw new RuntimeException(
                        "Stok '{$produk->nama_produk}' sudah terpakai, pembelian tidak bisa dibatalkan."
                    );
                }

                $produk->stok -= $item->qty;
                $produk->save();

                StokMutasi::create([
                    'warung_id' => $produk->warung_id,
                    'stok_id' => $produk->id,
                    'jenis' => StokMutasi::JENIS_KELUAR,
                    'jumlah' => $item->qty,
                    'stok_sesudah' => $produk->stok,
                    'keterangan' => 'Pembatalan pembelian '.$pembelian->nomor_pembelian,
                    'user_id' => $oleh->id,
                ]);
            }

            $pembelian->delete();

            return $pembelian;
        });
    }

    private function nomorBaru(): string
    {
        return 'BLI-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(6));
    }
}
