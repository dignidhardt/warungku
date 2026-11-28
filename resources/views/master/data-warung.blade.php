@extends('layouts.app')

@section('judul', 'Data Warung')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Data Warung</h2>
            <p>Semua master data warung dalam satu tempat. Pilih salah satu untuk mengelola isinya.</p>
        </div>
    </div>

    <div class="kontainer-patokan">
        <div class="kartu">
            <h3>Daftar Master Data</h3>

            <ul class="daftar-data-warung">
                @foreach ($daftar as $item)
                    <li>
                        <a href="{{ route($item['rute']) }}" class="baris-data-warung">
                            <span class="teks">
                                <strong>{{ $item['label'] }}</strong>
                                <span class="redup kecil">{{ $item['ket'] }}</span>
                            </span>
                            <span class="panah" aria-hidden="true">&rsaquo;</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection

@push('gaya')
<style>
    /* List-tree sederhana: tiap baris adalah tombol besar menuju satu laman
       master data. Memakai patokan lebar container (P1). */
    .daftar-data-warung {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .baris-data-warung {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        border: 1px solid var(--garis);
        border-radius: 12px;
        background: var(--latar);
        color: var(--teks);
        text-decoration: none;
        transition: border-color .15s, background .15s;
    }

    .baris-data-warung:hover {
        border-color: var(--toska);
        background: var(--putih);
    }

    .baris-data-warung .teks {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .baris-data-warung .panah {
        font-size: 22px;
        color: var(--toska-gelap);
        line-height: 1;
    }
</style>
@endpush
