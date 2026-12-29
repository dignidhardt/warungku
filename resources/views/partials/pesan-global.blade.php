{{--
    Notifikasi global: sukses, error, info, dan kesalahan validasi ringkas.

    Di-include tiap laman panel di dekat atas konten (setelah baris tombol-kembali bila ada, sebelum container pertama),
    bukan di atasnya, supaya saat pesan muncul baris judul/navigasi halaman
    tidak ikut terdorong ke bawah; pesan cukup tampil di bawah bar judul.
--}}
@if (session('success'))
    <div class="pesan sukses">{{ session('success') }}</div>
@endif

@if (session('error'))
    <div class="pesan galat">{{ session('error') }}</div>
@endif

@if (session('info'))
    <div class="pesan info">{{ session('info') }}</div>
@endif

@if ($errors->any())
    <div class="pesan galat">
        <strong>Periksa kembali isian berikut:</strong>
        <ul style="margin:8px 0 0 18px;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
