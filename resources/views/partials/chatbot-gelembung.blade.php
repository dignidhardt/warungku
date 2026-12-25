@if (currentWarung() !== null && ! request()->routeIs('chatbot.index'))
<button type="button" id="chatbot-gelembung" class="chatbot-gelembung" aria-label="Buka Chatbot" aria-expanded="false" title="Chatbot" data-riwayat="{{ route('chatbot.riwayat.data') }}">
    <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
</button>

<div id="chatbot-panel" class="chatbot-panel" hidden role="dialog" aria-label="Chatbot">
    <div class="chatbot-kepala">
        <strong>Chatbot</strong>
        <span class="lencana biru">Asisten AI</span>
        <span style="flex: 1;" aria-hidden="true"></span>
        <a href="{{ route('chatbot.riwayat') }}" class="chatbot-tutup" aria-label="Riwayat Percakapan" title="Riwayat Percakapan">Riwayat</a>
        <button type="button" class="chatbot-tutup" id="chatbot-tutup" aria-label="Tutup Chatbot" title="Tutup">×</button>
    </div>

    <div class="chatbot-isi" id="chatbot-isi">
        <p class="redup kecil chatbot-kosong" id="chatbot-kosong">Belum ada percakapan. Tanyakan misalnya: "Berapa penjualan hari ini?"</p>
    </div>

    <form class="chatbot-form" id="chatbot-form" action="{{ route('chatbot.kirim') }}" method="POST">
        @csrf
        <textarea id="chatbot-pesan" name="pesan" rows="2" maxlength="2000" required placeholder="Tulis pertanyaan…"></textarea>
        <button type="submit" class="tombol" id="chatbot-kirim">Kirim</button>
    </form>

    <form class="chatbot-hapus-wrap" id="chatbot-hapus-form" action="{{ route('chatbot.hapus') }}" method="POST" hidden>
        @csrf
        @method('DELETE')
        <button type="submit" class="tombol abu kecil">Hapus riwayat</button>
    </form>

    <p class="redup kecil chatbot-catatan">Jawaban bisa keliru — periksa angka penting di laman data.</p>
</div>

<script>
(function () {
    'use strict';

    var metaCsrf = document.querySelector('meta[name="csrf-token"]');
    var csrf = metaCsrf ? metaCsrf.getAttribute('content') : '';

    var gelembung = document.getElementById('chatbot-gelembung');
    var panel = document.getElementById('chatbot-panel');
    var isi = document.getElementById('chatbot-isi');
    var kosong = document.getElementById('chatbot-kosong');
    var form = document.getElementById('chatbot-form');
    var pesanInput = document.getElementById('chatbot-pesan');
    var tombolKirim = document.getElementById('chatbot-kirim');
    var hapusForm = document.getElementById('chatbot-hapus-form');
    var tombolTutup = document.getElementById('chatbot-tutup');

    if (!gelembung || !panel || !isi || !form || !pesanInput || !tombolKirim || !hapusForm || !tombolTutup) {
        return;
    }

    var urlRiwayat = gelembung.getAttribute('data-riwayat');

    function gulirBawah() {
        isi.scrollTop = isi.scrollHeight;
    }

    function buatBaris(peran, teks, waktu, kelasTambahan) {
        var baris = document.createElement('div');
        baris.className = 'baris-gelembung ' + (peran === 'user' ? 'kanan' : 'kiri');

        var kotak = document.createElement('div');
        kotak.className = 'gelembung ' + (peran === 'user' ? 'gelembung-user' : 'gelembung-assistant') + (kelasTambahan ? ' ' + kelasTambahan : '');

        var isiPesan = document.createElement('div');
        isiPesan.className = 'gelembung-isi';
        isiPesan.textContent = teks || '';

        var waktuEl = document.createElement('div');
        waktuEl.className = 'gelembung-waktu';
        waktuEl.textContent = waktu || '';

        kotak.appendChild(isiPesan);
        kotak.appendChild(waktuEl);
        baris.appendChild(kotak);

        return baris;
    }

    function tampilkanKosong(b) {
        if (!kosong) {
            return;
        }
        kosong.hidden = !b;
        if (b) {
            isi.appendChild(kosong);
        }
    }

    function kosongkanDaftar() {
        while (isi.firstChild) {
            isi.removeChild(isi.firstChild);
        }
    }

    function hapusGalat() {
        var lama = panel.querySelector('.chatbot-galat');
        if (lama) {
            lama.parentNode.removeChild(lama);
        }
    }

    function tampilkanGalat(teks) {
        hapusGalat();
        var galat = document.createElement('p');
        galat.className = 'redup kecil chatbot-galat';
        galat.textContent = teks;
        panel.insertBefore(galat, form);
    }

    function muatRiwayat() {
        return fetch(urlRiwayat, { headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok, data: data };
                });
            })
            .then(function (hasil) {
                var data = hasil.data || {};
                var pesans = Array.isArray(data.pesans) ? data.pesans : [];

                if (!hasil.ok || !data.ok) {
                    tampilkanGalat(data.galat || 'Gagal memuat percakapan.');
                    return;
                }

                kosongkanDaftar();
                pesans.forEach(function (pesan) {
                    isi.appendChild(buatBaris(pesan.peran, pesan.isi, pesan.waktu));
                });
                tampilkanKosong(pesans.length === 0);
                hapusForm.hidden = pesans.length === 0;
                gulirBawah();
            })
            .catch(function () {
                tampilkanGalat('Gagal memuat percakapan.');
            });
    }

    function bukaPanel(b) {
        panel.hidden = !b;
        gelembung.setAttribute('aria-expanded', b ? 'true' : 'false');
        if (b) {
            muatRiwayat();
        }
    }

    gelembung.addEventListener('click', function () {
        bukaPanel(panel.hidden);
    });

    tombolTutup.addEventListener('click', function () {
        bukaPanel(false);
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !panel.hidden) {
            bukaPanel(false);
        }
    });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();

        var teks = pesanInput.value.trim();
        if (teks === '') {
            return;
        }

        hapusGalat();
        tampilkanKosong(false);

        var barisUser = buatBaris('user', teks, '');
        var barisTunggu = buatBaris('assistant', 'Mencari jawaban…', '', 'chatbot-menunggu');
        isi.appendChild(barisUser);
        isi.appendChild(barisTunggu);
        gulirBawah();

        tombolKirim.disabled = true;

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (r) {
            return r.json().then(function (data) {
                return { ok: r.ok, data: data };
            });
        }).then(function (hasil) {
            var data = hasil.data || {};
            var pesans = Array.isArray(data.pesans) ? data.pesans : [];

            if (hasil.ok && data.ok) {
                barisUser.parentNode && barisUser.parentNode.removeChild(barisUser);
                barisTunggu.parentNode && barisTunggu.parentNode.removeChild(barisTunggu);
                pesans.forEach(function (pesan) {
                    isi.appendChild(buatBaris(pesan.peran, pesan.isi, pesan.waktu));
                });
                tampilkanKosong(false);
                hapusForm.hidden = false;
                pesanInput.value = '';
                gulirBawah();
            } else {
                barisUser.parentNode && barisUser.parentNode.removeChild(barisUser);
                barisTunggu.parentNode && barisTunggu.parentNode.removeChild(barisTunggu);
                tampilkanKosong(isi.querySelector('.baris-gelembung') === null);
                tampilkanGalat(data.galat || 'Gagal mengirim pesan.');
                pesanInput.focus();
            }
        }).catch(function () {
            barisUser.parentNode && barisUser.parentNode.removeChild(barisUser);
            barisTunggu.parentNode && barisTunggu.parentNode.removeChild(barisTunggu);
            tampilkanKosong(isi.querySelector('.baris-gelembung') === null);
            tampilkanGalat('Gagal mengirim pesan.');
            pesanInput.focus();
        }).finally(function () {
            tombolKirim.disabled = false;
        });
    });

    hapusForm.addEventListener('submit', function (ev) {
        ev.preventDefault();

        if (!confirm('Hapus riwayat dari tampilan? Arsip percakapan tetap tersimpan di server.')) {
            return;
        }

        fetch(hapusForm.action, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            }
        }).then(function (r) {
            return r.json().then(function (data) {
                return { ok: r.ok, data: data };
            });
        }).then(function (hasil) {
            var data = hasil.data || {};

            if (hasil.ok && data.ok) {
                kosongkanDaftar();
                tampilkanKosong(true);
                hapusForm.hidden = true;
                hapusGalat();
            } else {
                tampilkanGalat(data.galat || 'Gagal menghapus percakapan.');
            }
        }).catch(function () {
            tampilkanGalat('Gagal menghapus percakapan.');
        });
    });
})();
</script>
@endif
