@extends('layouts.app')

@section('judul', 'Chatbot')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Chatbot</h2>
            <span class="lencana biru">Asisten AI</span>
            <p class="redup kecil">Jawaban bisa keliru — periksa angka penting di laman data.</p>
        </div>
        <a href="{{ route('chatbot.riwayat') }}" class="tombol abu kecil">Riwayat Percakapan</a>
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
                    <p class="redup kecil">Belum ada percakapan. Tanyakan misalnya: "Berapa penjualan hari ini?"</p>
                @endforelse
            </div>

            <form action="{{ route('chatbot.kirim') }}" method="POST" class="form-baris">
                @csrf
                <div class="baris-form">
                    <label for="pesan">Pesan</label>
                    <textarea id="pesan" name="pesan" rows="3" maxlength="2000" required>{{ old('pesan') }}</textarea>
                    @error('pesan')
                        <div class="pesan galat kecil">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="tombol">Kirim</button>
            </form>

            @if ($pesans->isNotEmpty())
                <form action="{{ route('chatbot.hapus') }}" method="POST" class="form-baris"
                      onsubmit="return confirm('Hapus riwayat dari tampilan? Arsip percakapan tetap tersimpan di server.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tombol abu kecil">Hapus riwayat</button>
                </form>
            @endif
        </div>
    </div>

    <div id="bawah"></div>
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

@push('skrip')
<script>
    window.addEventListener('load', function () {
        window.scrollTo(0, document.body.scrollHeight);
    });
</script>
@endpush
