@extends('layouts.app')

@section('judul', 'Riwayat Pembelian')

@section('konten')
    @php
        $labelDari = \Illuminate\Support\Carbon::parse($dariInput)->translatedFormat('d M Y');
        $labelSampai = \Illuminate\Support\Carbon::parse($sampaiInput)->translatedFormat('d M Y');
        $labelRentang = $dariInput === $sampaiInput ? $labelDari : $labelDari.' – '.$labelSampai;
    @endphp

    <div class="judul-halaman">
        <div class="judul-kiri">
            @include('partials.tombol-kembali', ['href' => route('stok.index'), 'label' => 'Kembali ke Inventaris'])
            <div>
                <h2>Riwayat Pembelian</h2>
            </div>
        </div>
    </div>

    @include('partials.pesan-global')

    <div class="kartu">
        <h3>Riwayat Pembelian — {{ $labelRentang }}</h3>

        <div style="margin-bottom:18px;">
            @include('partials.filter-rentang', [
                'action' => route('pembelian.index'),
                'dariInput' => $dariInput,
                'sampaiInput' => $sampaiInput,
            ])
        </div>

        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>No. Pembelian</th>
                        <th>Tanggal</th>
                        <th>Pemasok</th>
                        <th>Oleh</th>
                        <th class="angka">Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pembelians as $item)
                        <tr>
                            <td>
                                <a href="{{ route('pembelian.show', $item) }}">{{ $item->nomor_pembelian }}</a>
                            </td>
                            <td>{{ $item->tanggal->translatedFormat('d M Y') }}</td>
                            <td>{{ $item->supplier ?: '—' }}</td>
                            <td class="kecil">{{ $item->user->name ?? '—' }}</td>
                            <td class="angka">{{ uang($item->total) }}</td>
                            <td class="kanan">
                                <div class="flex" style="justify-content:flex-end;">
                                    <a href="{{ route('pembelian.show', $item) }}" class="tombol abu kecil">Detail</a>
                                    <form action="{{ route('pembelian.batal', $item) }}" method="POST"
                                          data-konfirmasi="Batalkan pembelian {{ $item->nomor_pembelian }}? Stok akan ditarik kembali."
                                          onsubmit="return confirm(this.dataset.konfirmasi)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tombol merah kecil">Batalkan</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="kosong">Belum ada pembelian pada rentang ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $pembelians->links() }}
    </div>
@endsection
