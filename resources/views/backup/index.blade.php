@extends('layouts.app')

@section('judul', 'Backup')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Backup</h2>
        </div>
    </div>

    <div class="kontainer-patokan">
        @unless ($passphraseSiap)
            <div class="pesan galat">
                Sandi backup belum diatur — hubungi pemilik platform.
            </div>
        @endunless

        <div class="kartu">
            <h3>Backup lokal server Warungku</h3>
            <p class="redup kecil">
                Arsip tersimpan di server Warungku. Total arsip lokal tersimpan:
                {{ number_format($totalUkuranLokal, 0, ',', '.') }} byte.
            </p>

            <form action="{{ route('backup.jalankan') }}" method="POST" class="form-baris">
                @csrf
                <button type="submit" class="tombol" {{ $passphraseSiap ? '' : 'disabled' }}>Backup sekarang</button>
            </form>
        </div>

        <div class="kartu">
            <h3>Google Drive</h3>

            @if ($driveTerhubung)
                <p>
                    Terhubung sebagai <strong>{{ $drive->email_drive }}</strong>.
                </p>
                <form action="{{ route('backup.drive.putuskan') }}" method="POST" class="form-baris">
                    @csrf
                    <button type="submit" class="tombol abu kecil">Putuskan</button>
                </form>
            @else
                <p class="redup">Belum terhubung.</p>
                <p>
                    <a href="{{ route('backup.drive.hubungkan') }}" class="tombol kecil">Hubungkan Google Drive</a>
                </p>
            @endif
        </div>

        <div class="kartu">
            <h3>Daftar Arsip</h3>

            <div class="tabel-bungkus">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Nama Berkas</th>
                            <th>Tujuan</th>
                            <th>Ukuran</th>
                            <th>Waktu</th>
                            <th>Pemicu</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($arsips as $arsip)
                            <tr>
                                <td class="kecil">{{ $arsip->nama_berkas }}</td>
                                <td>{{ $arsip->tujuan === 'google_drive' ? 'Google Drive' : 'Backup lokal server Warungku' }}</td>
                                <td>{{ number_format((int) $arsip->ukuran_byte, 0, ',', '.') }} byte</td>
                                <td>{{ optional($arsip->dibuat_pada)->format('d-m-Y H:i:s') ?? '-' }}</td>
                                <td>{{ $arsip->pemicu }}</td>
                                <td>
                                    @if ($arsip->status === 'sukses')
                                        <span class="lencana biru">sukses</span>
                                    @elseif ($arsip->status === 'gagal')
                                        <span class="lencana abu" title="{{ $arsip->pesan_gagal }}">
                                            gagal: {{ \Illuminate\Support\Str::limit((string) $arsip->pesan_gagal, 40) }}
                                        </span>
                                    @else
                                        {{ $arsip->status }}
                                    @endif
                                </td>
                                <td class="tengah">
                                    <span class="aksi-baris">
                                        @if ($arsip->tujuan !== 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh', $arsip) }}" class="tombol kecil">Unduh</a>
                                        @endif
                                        @if ($arsip->tujuan === 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh-drive', $arsip) }}" class="tombol kecil">Unduh Drive</a>
                                        @endif
                                        <form action="{{ route('backup.hapus', $arsip) }}" method="POST" class="form-baris">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol kecil abu">Hapus</button>
                                        </form>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="kosong">Belum ada arsip backup.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="kartu">
            <h3>Pulihkan dari arsip</h3>
            <p class="redup kecil">
                Restore hanya ke warung baru/kosong. Unggah berkas .zip arsip, atau pilih
                arsip lokal dari daftar untuk warung tujuan yang sama.
            </p>

            <form action="{{ route('backup.restore') }}" method="POST" enctype="multipart/form-data" class="form-baris">
                @csrf

                <div class="baris-form">
                    <label for="file-restore">Berkas arsip (.zip)</label>
                    <input type="file" id="file-restore" name="file" accept=".zip">
                </div>

                <div class="baris-form">
                    <label for="arsip-lokal">Arsip lokal</label>
                    <select id="arsip-lokal" name="arsip_id">
                        <option value="">— Pilih berkas unggahan di atas —</option>
                        @foreach ($arsips->where('tujuan', 'lokal')->where('status', 'sukses') as $arsipLokal)
                            <option value="{{ $arsipLokal->getKey() }}">{{ $arsipLokal->nama_berkas }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="baris-form">
                    <label for="warung-tujuan">Warung tujuan (kosong)</label>
                    <select id="warung-tujuan" name="warung_id" required>
                        <option value="">— Pilih warung kosong —</option>
                        @foreach ($warungKosong as $warungTujuan)
                            <option value="{{ $warungTujuan->getKey() }}">{{ $warungTujuan->nama }}</option>
                        @endforeach
                    </select>
                </div>

                <button type="submit" class="tombol">Pulihkan</button>
            </form>
        </div>
    </div>
@endsection
