{{-- Satu renderer tabel untuk semua jenis Buku Kas (Tahap 1 penyatuan).
     Kontrak baris ternormalisasi dibangun controller; di sini tidak ada
     cabang per-jenis selain judul modul "Rincian Arus Kas" di tab Semua. --}}
@include('keuangan._tabel-buku-kas')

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

    // --- Tutup/batal/Escape modal simpan (sebelumnya duplikat di kedua
    //     partial tabel lama; kini satu tempat karena tabelnya satu).
    ['pemasukan', 'pengeluaran'].forEach(function (jenisModal) {
        const modal = document.getElementById('modal-' + jenisModal);
        if (!modal) return;
        const btnTutup = document.getElementById('btn-tutup-' + jenisModal);
        const btnBatal = document.getElementById('btn-batal-' + jenisModal);
        function tutup() { modal.hidden = true; }
        if (btnTutup) btnTutup.addEventListener('click', tutup);
        if (btnBatal) btnBatal.addEventListener('click', tutup);
        modal.addEventListener('click', function (event) {
            if (event.target === modal) tutup();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) tutup();
        });
    });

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
