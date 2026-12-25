@extends('layouts.app')

@section('judul', 'Riwayat Percakapan')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Riwayat Percakapan</h2>
            <p class="redup kecil">Arsip percakapan tersimpan permanen. Hapus riwayat hanya menyembunyikan dari tampilan Anda.</p>
        </div>
    </div>

    <div class="kontainer-patokan">
        <div class="kartu">
            <div class="daftar-gelembung">
                @forelse ($pesans as $pesan)
                    <div class="baris-gelembung {{ $pesan->peran === 'user' ? 'kanan' : 'kiri' }}">
                        <div class="gelembung {{ $pesan->peran === 'user' ? 'gelembung-user' : 'gelembung-assistant' }}">
                            <div class="gelembung-isi">{{ $pesan->isi }}</div>
                            <div class="gelembung-waktu">
                                {{ optional($pesan->dibuat_pada)->format('d-m-Y H:i') }}
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="redup kecil">Belum ada riwayat percakapan.</p>
                @endforelse
            </div>

            {{ $pesans->links() }}

            @if ($pesans->total() > 0)
                <form action="{{ route('chatbot.hapus') }}" method="POST" class="form-baris"
                      onsubmit="return confirm('Hapus riwayat dari tampilan? Arsip percakapan tetap tersimpan di server.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tombol abu kecil">Hapus riwayat</button>
                </form>
            @endif

            <p>
                <a href="{{ route('chatbot.index') }}" class="tombol abu kecil">Kembali ke Chatbot</a>
            </p>
        </div>
    </div>
@endsection

@push('gaya')
<style>
    .daftar-gelembung { display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px; }
    .baris-gelembung { display: flex; }
    .baris-gelembung.kanan { justify-content: flex-end; }
    .baris-gelembung.kiri { justify-content: flex-start; }
    .gelembung { max-width: 78%; padding: 10px 14px; border-radius: var(--radius-tombol); border: 1px solid var(--garis); }
    .gelembung-assistant { background: var(--putih); }
    .gelembung-user { background: var(--tint); border-color: var(--toska); }
    .gelembung-isi { white-space: pre-wrap; word-break: break-word; color: var(--teks); }
    .gelembung-waktu { margin-top: 4px; font-size: 11px; color: var(--abu); }
</style>
@endpush
