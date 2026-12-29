@push('gaya')
<style>
    .modal-kotak .bidang .tanggal-field { width: 100%; }
</style>
@endpush

<div class="kartu">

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
                @forelse ($pemasukans as $item)
                    <tr>
                        <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                        <td>{{ $item->nomor_transaksi ?: '—' }}</td>
                        <td>{{ $item->kategori }}</td>
                        <td class="kecil">{{ $item->keterangan ?: '—' }}</td>
                        <td class="angka">{{ uang($item->jumlah) }}</td>
                        <td class="kanan">
                            <form action="{{ route('keuangan.pemasukan.hapus', $item) }}" method="POST"
                                  data-konfirmasi="Hapus pemasukan {{ $item->kategori }} {{ uang($item->jumlah) }}?"
                                  onsubmit="return confirm(this.dataset.konfirmasi)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tombol merah kecil">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="kosong">Belum ada pemasukan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $pemasukans->links() }}
</div>

@push('skrip')
<script>
(function () {
    'use strict';

    const modal = document.getElementById('modal-pemasukan');

    if (!modal) {
        return;
    }

    const btnTutup = document.getElementById('btn-tutup-pemasukan');
    const btnBatal = document.getElementById('btn-batal-pemasukan');
    const pilihKategori = document.getElementById('kategori-pemasukan');

    function tutup() {
        modal.hidden = true;
    }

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
