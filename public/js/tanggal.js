/*
 * Field tanggal kustom: ikon kalender di kiri, teks tampil MM/DD/YY,
 * nilai yang dikirim ke server tetap dari input native (YYYY-MM-DD).
 *
 * Input native ditutupi (opacity 0) dan mengendalikan seluruh area field:
 * klik membukakan kalender native lewat showPicker(), pengetikan manual
 * diblokir supaya pengguna tidak bisa mengisi tanggal dengan format lain.
 *
 * Cara pasang:
 *   <span class="tanggal-field">
 *       <span class="tanggal-ikon">...</span>
 *       <input type="text" class="tanggal-tampil" readonly>
 *       <input type="date" class="tanggal-asli" name="tanggal">
 *   </span>
 * (markup lengkap ada di partial `partials.input-tanggal`)
 */
(function (global) {
    'use strict';

    /* "2026-12-15" -> "12/15/26"; nilai lain (termasuk kosong) -> ''. */
    const format = function (nilai) {
        const cocok = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(nilai == null ? '' : nilai));

        if (!cocok) {
            return '';
        }

        return cocok[2] + '/' + cocok[3] + '/' + cocok[1].slice(2);
    };

    /* Pasang behavior pada satu field (.tanggal-field). Idempoten:
       field yang sudah terpasang tidak dipasangi lagi. */
    const pasang = function (field) {
        if (!field || field.dataset.tanggalTerpasang === '1') {
            return;
        }

        const asli = field.querySelector('.tanggal-asli');
        const tampil = field.querySelector('.tanggal-tampil');

        if (!asli || !tampil) {
            return;
        }

        field.dataset.tanggalTerpasang = '1';
        tampil.value = format(asli.value);

        const perbarui = function () {
            tampil.value = format(asli.value);
        };

        asli.addEventListener('input', perbarui);
        asli.addEventListener('change', perbarui);

        asli.addEventListener('click', function (event) {
            event.preventDefault();

            if (typeof asli.showPicker === 'function') {
                try {
                    asli.showPicker();
                } catch (e) { /* picker bisa menolak bila diluar konteks; abaikan */ }
            }
        });

        asli.addEventListener('keydown', function (event) {
            // Blokir pengetikan manual; Tab/Enter (key lebih dari 1 karakter)
            // tetap jalan, pintasan Ctrl/Cmd juga tidak diblokir.
            if (event.key.length === 1 && !event.ctrlKey && !event.metaKey) {
                event.preventDefault();
            }
        });

        asli.addEventListener('paste', function (event) {
            event.preventDefault();
        });

        asli.addEventListener('drop', function (event) {
            event.preventDefault();
        });
    };

    /* Pasang ke semua field tanggal di halaman. */
    const pasangSemua = function () {
        document.querySelectorAll('.tanggal-field').forEach(pasang);
    };

    global.Tanggal = {
        format: format,
        pasang: pasang,
        pasangSemua: pasangSemua,
    };

    // Otomatis dipasang begitu DOM siap.
    const pasangSemuaOtomatis = function () {
        pasangSemua();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pasangSemuaOtomatis);
    } else {
        pasangSemuaOtomatis();
    }
})(window);
