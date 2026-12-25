@extends('layouts.app')

@section('judul', 'Tutup Buku')

@push('gaya')
<style>
    /* Laman ini adalah PATOKAN ukuran container (P1): lebar & posisinya
       dipakai sebagai acuan laman master data. Kelas `kontainer-patokan`
       didefinisikan di warungku.css. */
    .tutup-tersimpan {
        text-align: center;
        margin-bottom: 4px;
    }

    .tutup-tersimpan .lencana { margin-bottom: 10px; }
</style>
@endpush

@section('konten')
    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('transaksi.index'), 'label' => 'Kembali ke Kasir'])
            <div>
                <h2>Tutup Buku</h2>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kontainer-patokan">
        <div class="kartu">
            <div class="tutup-judul">
                <h2>Tutup Buku {{ $tanggal->translatedFormat('l, d F Y') }}</h2>
            </div>

            @if ($tersimpan)
                {{-- Hari ini sudah ditutup: tampilkan yang tersimpan lebih dulu.
                     Tanggal unik, jadi menyimpan lagi berarti memperbarui baris
                     yang sama; tombol perbarui di bawah form. --}}
                <div class="tutup-tersimpan">
                    <span class="lencana hijau">Sudah ditutup buku</span>
                </div>

                <div class="ringkas-tersimpan">
                    <div class="sel">
                        <div class="label">Uang Fisik</div>
                        <div class="nilai">{{ uang($tersimpan->kas_fisik) }}</div>
                    </div>
                    <div class="sel">
                        <div class="label">Seharusnya Ada</div>
                        <div class="nilai">{{ uang($tersimpan->kas_seharusnya) }}</div>
                    </div>
                    <div class="sel">
                        <div class="label">Selisih</div>
                        <div class="nilai">{{ uang($tersimpan->selisih) }}</div>
                    </div>
                </div>

                @if ($tersimpan->alasan_selisih)
                    <div class="baris-data">
                        <div>Alasan Selisih</div>
                        <div class="tebal">{{ $tersimpan->alasan_selisih }}</div>
                    </div>
                @endif

                @if ($tersimpan->catatan)
                    <div class="baris-data">
                        <div>Catatan</div>
                        <div class="tebal">{{ $tersimpan->catatan }}</div>
                    </div>
                @endif

                <div class="bidang" style="margin-top:16px;">
                    <label>Daftar Transaksi Hari Ini</label>
                    @php
                        // Utamakan snapshot yang tersimpan; bila baris lama belum
                        // punya snapshot, pakai daftar transaksi terkini.
                        $kodeTersimpan = is_array($tersimpan->daftar_kode_transaksi)
                            ? $tersimpan->daftar_kode_transaksi
                            : [];
                        $daftarKode = $kodeTersimpan !== []
                            ? $kodeTersimpan
                            : $transaksiHariIni->map(fn ($t) => ['id' => $t->id, 'nomor' => $t->nomor_transaksi])->all();
                    @endphp

                    @if ($daftarKode === [])
                        <p class="redup kecil">Belum ada transaksi pada hari ini.</p>
                    @else
                        <div class="daftar-kode">
                            @foreach ($daftarKode as $kode)
                                <a href="{{ route('transaksi.struk', $kode['id']) }}">{{ $kode['nomor'] }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="pesan info" style="margin-top:16px; margin-bottom:0;">
                    Data hari ini sudah tersimpan. Perbarui lewat form di bawah bila uang fisik dihitung ulang.
                </div>
            @endif

            {{-- Rincian: dari mana angka "seharusnya ada" berasal. Label lama
                 "Dari mana angkanya" diganti "Rincian". --}}
            <div class="kotak-rincian">
                <h3>Rincian</h3>
                @foreach ($rincian['total'] as $label => $nilai)
                    <div class="baris-data">
                        <div>{{ $label }}</div>
                        <div class="angka">{{ uang($nilai) }}</div>
                    </div>
                @endforeach
                <div class="baris-data tebal">
                    <div>Nominal yang seharusnya ada</div>
                    <div class="angka nilai-seharusnya">{{ uang($kasSeharusnya) }}</div>
                </div>
            </div>

            <form class="tutup-buku-form" action="{{ route('keuangan.tutup-buku.simpan') }}" method="POST"
                  id="form-tutup-buku" style="margin-top:20px;"
                  data-kas-seharusnya="{{ $kasSeharusnya }}">
                @csrf
                <input type="hidden" name="tanggal" value="{{ $tanggal->toDateString() }}">
                {{-- "Nominal seharusnya" hanya dipakai JavaScript untuk menghitung
                     selisih di layar (atribut data di atas). Server menghitung
                     ulang sendiri lewat TutupBukuService, jadi nilainya bukan
                     field form dan tidak ikut terkirim. --}}

                <div class="bidang">
                    <label for="kas_fisik">Uang Fisik (Rp)</label>
                    <input type="text" id="kas_fisik" name="kas_fisik" inputmode="numeric"
                           data-rupiah required autofocus
                           placeholder="0"
                           value="{{ old('kas_fisik', $tersimpan?->kas_fisik) }}">
                </div>

                <div class="baris-selisih">
                    <span>Selisih</span>
                    <span class="nilai-selisih cocok" id="teks-selisih">{{ uang(0) }}</span>
                </div>

                {{-- Alasan selisih WAJIB bila selisih ≠ 0; otomatis kosong dan
                     nonaktif bila pas. Dipisah dari Catatan. --}}
                <div class="bidang">
                    <label for="alasan_selisih">Alasan Selisih</label>
                    <input type="text" id="alasan_selisih" name="alasan_selisih"
                           maxlength="200"
                           placeholder="Wajib diisi kalau uang tidak cocok"
                           value="{{ old('alasan_selisih', $tersimpan?->alasan_selisih) }}">
                    <div class="bantuan" id="bantuan-alasan">Wajib bila selisih tidak nol.</div>
                </div>

                <div class="bidang">
                    <label for="catatan">Catatan</label>
                    <textarea id="catatan" name="catatan" maxlength="500" rows="3"
                              placeholder="Catatan tambahan (boleh kosong)">{{ old('catatan', $tersimpan?->catatan) }}</textarea>
                </div>

                <div class="flex" style="margin-top: 12px;">
                    <button type="submit" class="tombol" id="btn-simpan-tutup">
                        {{ $tersimpan ? 'Perbarui Tutup Buku' : 'Simpan Tutup Buku' }}
                    </button>
                </div>
            </form>

            {{-- Daftar transaksi hari ini (versi form) tetap ditampilkan supaya
                 kasir bisa membuka struk untuk mencocokkan uang. --}}
            @if (! $tersimpan)
                <div class="bidang" style="margin-top:20px; margin-bottom:0;">
                    <label>Daftar Transaksi Hari Ini</label>
                    @if ($transaksiHariIni->isEmpty())
                        <p class="redup kecil">Belum ada transaksi pada hari ini.</p>
                    @else
                        <div class="daftar-kode">
                            @foreach ($transaksiHariIni as $t)
                                <a href="{{ route('transaksi.struk', $t) }}">{{ $t->nomor_transaksi }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection

@push('skrip')
<script>
(function () {
    'use strict';

    const inputFisik = document.getElementById('kas_fisik');
    const inputAlasan = document.getElementById('alasan_selisih');
    const teksSelisih = document.getElementById('teks-selisih');
    const bantuanAlasan = document.getElementById('bantuan-alasan');
    const form = document.getElementById('form-tutup-buku');

    if (!inputFisik || !teksSelisih) {
        return;
    }

    const seharusnya = parseInt(form.dataset.kasSeharusnya, 10) || 0;

    const rupiah = function (angka) {
        const n = Math.round((Number(angka) || 0) * 100) / 100;
        const absolut = Math.abs(n).toFixed(2).replace('.', ',');
        const ribuan = absolut.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        return (n < 0 ? '\u2212 ' : '') + 'Rp ' + ribuan;
    };

    const angkaDari = function (teks) {
        const bersih = String(teks == null ? '' : teks).replace(/[^0-9]/g, '');

        return bersih === '' ? 0 : parseInt(bersih, 10);
    };

    // Hitung selisih dan atur status field alasan:
    // - selisih = 0  -> alasan dikosongkan & dinonaktifkan (tidak ada yang perlu dijelaskan);
    // - selisih ≠ 0  -> alasan wajib, field aktif.
    function perbarui() {
        const fisik = angkaDari(inputFisik.value);
        const selisih = fisik - seharusnya;
        const cocok = selisih === 0;

        teksSelisih.textContent = rupiah(selisih);
        teksSelisih.classList.toggle('cocok', cocok);
        teksSelisih.classList.toggle('beda', !cocok);

        if (cocok) {
            inputAlasan.value = '';
            inputAlasan.disabled = true;
            inputAlasan.placeholder = 'Tidak perlu diisi — uang sudah cocok';
            bantuanAlasan.textContent = 'Uang fisik sudah cocok, alasan dikosongkan otomatis.';
        } else {
            inputAlasan.disabled = false;
            inputAlasan.placeholder = 'Wajib diisi kalau uang tidak cocok';
            bantuanAlasan.textContent = 'Wajib diisi karena ada selisih ' + rupiah(Math.abs(selisih)) + '.';
        }
    }

    inputFisik.addEventListener('input', perbarui);

    form.addEventListener('submit', function (event) {
        const fisik = angkaDari(inputFisik.value);
        const selisih = fisik - seharusnya;

        if (selisih !== 0 && inputAlasan.value.trim() === '') {
            event.preventDefault();
            inputAlasan.focus();
            bantuanAlasan.textContent = 'Alasan selisih wajib diisi karena uang tidak cocok.';
            bantuanAlasan.style.color = 'var(--merah-teks)';
            return;
        }

        // Field alasan yang disabled tidak ikut terkirim; itu memang yang
        // diinginkan saat kas pas (server juga mengosongkannya).
    });

    perbarui();
})();
</script>
@endpush
