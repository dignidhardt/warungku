@push('gaya')
<style>
    .modal-kotak .bidang .tanggal-field { width: 100%; }
</style>
@endpush

<div class="kartu">
    @if (auth()->user()->isAdmin() || auth()->user()->isGudang())
        <div class="flex" style="margin-bottom:18px;">
            <button type="button" class="tombol-tambah-baris" id="tombol-tambah-pengeluaran"
                    aria-label="Tambah Pengeluaran" title="Tambah Pengeluaran">＋</button>
        </div>
    @endif

    <div class="tabel-bungkus">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Transaksi</th>
                    <th>Kategori</th>
                    <th>Keterangan</th>
                    <th class="angka">Jumlah</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($riwayat as $baris)
                    <tr>
                        <td>{{ $baris['tanggal']->translatedFormat('d M Y') }}</td>
                        @if ($baris['jenis'] === 'pengeluaran')
                            <td>{{ $baris['nomor'] ?: '—' }}</td>
                            <td>
                                {{ $baris['kategori'] }}
                                @if ($baris['adalah_prive'])
                                    <span class="lencana kuning">Prive</span>
                                @endif
                            </td>
                            <td class="kecil">{{ $baris['keterangan'] ?: '—' }}</td>
                            <td class="angka">{{ uang($baris['jumlah']) }}</td>
                            <td class="kanan">
                                <form action="{{ route('keuangan.pengeluaran.hapus', $baris['model']) }}" method="POST"
                                      data-konfirmasi="Hapus pengeluaran {{ $baris['kategori'] }} {{ uang($baris['jumlah']) }}?"
                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol merah kecil">Hapus</button>
                                </form>
                            </td>
                        @else
                            <td><a href="{{ route('pembelian.show', $baris['model']) }}">{{ $baris['nomor'] }}</a></td>
                            <td><span class="lencana abu">Pembelian</span></td>
                            <td class="kecil">{{ $baris['keterangan'] }}</td>
                            <td class="angka">{{ uang($baris['jumlah']) }}</td>
                            <td class="kanan">
                                <a href="{{ route('pembelian.show', $baris['model']) }}" class="tombol abu kecil">Detail</a>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="kosong">Belum ada pengeluaran.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($riwayat->hasPages())
        <div class="paginasi">
            <div class="tautan">{{ $riwayat->links('pagination::warungku') }}</div>
        </div>
    @endif
</div>

@push('skrip')
<script>
(function () {
    'use strict';

    const modal = document.getElementById('modal-pengeluaran');

    if (!modal) {
        return;
    }

    const tombolTambah = document.getElementById('tombol-tambah-pengeluaran');
    const btnTutup = document.getElementById('btn-tutup-pengeluaran');
    const btnBatal = document.getElementById('btn-batal-pengeluaran');
    const pilihKategori = document.getElementById('kategori_id');

    function tutup() {
        modal.hidden = true;
    }

    if (tombolTambah) tombolTambah.addEventListener('click', function () {
        modal.hidden = false;
        pilihKategori.focus();
    });

    btnTutup.addEventListener('click', tutup);
    btnBatal.addEventListener('click', tutup);

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            tutup();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) {
            tutup();
        }
    });
})();
</script>
@endpush
