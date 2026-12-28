@extends('layouts.landing')

@section('judul', 'Konfigurasi Warung — '.$warung->nama)

@push('gaya')
    <style>
        .konfigurasi-grid {
            display: grid;
            grid-template-columns: minmax(170px, 1fr) 2fr minmax(200px, 1fr);
            gap: 16px;
            align-items: start;
        }

        .konfigurasi-kiri,
        .konfigurasi-kanan {
            position: sticky;
            top: 76px;
        }

        .nav-konfig a {
            display: block;
            padding: 8px 10px;
            border-radius: 8px;
            color: var(--teks, #1f2937);
            text-decoration: none;
        }

        .nav-konfig a:hover {
            background: var(--latar-lembut, #eef6f5);
        }

        .tombol-tambah-anggota {
            display: block;
            margin: 14px auto 0;
        }

        .tabel-anggota {
            width: 100%;
        }

        @media (max-width: 1024px) {
            .konfigurasi-grid {
                grid-template-columns: 1fr;
            }

            .konfigurasi-kiri,
            .konfigurasi-kanan {
                position: static;
            }
        }
    </style>
@endpush

@section('konten')
    <div class="kontainer-patokan kontainer-warungku">
        <div class="konfigurasi-grid">
            {{-- ---------- Kolom kiri: kategori konfigurasi ---------- --}}
            <div class="kartu konfigurasi-kiri">
                <nav class="nav-konfig" aria-label="Kategori konfigurasi">
                    <h4 class="sub-judul judul-bergaris">Kategori</h4>
                    <a href="#konfig-anggota">Anggota</a>
                    <a href="#konfig-backup">Backup</a>
                </nav>
            </div>

            {{-- ---------- Kolom tengah: anggota + backup ---------- --}}
            <div class="konfigurasi-tengah">
                <div class="kartu">
                    <div class="judul-panel judul-warungku judul-bergaris">
                        <div class="judul-kiri">
                            @include('partials.tombol-kembali', ['href' => route('warungku.index'), 'label' => 'Kembali ke Warungku'])
                            <h3>Konfigurasi Warung — {{ $warung->nama }}</h3>
                        </div>
                    </div>

                    @if (session('success'))
                        <div class="pesan sukses">{{ session('success') }}</div>
                    @endif

                    @if (session('error'))
                        <div class="pesan galat">{{ session('error') }}</div>
                    @endif

                    {{-- ---------- Container Anggota ---------- --}}
                    <div class="kontainer-daftar" id="konfig-anggota">
                        <h4 class="sub-judul judul-bergaris">Anggota</h4>

                        <table class="tabel tabel-anggota">
                            <thead>
                                <tr>
                                    <th>UID + Nama</th>
                                    <th>Peran</th>
                                    <th class="tengah">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($anggota as $baris)
                                    <tr>
                                        <td>
                                            <strong>{{ $baris['nama'] }}</strong>
                                            <span class="kecil redup">UID: {{ $baris['uid'] }}</span>
                                        </td>

                                        <td>
                                            @if ($baris['peran'] === \App\Models\AnggotaWarung::PERAN_ADMIN)
                                                <span class="lencana {{ \App\Models\AnggotaWarung::lencana($baris['peran']) }}">
                                                    {{ \App\Models\AnggotaWarung::label($baris['peran']) }}
                                                </span>
                                            @else
                                                <form action="{{ route('warungku.konfigurasi.peran', $warung) }}"
                                                      method="POST" class="form-ganti-peran">
                                                    @csrf
                                                    <input type="hidden" name="keanggotaan" value="{{ $baris['id'] }}">
                                                    <select name="peran" onchange="this.form.submit()"
                                                            aria-label="Peran {{ $baris['nama'] }}">
                                                        @foreach ($peranTersedia as $peran)
                                                            <option value="{{ $peran }}" @selected($baris['peran'] === $peran)>
                                                                {{ \App\Models\AnggotaWarung::label($peran) }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </form>
                                            @endif
                                        </td>

                                        <td>
                                            @if ($baris['peran'] !== \App\Models\AnggotaWarung::PERAN_ADMIN
                                                && (int) $baris['pengguna_id'] !== (int) $pengguna->getKey())
                                                <form action="{{ route('warungku.konfigurasi.hapus', $warung) }}"
                                                      method="POST" class="form-hapus-anggota"
                                                      data-konfirmasi="Hapus {{ $baris['nama'] }} dari warung {{ $warung->nama }}?"
                                                      onsubmit="return confirm(this.dataset.konfirmasi)">
                                                    @csrf
                                                    <input type="hidden" name="keanggotaan" value="{{ $baris['id'] }}">
                                                    <button type="submit" class="tombol-ikon-baris tombol-hapus-anggota"
                                                            aria-label="Hapus {{ $baris['nama'] }}"
                                                            title="Hapus anggota">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                                             stroke-linejoin="round" aria-hidden="true">
                                                            <polyline points="3 6 5 6 21 6"></polyline>
                                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                                            <path d="M10 11v6"></path>
                                                            <path d="M14 11v6"></path>
                                                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
                                                        </svg>
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="kosong">Belum ada anggota.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>

                        {{-- Tombol + paling bawah list: popup form undang UID (PENDING). --}}
                        <button type="button"
                                class="tombol kecil abu tombol-tambah-anggota"
                                id="tombol-undang-toggle"
                                aria-expanded="false"
                                aria-controls="form-undang">+ Undang Anggota</button>

                        <div class="form-undang" id="form-undang"
                             @if (! $errors->has('uid')) hidden @endif>
                            <form action="{{ route('warungku.undang', $warung) }}" method="POST" class="baris-undang">
                                @csrf

                                <div class="bidang">
                                    <label for="uid-undang">Kode UID</label>
                                    <input type="text"
                                           id="uid-undang"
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
                </div>

                <div class="judul-bagian-backup">
                    <h4 class="sub-judul" id="konfig-backup">Backup</h4>
                    <span class="tanda-info" tabindex="0" role="note"
                          aria-label="Kelola arsip, kode pemulihan, dan Google Drive."
                          data-info="Kelola arsip, kode pemulihan, dan Google Drive.">!</span>
                </div>
                @include('warungku._backup')
            </div>

            {{-- ---------- Kolom kanan: log akses ---------- --}}
            <div class="kartu konfigurasi-kanan">
                <div class="kontainer-daftar">
                    <h4 class="sub-judul judul-bergaris">Log Akses Warung</h4>

                    <div class="daftar-log-akses">
                        @forelse ($logAkses as $log)
                            <div class="baris-log-akses">
                                <span class="nama-log">{{ $log['nama'] }}</span>
                                <span class="waktu-log">{{ $log['waktu'] }}</span>
                            </div>
                        @empty
                            <div class="kosong">Belum ada log akses.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';

        var tombol = document.getElementById('tombol-undang-toggle');
        var form = document.getElementById('form-undang');

        if (!tombol || !form) return;

        tombol.addEventListener('click', function () {
            var akanBuka = form.hidden;
            form.hidden = !akanBuka;
            tombol.setAttribute('aria-expanded', akanBuka ? 'true' : 'false');

            if (akanBuka) {
                var input = form.querySelector('.input-uid');
                if (input) input.focus();
            }
        });
    })();
    </script>
@endsection
