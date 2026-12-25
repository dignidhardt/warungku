@php($selaluTerbuka = $selaluTerbuka ?? false)
<div id="chatbot-panel" class="chatbot-panel {{ $selaluTerbuka ? 'chatbot-panel-tetap' : '' }}" @if(!$selaluTerbuka) hidden @endif role="dialog" aria-label="Chatbot"
     data-url-sesi="{{ route('chatbot.sesi.index') }}"
     data-url-sesi-baru="{{ route('chatbot.sesi.baru') }}"
     data-url-kirim="{{ route('chatbot.kirim') }}"
     data-url-kirim-stream="{{ route('chatbot.kirim.stream') }}">
  <div class="chatbot-kepala">
    <strong>Chatbot</strong>
    <span style="flex: 1;" aria-hidden="true"></span>
    <div class="chatbot-model">
      <button type="button" class="chatbot-model-btn" id="chatbot-model-btn" aria-haspopup="listbox" aria-expanded="false"><span id="chatbot-model-label">NVIDIA Nemotron Super 3.5 VL (Free)</span><svg class="chatbot-model-panah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
      <div class="chatbot-model-menu" id="chatbot-model-menu" role="listbox" hidden>
        @foreach (config('chatbot.model_label') as $kunci => $label)
          <button type="button" class="chatbot-model-item" role="option" data-model="{{ $kunci }}">{{ $label }}</button>
        @endforeach
      </div>
    </div>
    <button type="button" class="chatbot-tutup chatbot-ikon" id="chatbot-sesi-baru" title="Percakapan Baru" aria-label="Percakapan Baru"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg></button>
    @if (!$selaluTerbuka)
      <button type="button" class="chatbot-tutup" id="chatbot-tutup" aria-label="Tutup Chatbot" title="Tutup">×</button>
    @endif
  </div>
  <div class="chatbot-badan">
    <aside class="chatbot-sesi-kiri" aria-label="Daftar sesi">
      <ul class="chatbot-daftar-sesi" id="chatbot-daftar-sesi"></ul>
      <p class="redup kecil chatbot-sesi-kosong" id="chatbot-sesi-kosong">Belum ada sesi.</p>
    </aside>
    <section class="chatbot-kanan">
      <div class="chatbot-isi" id="chatbot-isi">
        <p class="redup kecil chatbot-kosong" id="chatbot-kosong">Belum ada percakapan. Tanyakan misalnya: "Berapa penjualan hari ini?"</p>
      </div>
      <form class="chatbot-form" id="chatbot-form" action="{{ route('chatbot.kirim') }}" method="POST">
        @csrf
        <textarea id="chatbot-pesan" name="pesan" rows="1" maxlength="2000" required placeholder="Tulis pertanyaan…"></textarea>
        <button type="submit" class="tombol chatbot-kirim" id="chatbot-kirim" aria-label="Kirim" title="Kirim"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg></button>
      </form>
    </section>
  </div>
</div>
<script>
(function () {
    'use strict';

    var metaCsrf = document.querySelector('meta[name="csrf-token"]');
    var csrf = metaCsrf ? metaCsrf.getAttribute('content') : '';

    var panel = document.getElementById('chatbot-panel');
    var daftarSesi = document.getElementById('chatbot-daftar-sesi');
    var sesiKosong = document.getElementById('chatbot-sesi-kosong');
    var isi = document.getElementById('chatbot-isi');
    var kosong = document.getElementById('chatbot-kosong');
    var form = document.getElementById('chatbot-form');
    var pesanInput = document.getElementById('chatbot-pesan');
    var tombolKirim = document.getElementById('chatbot-kirim');
    var tombolSesiBaru = document.getElementById('chatbot-sesi-baru');
    var tombolModel = document.getElementById('chatbot-model-btn');
    var labelModel = document.getElementById('chatbot-model-label');
    var menuModel = document.getElementById('chatbot-model-menu');
    var itemModel = menuModel ? menuModel.querySelectorAll('.chatbot-model-item') : [];

    if (!panel || !daftarSesi || !isi || !form || !pesanInput || !tombolKirim || !tombolSesiBaru || !tombolModel || !menuModel) {
        return;
    }

    var urlSesi = panel.getAttribute('data-url-sesi');
    var urlSesiBaru = panel.getAttribute('data-url-sesi-baru');
    var urlKirim = panel.getAttribute('data-url-kirim');
    var urlKirimStream = panel.getAttribute('data-url-kirim-stream');
    var modelDefault = @json(config('chatbot.model_default'));
    var sesiAktifId = null;
    var modelAktif = modelDefault;

    var kunciValid = [];
    for (var i = 0; i < itemModel.length; i++) {
        kunciValid.push(itemModel[i].getAttribute('data-model'));
    }
    var tersimpan = null;
    try { tersimpan = localStorage.getItem('chatbot-model'); } catch (e) {}
    if (kunciValid.indexOf(tersimpan) !== -1) {
        modelAktif = tersimpan;
    }

    function perbaruiModel() {
        var label = modelDefault;
        for (var i = 0; i < itemModel.length; i++) {
            var item = itemModel[i];
            var aktif = item.getAttribute('data-model') === modelAktif;
            var teks = item.getAttribute('data-label') || item.textContent.replace(/^✓\s*/, '').trim();
            item.setAttribute('data-label', teks);
            item.textContent = teks;
            item.classList.toggle('aktif', aktif);
            if (aktif) { label = teks; }
        }
        if (labelModel) { labelModel.textContent = label; }
    }
    perbaruiModel();

    function tutupMenuModel() {
        menuModel.hidden = true;
        tombolModel.setAttribute('aria-expanded', 'false');
    }

    tombolModel.addEventListener('click', function () {
        menuModel.hidden = !menuModel.hidden;
        tombolModel.setAttribute('aria-expanded', menuModel.hidden ? 'false' : 'true');
    });

    for (var j = 0; j < itemModel.length; j++) {
        itemModel[j].addEventListener('click', function () {
            modelAktif = this.getAttribute('data-model');
            try { localStorage.setItem('chatbot-model', modelAktif); } catch (e) {}
            perbaruiModel();
            tutupMenuModel();
        });
    }

    document.addEventListener('click', function (ev) {
        if (!menuModel.hidden && !menuModel.contains(ev.target) && !tombolModel.contains(ev.target)) {
            tutupMenuModel();
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !menuModel.hidden) {
            tutupMenuModel();
        }
    });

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

        if (peran !== 'user' && typeof teks === 'string' && /https?:\/\/\S+/i.test(teks)) {
            var bagian = teks.split(/(https?:\/\/[^\s]+)/gi);
            for (var k = 0; k < bagian.length; k++) {
                if (/^https?:\/\//i.test(bagian[k])) {
                    var tautan = document.createElement('a');
                    tautan.href = bagian[k];
                    tautan.target = '_blank';
                    tautan.rel = 'noopener';
                    tautan.textContent = bagian[k];
                    isiPesan.appendChild(tautan);
                } else if (bagian[k] !== '') {
                    isiPesan.appendChild(document.createTextNode(bagian[k]));
                }
            }
        } else {
            isiPesan.textContent = teks || '';
        }

        var waktuEl = document.createElement('div');
        waktuEl.className = 'gelembung-waktu';
        waktuEl.textContent = waktu || '';

        kotak.appendChild(isiPesan);
        kotak.appendChild(waktuEl);
        baris.appendChild(kotak);

        return baris;
    }

    function tampilkanKosong(b) {
        if (!kosong) { return; }
        kosong.hidden = !b;
        if (b) { isi.appendChild(kosong); }
    }

    function kosongkanDaftar() {
        while (isi.firstChild) { isi.removeChild(isi.firstChild); }
    }

    function hapusGalat() {
        var lama = panel.querySelector('.chatbot-galat');
        if (lama) { lama.parentNode.removeChild(lama); }
    }

    function tampilkanGalat(teks) {
        hapusGalat();
        var galat = document.createElement('p');
        galat.className = 'redup kecil chatbot-galat';
        galat.textContent = teks;
        panel.insertBefore(galat, form);
    }

    function jsonGet(url) {
        return fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        });
    }

    function muatPesan(id) {
        return jsonGet('/chatbot/sesi/' + encodeURIComponent(id) + '/pesan').then(function (hasil) {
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
            gulirBawah();
        }).catch(function () {
            tampilkanGalat('Gagal memuat percakapan.');
        });
    }

    function muatSesi(jagaAktif) {
        return jsonGet(urlSesi).then(function (hasil) {
            var data = hasil.data || {};
            var daftar = Array.isArray(data.sesi) ? data.sesi : [];

            if (!hasil.ok || !data.ok) {
                tampilkanGalat(data.galat || 'Gagal memuat daftar sesi.');
                return;
            }

            var adaAktif = false;
            for (var i = 0; i < daftar.length; i++) {
                if (Number(daftar[i].id) === sesiAktifId) { adaAktif = true; }
            }
            if (jagaAktif && !adaAktif) {
                sesiAktifId = daftar.length > 0 ? Number(daftar[0].id) : null;
            } else if (!jagaAktif) {
                sesiAktifId = daftar.length > 0 ? Number(daftar[0].id) : null;
            }

            while (daftarSesi.firstChild) { daftarSesi.removeChild(daftarSesi.firstChild); }
            sesiKosong.hidden = daftar.length > 0;

            daftar.forEach(function (sesi) {
                var id = Number(sesi.id);
                var baris = document.createElement('li');
                baris.className = 'chatbot-sesi-baris' + (id === sesiAktifId ? ' aktif' : '');
                baris.setAttribute('data-sesi', String(id));

                var judul = document.createElement('button');
                judul.type = 'button';
                judul.className = 'chatbot-sesi-judul';
                var teksJudul = sesi.judul || 'Percakapan baru';
                judul.textContent = teksJudul;
                judul.title = teksJudul + ' · ' + (sesi.waktu || '');
                judul.addEventListener('click', function () {
                    sesiAktifId = id;
                    var semua = daftarSesi.querySelectorAll('.chatbot-sesi-baris');
                    for (var n = 0; n < semua.length; n++) {
                        semua[n].classList.toggle('aktif', Number(semua[n].getAttribute('data-sesi')) === id);
                    }
                    muatPesan(id);
                });

                var hapus = document.createElement('button');
                hapus.type = 'button';
                hapus.className = 'chatbot-sesi-hapus';
                hapus.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>';
                hapus.title = 'Hapus Riwayat';
                hapus.setAttribute('aria-label', 'Hapus Riwayat');
                hapus.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    if (!confirm('Hapus sesi ini dari tampilan? Arsip percakapan tetap tersimpan di server.')) {
                        return;
                    }
                    fetch('/chatbot/sesi/' + encodeURIComponent(id) + '/hapus', {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf
                        }
                    }).then(function (r) {
                        return r.json().then(function (res) { return { ok: r.ok, data: res }; });
                    }).then(function (hasilHapus) {
                        var res = hasilHapus.data || {};
                        if (!hasilHapus.ok || !res.ok) {
                            tampilkanGalat(res.galat || 'Gagal menghapus sesi.');
                            return;
                        }
                        hapusGalat();
                        if (sesiAktifId === id) { sesiAktifId = null; }
                        return muatSesi(true).then(function () {
                            if (sesiAktifId === null) {
                                kosongkanDaftar();
                                tampilkanKosong(true);
                            } else {
                                return muatPesan(sesiAktifId);
                            }
                        });
                    }).catch(function () {
                        tampilkanGalat('Gagal menghapus sesi.');
                    });
                });

                baris.appendChild(judul);
                baris.appendChild(hapus);
                daftarSesi.appendChild(baris);
            });

            if (sesiAktifId !== null) {
                return muatPesan(sesiAktifId);
            }
            kosongkanDaftar();
            tampilkanKosong(true);
        }).catch(function () {
            tampilkanGalat('Gagal memuat daftar sesi.');
        });
    }

    tombolSesiBaru.addEventListener('click', function () {
        fetch(urlSesiBaru, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            }
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        }).then(function (hasil) {
            var data = hasil.data || {};
            if (!hasil.ok || !data.ok || !data.sesi) {
                tampilkanGalat(data.galat || 'Gagal membuat percakapan baru.');
                return;
            }
            sesiAktifId = Number(data.sesi.id);
            hapusGalat();
            kosongkanDaftar();
            tampilkanKosong(true);
            return muatSesi(true);
        }).catch(function () {
            tampilkanGalat('Gagal membuat percakapan baru.');
        }).then(function () {
            pesanInput.focus();
        });
    });

    pesanInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) {
            ev.preventDefault();
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                tombolKirim.click();
            }
        }
    });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();

        var teks = pesanInput.value.trim();
        if (teks === '') { return; }

        hapusGalat();
        tampilkanKosong(false);
        pesanInput.value = '';

        var barisUser = buatBaris('user', teks, '');
        var barisTunggu = buatBaris('assistant', 'Mencari jawaban…', '', 'chatbot-menunggu');
        isi.appendChild(barisUser);
        isi.appendChild(barisTunggu);
        gulirBawah();

        tombolKirim.disabled = true;

        var fd = new FormData(form);
        if (sesiAktifId !== null) { fd.append('sesi_id', String(sesiAktifId)); }
        fd.append('model', modelAktif);

        function bersihkanSementara() {
            barisUser.parentNode && barisUser.parentNode.removeChild(barisUser);
            barisTunggu.parentNode && barisTunggu.parentNode.removeChild(barisTunggu);
            tampilkanKosong(isi.querySelector('.baris-gelembung') === null);
        }

        function gagalKirim(pesan) {
            bersihkanSementara();
            if (pesanInput.value.trim() === '') { pesanInput.value = teks; }
            tampilkanGalat(pesan || 'Gagal mengirim pesan.');
        }

        function terimaBlok(teksBlok) {
            var blok = teksBlok.split('\n\n');
            for (var i = 0; i < blok.length; i++) {
                var baris = blok[i].split('\n');
                for (var b = 0; b < baris.length; b++) {
                    var barisIni = baris[b].trim();
                    if (barisIni.indexOf('data:') !== 0) { continue; }
                    var ev;
                    try { ev = JSON.parse(barisIni.slice(5).trim()); } catch (e) { continue; }
                    if (!ev || typeof ev !== 'object') { continue; }

                    if (ev.tipe === 'putaran') {
                        var isiBubble = barisTunggu.querySelector('.gelembung-isi');
                        if (isiBubble) { isiBubble.textContent = ''; }
                        barisTunggu.classList.remove('chatbot-menunggu');
                        adaDelta = false;
                        gulirBawah();
                    } else if (ev.tipe === 'delta') {
                        adaDelta = true;
                        var isiDelta = barisTunggu.querySelector('.gelembung-isi');
                        if (isiDelta) { isiDelta.textContent += ev.teks || ''; }
                        gulirBawah();
                    } else if (ev.tipe === 'galat') {
                        selesai = true;
                        gagalKirim(ev.galat || 'Gagal mengirim pesan.');
                    } else if (ev.tipe === 'selesai') {
                        selesai = true;
                        var pesans = Array.isArray(ev.pesans) ? ev.pesans : [];
                        bersihkanSementara();
                        sesiAktifId = Number(ev.sesi_id);
                        kosongkanDaftar();
                        pesans.forEach(function (pesan) {
                            isi.appendChild(buatBaris(pesan.peran, pesan.isi, pesan.waktu));
                        });
                        tampilkanKosong(pesans.length === 0);
                        gulirBawah();
                        muatSesi(true);
                    }
                }
            }
        }

        var adaDelta = false;
        var selesai = false;

        fetch(urlKirimStream, {
            method: 'POST',
            body: fd,
            headers: {
                'Accept': 'text/event-stream',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            }
        }).then(function (r) {
            var tipe = (r.headers.get('Content-Type') || '').toLowerCase();
            if (!r.ok || tipe.indexOf('text/event-stream') === -1) {
                return r.json().catch(function () { return {}; }).then(function (data) {
                    gagalKirim(data.galat || 'Gagal mengirim pesan.');
                });
            }

            var pembaca = r.body.getReader();
            var decoder = new TextDecoder('utf-8');
            var sisa = '';

            function baca() {
                return pembaca.read().then(function (hasilBaca) {
                    if (hasilBaca.done) {
                        sisa += decoder.decode();
                        if (sisa.trim() !== '') { terimaBlok(sisa); }
                        if (!selesai) {
                            gagalKirim('Koneksi terputus. Coba kirim ulang.');
                        }
                        return;
                    }
                    sisa += decoder.decode(hasilBaca.value, { stream: true });
                    var batas = sisa.lastIndexOf('\n\n');
                    if (batas !== -1) {
                        var siap = sisa.slice(0, batas + 2);
                        sisa = sisa.slice(batas + 2);
                        terimaBlok(siap);
                    }
                    if (!selesai) { return baca(); }
                });
            }

            return baca();
        }).catch(function () {
            if (!selesai) { gagalKirim('Gagal mengirim pesan.'); }
        }).finally(function () {
            tombolKirim.disabled = false;
            pesanInput.focus();
        });
    });

    panel.addEventListener('chatbot:dibuka', function () {
        muatSesi(true);
    });

    if (@json($selaluTerbuka)) {
        muatSesi(true);
    }
})();
</script>
