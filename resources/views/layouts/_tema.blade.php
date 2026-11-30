{{-- Tema gelap/terang: baca pilihan tersimpan SEBELUM CSS dimuat supaya
     tidak ada kedipan (FOUC) saat halaman dibuka. Default: terang. --}}
<script>
    (function () {
        try {
            if (localStorage.getItem('warungku-tema') === 'gelap') {
                document.documentElement.dataset.tema = 'gelap';
            } else {
                document.documentElement.dataset.tema = 'terang';
            }
        } catch (e) {
            document.documentElement.dataset.tema = 'terang';
        }
    })();
</script>
