@extends('layouts.landing')

@section('judul', 'Warungku')

@section('konten')
    {{-- Container PATOKAN yang sama dengan laman Pengaturan/Tutup Buku. --}}
    <div class="kontainer-patokan kontainer-warungku">
        <div class="kartu">
            <div class="judul-panel judul-warungku">
                <h3>Warungku</h3>
                <button type="button"
                        class="tombol kecil"
                        id="tombol-buat-warung"
                        aria-expanded="false"
                        aria-controls="form-buat-warung">+ Buat Warung</button>
            </div>

            @if (session('success'))
                <div class="pesan sukses">{{ session('success') }}</div>
            @endif

            @if (session('error'))
                <div class="pesan galat">{{ session('error') }}</div>
            @endif

            {{-- Form buat warung: tersembunyi sampai tombol di atas diklik.
                 Dibuka otomatis bila ada error validasi agar pesannya terlihat. --}}
            <div class="form-buat-warung" id="form-buat-warung"
                 @if (! $errors->any()) hidden @endif>
                <form action="{{ route('warungku.buat') }}" method="POST">
                    @csrf

                    <div class="bidang">
                        <label for="nama">Nama Warung</label>
                        <input type="text" id="nama" name="nama" required
                               value="{{ old('nama') }}" placeholder="contoh: Warung Bu Siti">
                    </div>

                    <div class="baris-form">
                        <div class="bidang">
                            <label for="password">Kata Sandi Admin Pertama</label>
                            <input type="password" id="password" name="password" required
                                   minlength="8" autocomplete="new-password"
                                   placeholder="minimal 8 karakter">
                        </div>

                        <div class="bidang">
                            <label for="password_confirmation">Konfirmasi Sandi</label>
                            <input type="password" id="password_confirmation" name="password_confirmation"
                                   required minlength="8" autocomplete="new-password">
                        </div>
                    </div>

                    @if ($errors->any())
                        <div class="pesan galat">{{ $errors->first() }}</div>
                    @endif

                    <div class="flex">
                        <button type="submit" class="tombol">Buat Warung</button>
                        <button type="button" class="tombol abu" id="tombol-batal-warung">Batal</button>
                    </div>
                </form>
            </div>

            <div class="daftar-warung">
                @forelse ($warungs as $warung)
                    <div class="item-warung">
                        <div class="info-warung">
                            <strong>{{ $warung->nama }}</strong>
                            @if ($warung->pivot->peran === 'pemilik')
                                <span class="lencana hijau">Pemilik</span>
                            @else
                                <span class="lencana abu">Anggota</span>
                            @endif
                            @unless ($warung->aktif)
                                <span class="lencana merah">Non-aktif</span>
                            @endunless
                            <span class="kecil redup">{{ $jumlahAnggota[$warung->id] ?? 0 }} anggota</span>
                        </div>

                        {{-- Gerbang ke alur login lama: pilih warung lalu login user.
                             Warung non-aktif tetap tampil (pemilik perlu melihatnya)
                             tetapi tombolnya dimatikan agar tidak menuju kegagalan. --}}
                        <form action="{{ route('warungku.pilih', $warung) }}" method="POST">
                            @csrf
                            <button type="submit"
                                    class="tombol kecil"
                                    @disabled(! $warung->aktif)
                                    @unless ($warung->aktif) title="Warung sedang non-aktif, panel tidak bisa dibuka." @endunless>Buka Panel</button>
                        </form>
                    </div>
                @empty
                    <div class="kosong">
                        Kamu belum tergabung di warung mana pun.
                        <strong>Buat warung pertamamu.</strong>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';

        var tombol = document.getElementById('tombol-buat-warung');
        var form = document.getElementById('form-buat-warung');
        var batal = document.getElementById('tombol-batal-warung');

        if (!tombol || !form) return;

        function atur(buka) {
            form.hidden = !buka;
            tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
        }

        tombol.addEventListener('click', function () {
            atur(form.hidden);
        });

        if (batal) {
            batal.addEventListener('click', function () {
                atur(false);
            });
        }
    })();
    </script>
@endsection
