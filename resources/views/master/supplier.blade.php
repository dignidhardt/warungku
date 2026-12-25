@extends('layouts.app')

@section('judul', 'Pemasok')

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('master.data-warung'), 'label' => 'Back'])
            <div>
                <h2>Pemasok</h2>
            </div>
        </div>

        <div class="flex">
            <a href="{{ route('master.supplier.create') }}" class="tombol">+ Tambah Pemasok</a>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        <div class="kartu">
            <form action="{{ route('master.supplier') }}" method="GET" class="baris-filter">
                <div class="bidang cari">
                    <label for="cari">Cari</label>
                    <input type="text" id="cari" name="cari" value="{{ $cari }}"
                           placeholder="Nama, kode, email, atau telepon pemasok">
                </div>

                <button type="submit" class="tombol">Cari</button>

                @if ($cari !== '')
                    <a href="{{ route('master.supplier') }}" class="tombol abu">Reset</a>
                @endif
            </form>
        </div>

        <div class="kartu">
            <h3>Daftar Pemasok</h3>

        <div class="pesan-notif" id="notif-pemasok" role="status" aria-live="polite" hidden></div>

        @if ($daftar->isEmpty())
            <p class="kosong">
                Belum ada pemasok. Tambahkan dulu supaya form produk punya pilihan.
            </p>
        @else
            <div class="tabel-bungkus">
                <table class="tabel tabel-pemasok">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama</th>
                            <th class="tengah">Produk</th>
                            <th class="tengah">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftar as $item)
                            <tr data-supplier="{{ $item->id }}">
                                <td>
                                    <span class="lencana biru">{{ $item->kode }}</span>
                                </td>

                                <td>
                                    <strong class="nama-pemasok" data-nama-supplier="{{ $item->id }}">{{ $item->nama }}</strong>
                                </td>

                                <td class="tengah">{{ $item->produk_count }}</td>
                                <td class="tengah">
                                    @php
                                        // Nomor E.164 hanya bisa disusun dari dua pola baku
                                        // formatTelepon(): "+62-XXX-XXXX-XXXX" dan "0XXX-XXXX-XXXX".
                                        // Pola lain (mis. panjang aneh) -> tombol WA disembunyikan.
                                        $teleponBaku = $item->telepon ? formatTelepon($item->telepon) : '';
                                        $digit = preg_replace('/\D+/', '', $teleponBaku);
                                        $e164 = null;

                                        if (str_starts_with($teleponBaku, '+62-')) {
                                            $e164 = $digit;
                                        } elseif (strlen($digit) === 12 && str_starts_with($digit, '0')) {
                                            $e164 = '62'.substr($digit, 1);
                                        }

                                        $menipis = $produkMenipis[$item->id] ?? [];
                                        $barisProduk = [];

                                        foreach ($menipis as $produk) {
                                            $barisProduk[] = '- '.$produk['nama_produk']
                                                .' ('.$produk['stok'].' tersisa) — mohon siapkan ±'.$produk['qty'];
                                        }

                                        if ($barisProduk === []) {
                                            $barisProduk[] = '(belum ada produk yang perlu direstock)';
                                        }

                                        $isiPesan = 'Assalamualaikum '.$item->nama.', saya dari '.config('app.name').".\n"
                                            ."Saya ingin memesan ulang barang berikut:\n"
                                            .implode("\n", $barisProduk)."\n"
                                            .'Terima kasih.';

                                        $tautanWa = $e164
                                            ? 'https://wa.me/'.$e164.'?text='.rawurlencode($isiPesan)
                                            : null;

                                        $subjekEmail = 'Restock '.$item->nama;
                                    @endphp

                                    <div class="aksi-pemasok">
                                        @if ($tautanWa)
                                            <a href="{{ $tautanWa }}" target="_blank" rel="noopener"
                                               class="tombol-ikon wa"
                                               aria-label="Kirim WhatsApp ke {{ $item->nama }}"
                                               title="Minta restok via WhatsApp">WA</a>
                                        @endif

                                        @if ($item->email)
                                            <button type="button" class="tombol-ikon email"
                                                    data-email="{{ $item->email }}"
                                                    data-subjek="{{ $subjekEmail }}"
                                                    data-isi="{{ $isiPesan }}"
                                                    aria-label="Kirim email ke {{ $item->nama }}"
                                                    title="Minta restok via Email">✉</button>
                                        @endif

                                        <form action="{{ route('master.supplier.hapus', $item) }}" method="POST"
                                              data-konfirmasi="Hapus pemasok {{ $item->nama }}?"
                                              onsubmit="return confirm(this.dataset.konfirmasi)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol-minus" aria-label="Hapus {{ $item->nama }}" title="Hapus">−</button>
                                        </form>

                                        <button type="button" class="tombol-ikon abu titik-tiga"
                                                data-detail-supplier="{{ $item->id }}"
                                                aria-haspopup="dialog"
                                                aria-controls="detail-pemasok-{{ $item->id }}"
                                                aria-label="Lihat detail pemasok {{ $item->nama }}"
                                                title="Lihat detail pemasok">
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true">
                                                <circle cx="5" cy="12" r="2"></circle>
                                                <circle cx="12" cy="12" r="2"></circle>
                                                <circle cx="19" cy="12" r="2"></circle>
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="paginasi">
                <span>Menampilkan {{ $daftar->firstItem() ?? 0 }}–{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} pemasok</span>
                <div class="tautan">{{ $daftar->links('pagination::warungku') }}</div>
            </div>

            {{-- Popup detail pemasok: semua atribut tampil penuh (alamat panjang
                 membungkus, tidak terpotong). Tombol pena/edit hanya ada di
                 dalam popup ini, bukan pada tampilan tabel di luar. --}}
            @foreach ($daftar as $item)
                <div class="modal-latar" id="detail-pemasok-{{ $item->id }}" hidden>
                    <div class="modal-kotak modal-detail-pemasok" role="dialog" aria-modal="true"
                         aria-labelledby="judul-detail-pemasok-{{ $item->id }}">
                        <div class="modal-kepala">
                            <h3 id="judul-detail-pemasok-{{ $item->id }}">Detail Pemasok</h3>
                            <button type="button" class="modal-tutup" data-tutup-detail aria-label="Tutup">&times;</button>
                        </div>

                        <dl class="rincian-pemasok" data-supplier="{{ $item->id }}">
                            <div class="rincian-baris">
                                <dt>Kode</dt>
                                <dd><span class="lencana biru">{{ $item->kode }}</span></dd>
                            </div>

                            @foreach ([
                                'nama' => $item->nama,
                                'email' => $item->email,
                                'telepon' => $item->telepon ? formatTelepon($item->telepon) : null,
                                'alamat' => $item->alamat,
                            ] as $field => $nilai)
                                <div class="rincian-baris sel-field" data-field="{{ $field }}">
                                    <dt>{{ ucfirst($field) }}</dt>
                                    <dd>
                                        <div class="nilai-field">
                                            <span class="teks-field">{{ $nilai ?: '—' }}</span>
                                            <button type="button" class="tombol-pena"
                                                    data-field="{{ $field }}"
                                                    aria-label="Ubah {{ $field }} pemasok {{ $item->nama }}"
                                                    title="Ubah {{ $field }}">
                                                <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
                                                    <path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </dd>
                                </div>
                            @endforeach

                            <div class="rincian-baris">
                                <dt>Produk</dt>
                                <dd>{{ $item->produk_count }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            @endforeach
        @endif
        </div>
    </div>
@endsection

@push('skrip')
<script>
(function () {
    'use strict';

    const token = document.querySelector('meta[name="csrf-token"]').content;
    const kotakNotif = document.getElementById('notif-pemasok');
    let timerNotif = null;

    function pesan(teks, galat) {
        if (!kotakNotif) {
            return;
        }

        kotakNotif.textContent = teks;
        kotakNotif.classList.toggle('galat', !!galat);
        kotakNotif.hidden = false;

        clearTimeout(timerNotif);
        timerNotif = setTimeout(function () {
            kotakNotif.hidden = true;
        }, 3500);
    }

    async function simpanField(url, field, value) {
        const jawab = await fetch(url, {
            method: 'PUT',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ field: field, value: value })
        });

        let body = {};
        try {
            body = await jawab.json();
        } catch (e) {
            body = {};
        }

        if (!jawab.ok) {
            const galat = body.errors ? Object.values(body.errors)[0][0] : (body.message || 'Gagal menyimpan.');
            throw new Error(galat);
        }

        return body;
    }

    /*
     * Tombol Email: buka jendela compose Gmail. Bila popup diblokir
     * (window.open mengembalikan null), jatuh ke aplikasi mail bawaan
     * lewat `mailto:` supaya pemilik tetap bisa mengirim pesan.
     */
    document.querySelectorAll('.tabel-pemasok').forEach(function (tabel) {
        tabel.addEventListener('click', function (e) {
            const tombol = e.target.closest('.tombol-ikon.email');
            if (!tombol) {
                return;
            }

            const email = tombol.dataset.email;
            const subjek = tombol.dataset.subjek || '';
            const isi = tombol.dataset.isi || '';

            const urlGmail = 'https://mail.google.com/mail/?view=cm&fs=1'
                + '&to=' + encodeURIComponent(email)
                + '&su=' + encodeURIComponent(subjek)
                + '&body=' + encodeURIComponent(isi);

            const jendela = window.open(urlGmail, '_blank', 'width=700,height=600');

            if (!jendela) {
                window.location = 'mailto:' + encodeURIComponent(email)
                    + '?subject=' + encodeURIComponent(subjek)
                    + '&body=' + encodeURIComponent(isi);
            }
        });
    });

    /*
     * Klik pena: sel berubah menjadi input inline, fokus langsung ke sana.
     * Enter atau blur menyimpan PER FIELD ke endpoint `supplier/{id}/field`,
     * sehingga validasi hanya berjalan untuk kolom yang diubah (nama harus
     * unik, email harus gmail.com, dst).
     */
    document.addEventListener('click', function (e) {
        const pena = e.target.closest('.tombol-pena');
        if (!pena) {
            return;
        }

        const sel = pena.closest('.sel-field');
        if (!sel || sel.dataset.mengedit === '1') {
            return;
        }

        mulaiEdit(sel);
    });

    function mulaiEdit(sel) {
        const baris = sel.closest('[data-supplier]');
        const url = '{{ route('master.supplier.field', ['supplier' => '__ID__']) }}'.replace('__ID__', baris.dataset.supplier);
        const field = sel.dataset.field;
        const teks = sel.querySelector('.teks-field');
        const pena = sel.querySelector('.tombol-pena');
        const nilaiLama = teks.textContent.trim() === '—' ? '' : teks.textContent.trim();

        sel.dataset.mengedit = '1';
        pena.hidden = true;

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'input-inline input-field';
        input.value = nilaiLama;
        if (field === 'email') {
            input.placeholder = 'nama@gmail.com';
            input.inputMode = 'email';
        }
        teks.parentNode.insertBefore(input, teks);
        teks.hidden = true;
        input.focus();
        input.select();

        let selesai = false;

        async function simpan() {
            if (selesai) {
                return;
            }
            selesai = true;

            const nilai = input.value.trim();

            try {
                const hasil = await simpanField(url, field, nilai === '' ? null : nilai);
                teks.textContent = hasil.value || '—';
                if (field === 'nama') {
                    // Nama juga tampil di kolom tabel; samakan supaya tidak basi.
                    document.querySelectorAll('[data-nama-supplier="' + baris.dataset.supplier + '"]').forEach(function (el) {
                        el.textContent = hasil.value || '—';
                    });
                }
                pesan(hasil.message);
            } catch (galat) {
                // Gagal: kembalikan nilai lama, jangan tinggalkan input setengah jadi.
                teks.textContent = nilaiLama || '—';
                pesan(galat.message, true);
            } finally {
                input.remove();
                teks.hidden = false;
                pena.hidden = false;
                delete sel.dataset.mengedit;
            }
        }

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                simpan();
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                selesai = true;
                input.remove();
                teks.hidden = false;
                pena.hidden = false;
                delete sel.dataset.mengedit;
            }
        });

        input.addEventListener('blur', simpan);
    }

    /*
     * Popup detail pemasok: tombol titik tiga (⋯) membuka rincian semua
     * atribut pemasok. Tutup lewat tombol ×, klik latar, atau Escape.
     */
    document.querySelectorAll('[data-detail-supplier]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            const modal = document.getElementById('detail-pemasok-' + tombol.dataset.detailSupplier);
            if (!modal) {
                return;
            }

            modal.hidden = false;
            const tutup = modal.querySelector('[data-tutup-detail]');
            if (tutup) {
                tutup.focus();
            }
        });
    });

    document.querySelectorAll('.modal-latar[id^="detail-pemasok-"]').forEach(function (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                modal.hidden = true;
            }
        });

        modal.querySelectorAll('[data-tutup-detail]').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                modal.hidden = true;
            });
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') {
            return;
        }

        document.querySelectorAll('.modal-latar[id^="detail-pemasok-"]').forEach(function (modal) {
            if (!modal.hidden) {
                modal.hidden = true;
            }
        });
    });
})();
</script>
@endpush
