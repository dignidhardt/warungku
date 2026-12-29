@extends('layouts.app')

@section('judul', 'Riwayat Stok')

@section('konten')
    <div class="flex" style="align-items:center;gap:12px;margin-bottom:12px;">
        @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali ke Inventaris'])
        <p class="kecil" style="margin:0;">Semua stok masuk dan stok keluar yang terjadi, dari yang terbaru.</p>
    </div>

    @include('partials.pesan-global')

    <div class="kartu kartu-bertabs">
        <h2 class="tab-judul-laman">Riwayat Stok</h2>
        <h2>Riwayat Stok</h2>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Produk</th>
                        <th class="tengah">Jenis</th>
                        <th class="tengah">Jumlah</th>
                        <th class="tengah">Stok Sesudah</th>
                        <th>Keterangan</th>
                        <th>Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($mutasis as $mutasi)
                        <tr>
                            <td class="kecil">{{ $mutasi->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $mutasi->produk->nama_produk ?? '—' }}</td>
                            <td class="tengah">
                                @php
                                    $warnaJenis = [
                                        'masuk' => 'hijau',
                                        'keluar' => 'merah',
                                        'penyesuaian' => 'kuning',
                                    ][$mutasi->jenis] ?? 'abu';
                                @endphp
                                <span class="lencana {{ $warnaJenis }}">{{ $mutasi->label }}</span>
                            </td>
                            <td class="tengah">
                                <strong>
                                    {{ $mutasi->jenis === 'keluar' ? '−' : '+' }}{{ $mutasi->jumlah }}
                                </strong>
                            </td>
                            <td class="tengah">{{ $mutasi->stok_sesudah }}</td>
                            <td class="kecil">{{ $mutasi->keterangan ?? '—' }}</td>
                            <td class="kecil">{{ $mutasi->user->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="kosong">Belum ada riwayat stok masuk atau keluar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="paginasi">
            <span>Menampilkan {{ $mutasis->firstItem() ?? 0 }}–{{ $mutasis->lastItem() ?? 0 }} dari {{ $mutasis->total() }} riwayat</span>
            <div class="tautan">{{ $mutasis->links('pagination::warungku') }}</div>
        </div>
    </div>
@endsection
