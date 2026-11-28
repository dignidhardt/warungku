@extends('layouts.app')

@section('judul', 'Pemasok')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Pemasok</h2>
            <p>Daftar pemasok barang dagangan. Dipakai otomatis di form Pembelian.</p>
        </div>

        <a href="{{ route('master.supplier.create') }}" class="tombol">+ Tambah Pemasok</a>
    </div>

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
                            <th>Email</th>
                            <th>Telepon</th>
                            <th>Alamat</th>
                            <th class="tengah">Produk</th>
                            <th class="tengah">Hapus</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftar as $item)
                            <tr data-supplier="{{ $item->id }}">
                                <td>
                                    <span class="lencana biru">{{ $item->kode }}</span>
                                </td>

                                @foreach ([
                                    'nama' => $item->nama,
                                    'email' => $item->email,
                                    'telepon' => $item->telepon ? formatTelepon($item->telepon) : null,
                                    'alamat' => $item->alamat,
                                ] as $field => $nilai)
                                    <td class="sel-field" data-field="{{ $field }}">
                                        <div class="nilai-field">
                                            <span class="teks-field {{ in_array($field, ['telepon', 'alamat'], true) ? 'kecil' : '' }}">
                                                {{ $nilai ?: '—' }}
                                            </span>
                                            <button type="button" class="tombol-pena"
                                                    data-field="{{ $field }}"
                                                    aria-label="Ubah {{ $field }} pemasok {{ $item->nama }}"
                                                    title="Ubah {{ $field }}">
                                                <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
                                                    <path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                @endforeach

                                <td class="tengah">{{ $item->produk_count }}</td>
                                <td class="tengah">
                                    <form action="{{ route('master.supplier.hapus', $item) }}" method="POST"
                                          onsubmit="return confirm('Hapus pemasok {{ $item->nama }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tombol-minus" aria-label="Hapus {{ $item->nama }}" title="Hapus">−</button>
                                    </form>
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
     * Klik pena: sel berubah menjadi input inline, fokus langsung ke sana.
     * Enter atau blur menyimpan PER FIELD ke endpoint `supplier/{id}/field`,
     * sehingga validasi hanya berjalan untuk kolom yang diubah (nama harus
     * unik, email harus gmail.com, dst).
     */
    document.querySelectorAll('.tabel-pemasok').forEach(function (tabel) {
        tabel.addEventListener('click', function (e) {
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
    });

    function mulaiEdit(sel) {
        const baris = sel.closest('tr');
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
        sel.insertBefore(input, teks);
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
                selesai = true;
                input.remove();
                teks.hidden = false;
                pena.hidden = false;
                delete sel.dataset.mengedit;
            }
        });

        input.addEventListener('blur', simpan);
    }
})();
</script>
@endpush
