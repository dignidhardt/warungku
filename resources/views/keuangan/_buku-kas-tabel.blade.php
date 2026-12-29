@if ($jenisBukuKas === 'pemasukan')
    @include('keuangan._tabel-pemasukan')
@elseif ($jenisBukuKas === 'pengeluaran')
    @include('keuangan._tabel-pengeluaran')
@else
    <div class="kartu">
        <h3>Rincian Arus Kas</h3>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Transaksi</th>
                        <th>Kategori</th>
                        <th>Keterangan</th>
                        <th class="angka">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($baris as $row)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($row['tanggal'])->translatedFormat('d M Y') }}</td>
                            <td>{{ $row['nomor'] ?: '—' }}</td>
                            <td>
                                {{ $row['kategori'] }}
                                @if ($row['jenis'] === 'prive')
                                    <span class="lencana kuning">Prive</span>
                                @endif
                            </td>
                            <td class="kecil">{{ $row['keterangan'] }}</td>
                            <td class="angka {{ $row['masuk'] > 0 ? 'hijau' : 'merah' }}">
                                {{ uang($row['masuk'] > 0 ? $row['masuk'] : $row['keluar']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada arus kas pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex aksi-cetak aksi-cetak-bawah tanpa-cetak">
            <button type="button" class="tombol abu tombol-pdf" onclick="window.print()" aria-label="Cetak" title="Cetak">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M6 2h8l4 4v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path>
                    <path d="M14 2v4h4"></path>
                    <text x="12" y="17" text-anchor="middle" font-size="6.5" font-weight="700" fill="currentColor" stroke="none">PDF</text>
                </svg>
            </button>
        </div>
    </div>
@endif

{{-- Modal simpan selalu dimuat di semua jenis tab Buku Kas (dengan penjaga
     peran yang sama seperti tombol tambahnya) supaya menu sidebar kanan
     bisa membuka popup yang sama dari tab mana pun. --}}
@if (auth()->user()->isAdmin())
    @include('keuangan._modal-pemasukan')
@endif
@if (auth()->user()->isAdmin() || auth()->user()->isGudang())
    @include('keuangan._modal-pengeluaran')
@endif

@push('skrip')
<script>
(function () {
    'use strict';

    // --- Pencarian langsung: ketikan langsung men-submit form (debounce).
    const form = document.getElementById('form-buku-kas');
    const cariInput = document.getElementById('cari');
    if (form && cariInput) {
        let timer = null;
        cariInput.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { form.requestSubmit(); }, 300);
        });
    }

    // --- Dropdown Filter Jenis (corong): item terpilih = submit dengan
    //     hidden `jenis` baru. Klik-luar menutup; tombol dicek via contains
    //     karena tombol berisi anak SVG/span.
    const tombolJenis = document.getElementById('tombol-filter-jenis');
    const menuJenis = document.getElementById('menu-filter-jenis');
    const jenisHidden = document.getElementById('jenis-buku-kas');
    if (tombolJenis && menuJenis && form) {
        function setMenuJenis(terbuka) {
            menuJenis.hidden = !terbuka;
            tombolJenis.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
        }
        tombolJenis.addEventListener('click', function () {
            setMenuJenis(menuJenis.hidden);
        });
        menuJenis.querySelectorAll('.dropdown-jenis-item').forEach(function (item) {
            item.addEventListener('click', function () {
                if (jenisHidden) jenisHidden.value = item.dataset.jenis;
                setMenuJenis(false);
                form.requestSubmit();
            });
        });
        document.addEventListener('click', function (ev) {
            if (!menuJenis.hidden && !tombolJenis.contains(ev.target)) setMenuJenis(false);
        });
    }

    // --- Menu sidebar kanan: buka modal yang sama seperti tombol tambah.
    document.querySelectorAll('[data-buka-modal]').forEach(function (pemicu) {
        pemicu.addEventListener('click', function (ev) {
            ev.preventDefault();
            const modal = document.getElementById('modal-' + pemicu.dataset.bukaModal);
            if (!modal) return;
            modal.hidden = false;
            const pertama = modal.querySelector('select, input');
            if (pertama) pertama.focus();
        });
    });
})();
</script>
@endpush
