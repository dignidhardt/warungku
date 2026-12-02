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
                    @php($peran = $warung->pivot->peran)
                    @php($admin = $peran === \App\Models\AnggotaWarung::PERAN_ADMIN)
                    <div class="item-warung-bungkus">
                        {{-- Kartu warung = tombol pilih. Klik di mana saja pada kartu
                             mengirim form POST warungku.pilih (CSRF tetap). Warung
                             non-aktif tidak bisa diklik dan diberi tooltip alasan. --}}
                        <form action="{{ route('warungku.pilih', $warung) }}" method="POST"
                              class="form-pilih-warung">
                            @csrf
                            <button type="submit"
                                    class="item-warung kartu-pilih-warung"
                                    @disabled(! $warung->aktif)
                                    @unless ($warung->aktif) title="Warung sedang non-aktif, panel tidak bisa dibuka." @else title="Buka panel {{ $warung->nama }}" @endunless>
                                <div class="info-warung">
                                    <strong>{{ $warung->nama }}</strong>
                                    <span class="lencana {{ \App\Models\AnggotaWarung::lencana($peran) }}">
                                        {{ \App\Models\AnggotaWarung::label($peran) }}
                                    </span>
                                    @unless ($warung->aktif)
                                        <span class="lencana merah">Non-aktif</span>
                                    @endunless
                                    <span class="kecil redup">{{ $jumlahAnggota[$warung->id] ?? 0 }} anggota</span>
                                </div>
                            </button>
                        </form>

                        {{-- Daftar anggota & form undang HANYA untuk admin.
                             Nama sendiri tidak lagi didaftar: badge peran sendiri
                             sudah tampil di kartu di atas. --}}
                        @if ($admin)
                            <div class="blok-anggota">
                                <div class="daftar-anggota">
                                    @foreach ($anggotaWarung[$warung->id] ?? [] as $anggota)
                                        @continue((int) $anggota['pengguna_id'] === (int) $pengguna->getKey())
                                        <span class="baris-anggota">
                                            {{ $anggota['nama'] }}
                                            <span class="lencana {{ \App\Models\AnggotaWarung::lencana($anggota['peran']) }}">
                                                {{ \App\Models\AnggotaWarung::label($anggota['peran']) }}
                                            </span>
                                        </span>
                                    @endforeach
                                </div>

                                <button type="button"
                                        class="tombol kecil abu tombol-undang"
                                        data-undang-toggle="{{ $warung->id }}"
                                        aria-expanded="false"
                                        aria-controls="form-undang-{{ $warung->id }}">Undang Anggota</button>

                                <div class="form-undang"
                                     id="form-undang-{{ $warung->id }}"
                                     @if (! $errors->has('uid')) hidden @endif>
                                    <form action="{{ route('warungku.undang', $warung) }}"
                                          method="POST" class="baris-undang">
                                        @csrf

                                        <div class="bidang">
                                            <label for="uid-{{ $warung->id }}">Kode UID</label>
                                            <input type="text"
                                                   id="uid-{{ $warung->id }}"
                                                   class="input-uid"
                                                   name="uid"
                                                   required
                                                   maxlength="12"
                                                   value="{{ old('uid') }}"
                                                   placeholder="Kode UID pengguna, mis. AB2C9DXK">
                                        </div>

                                        <button type="submit" class="tombol kecil">Undang</button>
                                    </form>

                                    @if ($errors->has('uid'))
                                        <div class="pesan galat">{{ $errors->first('uid') }}</div>
                                    @endif
                                </div>
                            </div>
                        @endif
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

    {{-- Toggle form undang per warung (admin). IIFE terpisah supaya tetap
         jalan walau form buat warung tidak dirender. --}}
    <script>
    (function () {
        'use strict';

        var tombolUndang = document.querySelectorAll('[data-undang-toggle]');

        Array.prototype.forEach.call(tombolUndang, function (tombol) {
            var form = document.getElementById('form-undang-' + tombol.getAttribute('data-undang-toggle'));
            if (!form) return;

            tombol.addEventListener('click', function () {
                var akanBuka = form.hidden;
                form.hidden = !akanBuka;
                tombol.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');

                if (akanBuka) {
                    var input = form.querySelector('.input-uid');
                    if (input) input.focus();
                }
            });
        });
    })();
    </script>
@endsection
