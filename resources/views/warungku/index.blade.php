@extends('layouts.landing')

@section('judul', 'Warungku')

@push('gaya')
    <style>
        .form-pilih-warung .sandi-warung {
            display: block;
            width: 100%;
            margin-top: 8px;
        }
    </style>
@endpush

@section('konten')
    {{-- Container PATOKAN yang sama dengan laman Pengaturan/Tutup Buku. --}}
    <div class="kontainer-patokan kontainer-warungku">
        <div class="kartu">
            <div class="judul-panel judul-warungku judul-bergaris">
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

            {{-- Container Warungku: warung yang perannya ADMIN. Tiap warung =
                 sub-container; memencet sub-container = masuk panel (form POST
                 warungku.pilih). Tombol gerigi adalah tautan DI LUAR form pilih,
                 jadi kliknya tidak pernah men-submit form sepanjang. --}}
            <div class="kontainer-daftar">
                <h4 class="sub-judul judul-bergaris">Warungku</h4>

                @forelse ($warungAdmin as $warung)
                    @php($peran = $warung->pivot->peran)
                    <div class="sub-container">
                        <form action="{{ route('warungku.pilih', $warung) }}" method="POST"
                              class="form-pilih-warung">
                            @csrf
                            <input type="password" name="password" required autocomplete="current-password"
                                   class="sandi-warung"
                                   aria-label="Kata sandi warung {{ $warung->nama }}"
                                   placeholder="Kata sandi warung">
                            <button type="submit"
                                    class="item-warung kartu-pilih-warung"
                                    @disabled(! $warung->aktif)
                                    @unless ($warung->aktif) title="Warung sedang non-aktif, panel tidak bisa dibuka." @else title="Buka panel {{ $warung->nama }}" @endunless>
                                <span class="nomor-warung">{{ $loop->iteration }}.</span>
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

                        <a href="{{ route('warungku.konfigurasi', $warung) }}"
                           class="tombol-ikon-baris tombol-gerigi"
                           aria-label="Konfigurasi {{ $warung->nama }}"
                           title="Konfigurasi warung">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                 stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="3"></circle>
                                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                            </svg>
                        </a>
                    </div>
                @empty
                    <div class="kosong">
                        Kamu belum tergabung di warung mana pun.
                        <strong>Buat warung pertamamu.</strong>
                    </div>
                @endforelse
            </div>

            {{-- Container Warung Rekan: warung peran KASIR/GUDANG. Sub-container
                 juga bisa dipencet untuk masuk panel; tombol Keluar (merah)
                 memakai form sendiri sehingga tidak ikut submit form pilih. --}}
            <div class="kontainer-daftar">
                <h4 class="sub-judul judul-bergaris">Warung Rekan</h4>

                @forelse ($warungRekan as $warung)
                    @php($peran = $warung->pivot->peran)
                    @php($pending = $warung->pivot->status !== \App\Models\AnggotaWarung::STATUS_AKTIF)
                    <div class="sub-container">
                        <form action="{{ route('warungku.pilih', $warung) }}" method="POST"
                              class="form-pilih-warung">
                            @csrf
                            <input type="password" name="password" required autocomplete="current-password"
                                   class="sandi-warung"
                                   aria-label="Kata sandi warung {{ $warung->nama }}"
                                   placeholder="Kata sandi warung">
                            <button type="submit"
                                    class="item-warung kartu-pilih-warung"
                                    @disabled(! $warung->aktif || $pending)
                                    @if ($pending) title="Terima undangan ini dulu lewat tombol Surat." @elseif (! $warung->aktif) title="Warung sedang non-aktif, panel tidak bisa dibuka." @else title="Buka panel {{ $warung->nama }}" @endif>
                                <span class="nomor-warung">{{ $loop->iteration }}.</span>
                                <div class="info-warung">
                                    <strong>{{ $warung->nama }}</strong>
                                    <span class="lencana {{ \App\Models\AnggotaWarung::lencana($peran) }}">
                                        {{ \App\Models\AnggotaWarung::label($peran) }}
                                    </span>
                                    @if ($pending)
                                        <span class="lencana kuning">Menunggu</span>
                                    @endif
                                    @unless ($warung->aktif)
                                        <span class="lencana merah">Non-aktif</span>
                                    @endunless
                                    <span class="kecil redup">{{ $jumlahAnggota[$warung->id] ?? 0 }} anggota</span>
                                </div>
                            </button>
                        </form>

                        @unless ($pending)
                            <form action="{{ route('warungku.keluar', $warung) }}" method="POST"
                                  class="form-keluar-warung"
                                  data-konfirmasi="Keluar dari warung {{ $warung->nama }}?"
                                  onsubmit="return confirm(this.dataset.konfirmasi)">
                                @csrf
                                <button type="submit" class="tombol kecil merah">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                         stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                        <polyline points="16 17 21 12 16 7"></polyline>
                                        <line x1="21" y1="12" x2="9" y2="12"></line>
                                    </svg>
                                    Keluar
                                </button>
                            </form>
                        @endunless
                    </div>
                @empty
                    <div class="kosong">Belum ada warung rekan.</div>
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
