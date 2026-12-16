@extends('layouts.app')

@section('judul', 'Backup')

@section('konten')
    <div class="judul-halaman">
        <div>
            <h2>Backup</h2>
        </div>
    </div>

    <div class="kontainer-patokan">
        <div class="kartu">
            <h3>Kode pemulihan</h3>
            <p class="redup kecil">
                Kode ini dipakai untuk mengenkripsi arsip dan memulihkannya.
            </p>

            <p>
                <code class="kode-pemulihan" id="kode-pemulihan-aktif">{{ \App\Models\BackupKode::format($kodeAktif) }}</code>
            </p>

            <div class="form-baris">
                <button type="button" class="tombol kecil" id="salin-kode">Salin</button>
                <form action="{{ route('backup.kode.ganti') }}" method="POST" class="form-baris"
                    data-konfirmasi="Ganti kode? Arsip berikutnya memakai kode baru; arsip lama tetap memakai kode lama."
                    onsubmit="return confirm(this.dataset.konfirmasi)">
                    @csrf
                    <button type="submit" class="tombol kecil abu">Ganti kode</button>
                </form>
            </div>

            <p class="pesan info">
                Kode ini diperlukan untuk memulihkan arsip. Simpan di tempat aman.
            </p>

            @if ($kodeSebelumnya->isNotEmpty())
                <h4>Kode sebelumnya</h4>
                <div class="tabel-bungkus">
                    <table class="tabel">
                        <thead>
                            <tr>
                                <th>Dibuat</th>
                                <th>Diganti</th>
                                <th>Kode</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($kodeSebelumnya as $kodeLama)
                                <tr>
                                    <td>{{ optional($kodeLama->dibuat_pada)->format('d-m-Y H:i:s') ?? '-' }}</td>
                                    <td>{{ optional($kodeLama->diganti_pada)->format('d-m-Y H:i:s') ?? '-' }}</td>
                                    <td class="kecil"><code class="kode-pemulihan">{{ \App\Models\BackupKode::format($kodeLama->kode) }}</code></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="kartu">
            <h3>Backup lokal server Warungku</h3>
            <p class="redup kecil">
                Arsip tersimpan di server Warungku. Total arsip lokal tersimpan:
                {{ number_format($totalUkuranLokal, 0, ',', '.') }} byte dari
                {{ number_format($kuotaLokalByte, 0, ',', '.') }} byte kuota.
            </p>

            <form action="{{ route('backup.jalankan') }}" method="POST" class="form-baris">
                @csrf
                <button type="submit" class="tombol">Backup sekarang</button>
            </form>
        </div>

        <div class="kartu">
            <h3>Google Drive</h3>

            @if ($driveTerhubung)
                <p>
                    Terhubung sebagai <strong>{{ $drive->email_drive }}</strong>.
                </p>
                @if ($arsipBelumSync > 0)
                    <p class="redup kecil">{{ $arsipBelumSync }} arsip belum tersinkron.</p>
                @endif
                <div class="form-baris">
                    <form action="{{ route('backup.drive.sync') }}" method="POST" class="form-baris">
                        @csrf
                        <button type="submit" class="tombol kecil">Sync ke Google Drive</button>
                    </form>
                    <form action="{{ route('backup.drive.putuskan') }}" method="POST" class="form-baris">
                        @csrf
                        <button type="submit" class="tombol abu kecil">Putuskan</button>
                    </form>
                </div>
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
                Restore hanya ke warung baru/kosong. Cari arsip dengan kode pemulihan,
                atau unggah berkas .zip beserta kodenya.
            </p>

            <h4>Cari arsip dengan kode</h4>
            <form action="{{ route('backup.restore.cari') }}" method="POST" class="form-baris">
                @csrf
                <div class="baris-form">
                    <label for="kode-cari">Kode pemulihan</label>
                    <input type="text" id="kode-cari" name="kode" class="kode-pemulihan"
                        placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" required>
                </div>
                <button type="submit" class="tombol kecil">Cari arsip</button>
            </form>

            @if ($arsipHasilCari !== null)
                <h4>Hasil pencarian</h4>
                @forelse ($arsipHasilCari as $arsipDitemukan)
                    <div class="baris-form">
                        <span class="kecil">{{ $arsipDitemukan->nama_berkas }} ·
                            {{ optional($arsipDitemukan->dibuat_pada)->format('d-m-Y H:i:s') ?? '-' }} ·
                            {{ number_format((int) $arsipDitemukan->ukuran_byte, 0, ',', '.') }} byte</span>
                        <form action="{{ route('backup.restore') }}" method="POST" class="form-baris">
                            @csrf
                            <input type="hidden" name="arsip_id" value="{{ $arsipDitemukan->getKey() }}">
                            <select name="warung_id" required>
                                <option value="">— Pilih warung kosong —</option>
                                @foreach ($warungKosong as $warungTujuan)
                                    <option value="{{ $warungTujuan->getKey() }}">{{ $warungTujuan->nama }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="tombol kecil">Pulihkan</button>
                        </form>
                    </div>
                @empty
                    <p class="redup kecil">Tidak ada arsip untuk kode ini.</p>
                @endforelse
            @endif

            <h4>Unggah berkas .zip</h4>
            <form action="{{ route('backup.restore') }}" method="POST" enctype="multipart/form-data" class="form-baris">
                @csrf
                <div class="baris-form">
                    <label for="file-restore">Berkas arsip (.zip)</label>
                    <input type="file" id="file-restore" name="file" accept=".zip">
                </div>

                <div class="baris-form">
                    <label for="kode-restore">Kode pemulihan</label>
                    <input type="text" id="kode-restore" name="kode" class="kode-pemulihan" required>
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

@push('skrip')
<script>
    (function () {
        var tombol = document.getElementById('salin-kode');
        var kode = document.getElementById('kode-pemulihan-aktif');

        if (!tombol || !kode) {
            return;
        }

        tombol.addEventListener('click', function () {
            var teks = kode.textContent.trim();

            function fallback() {
                var rentang = document.createRange();
                rentang.selectNodeContents(kode);
                var pilihan = window.getSelection();
                pilihan.removeAllRanges();
                pilihan.addRange(rentang);
                document.execCommand('copy');
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(teks).catch(fallback);
            } else {
                fallback();
            }
        });
    })();
</script>
@endpush
