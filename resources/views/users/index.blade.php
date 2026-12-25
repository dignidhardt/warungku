@extends('layouts.app')

@section('judul', 'Anggota')

@section('konten')
    @php
        $penggunaSendiri = auth()->user()?->pengguna_id;
    @endphp
    <div class="judul-halaman">
        <div>
            <h2>Anggota Warung</h2>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Nama</th>
                        <th>UID</th>
                        <th class="tengah">Peran</th>
                        <th class="tengah">Ubah Peran</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($anggota as $baris)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                <strong>{{ $baris->nama }}</strong>
                                @if ($penggunaSendiri !== null && (int) $penggunaSendiri === (int) $baris->pengguna_id)
                                    <span class="lencana abu" style="margin-left:6px;">Anda</span>
                                @endif
                            </td>
                            <td class="kecil">{{ $baris->uid }}</td>
                            <td class="tengah">
                                <span class="lencana peran {{ \App\Models\AnggotaWarung::lencana($baris->peran) }}">
                                    {{ \App\Models\AnggotaWarung::label($baris->peran) }}
                                </span>
                            </td>
                            <td class="tengah">
                                <form action="{{ route('users.peran', $baris->keanggotaan_id) }}" method="POST" class="baris-ubah-peran">
                                    @csrf
                                    @method('PUT')
                                    <select name="peran" aria-label="Peran {{ $baris->nama }}">
                                        @foreach ($peranTersedia as $peran)
                                            <option value="{{ $peran }}" @selected($baris->peran === $peran)>
                                                {{ \App\Models\AnggotaWarung::label($peran) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="tombol-ikon kecil"
                                            aria-label="Simpan peran {{ $baris->nama }}"
                                            title="Simpan peran {{ $baris->nama }}">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
                                            <path d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zm-5 16c-1.66 0-3-1.34-3-3s1.34-3 3-3 3 1.34 3 3-1.34 3-3 3zm3-10H5V5h10v4z"/>
                                        </svg>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="kosong">Belum ada anggota.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
