@extends('layouts.app')

@section('judul', 'Backup')

@section('konten')
    <div class="kontainer-patokan">
        <div class="judul-halaman">
            <div>
                <h2>Backup</h2>
                <p class="redup kecil">Kelola arsip, kode pemulihan, dan Google Drive.</p>
            </div>
        </div>

        <div class="kartu kartu-backup">
            <h3>Kode pemulihan</h3>
            <p>
                Kode ini mengenkripsi arsip dan diperlukan untuk memulihkannya. Simpan di tempat aman — tanpa kode ini arsip tidak bisa dibuka.
            </p>

            <div class="kotak-kode"><span class="label-kecil">Kode pemulihan aktif</span><code class="kode-pemulihan" id="kode-pemulihan-aktif">{{ \App\Models\BackupKode::format($kodeAktif) }}</code></div>

            <div class="form-baris">
                <button type="button" class="tombol kecil" id="salin-kode" aria-live="polite">Salin</button>
                <form action="{{ route('backup.kode.ganti') }}" method="POST" class="form-baris"
                    data-konfirmasi="Ganti kode? Arsip berikutnya memakai kode baru; arsip lama tetap memakai kode lama."
                    onsubmit="return confirm(this.dataset.konfirmasi)">
                    @csrf
                    <button type="submit" class="tombol kecil abu">Ganti kode</button>
                </form>
            </div>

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
                                    <td class="sel-waktu">
                                        {{ optional($kodeLama->dibuat_pada)->translatedFormat('d M Y') ?? '-' }}<br>
                                        <span class="waktu-jam">{{ optional($kodeLama->dibuat_pada)->format('H:i') }}</span>
                                    </td>
                                    <td class="sel-waktu">
                                        {{ optional($kodeLama->diganti_pada)->translatedFormat('d M Y') ?? '-' }}<br>
                                        <span class="waktu-jam">{{ optional($kodeLama->diganti_pada)->format('H:i') }}</span>
                                    </td>
                                    <td class="kecil"><span class="kotak-kode"><code class="kode-pemulihan">{{ \App\Models\BackupKode::format($kodeLama->kode) }}</code></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="kartu kartu-backup">
            <h3>Backup lokal server Warungku</h3>
            <p class="redup kecil">
                Arsip tersimpan di server Warungku. Terpakai {{ ukuran_berkas($totalUkuranLokal) }} dari {{ ukuran_berkas($kuotaLokalByte) }} kuota.
            </p>

            <form action="{{ route('backup.jalankan') }}" method="POST" class="form-baris">
                @csrf
                <button type="submit" class="tombol">Backup sekarang</button>
            </form>
        </div>

        <div class="kartu kartu-backup">
            <h3>Google Drive</h3>

            @if ($driveTerhubung)
                <p><span class="lencana biru">Terhubung</span> sebagai <strong>{{ $drive->email_drive }}</strong></p>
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
                <p><span class="lencana abu">Belum terhubung</span></p>
                <p>
                    <a href="{{ route('backup.drive.hubungkan') }}" class="tombol kecil">Hubungkan Google Drive</a>
                </p>
            @endif
        </div>

        <div class="kartu kartu-backup">
            <h3>Daftar Arsip</h3>

            <div class="tabel-bungkus tabel-bungkus-arsip">
                <table class="tabel tabel-arsip">
                    <thead>
                        <tr>
                            <th>Berkas</th>
                            <th>Tujuan</th>
                            <th>Waktu</th>
                            <th>Pemicu</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($arsips as $arsip)
                            <tr>
                                <td class="kecil" data-label="Berkas">
                                    {{ $arsip->nama_berkas }}
                                    <span class="berkas-ukuran">{{ ukuran_berkas($arsip->ukuran_byte) }}</span>
                                </td>
                                <td data-label="Tujuan">{{ $arsip->tujuan === 'google_drive' ? 'Google Drive' : 'Lokal server' }}</td>
                                <td class="sel-waktu" data-label="Waktu">
                                    {{ optional($arsip->dibuat_pada)->translatedFormat('d M Y') ?? '-' }}<br>
                                    <span class="waktu-jam">{{ optional($arsip->dibuat_pada)->format('H:i') }}</span>
                                </td>
                                <td data-label="Pemicu">{{ ucfirst((string) $arsip->pemicu) }}</td>
                                <td data-label="Status">
                                    @if ($arsip->status === 'sukses')
                                        <span class="lencana biru">Sukses</span>
                                    @elseif ($arsip->status === 'gagal')
                                        <span class="lencana abu" title="{{ $arsip->pesan_gagal }}">
                                            Gagal: {{ \Illuminate\Support\Str::limit((string) $arsip->pesan_gagal, 40) }}
                                        </span>
                                    @else
                                        {{ $arsip->status }}
                                    @endif
                                </td>
                                <td data-label="Aksi">
                                    <span class="aksi-baris">
                                        @if ($arsip->tujuan !== 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh', $arsip) }}" class="tombol kecil">Unduh</a>
                                        @endif
                                        @if ($arsip->tujuan === 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh-drive', $arsip) }}" class="tombol kecil">Unduh Drive</a>
                                        @endif
                                        <form action="{{ route('backup.hapus', $arsip) }}" method="POST" class="form-baris"
                                            data-konfirmasi="Hapus arsip ini? Tindakan tidak bisa dibatalkan."
                                            onsubmit="return confirm(this.dataset.konfirmasi)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol kecil abu">Hapus</button>
                                        </form>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="kosong" data-label="">Belum ada arsip backup.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="kartu kartu-backup">
            <h3>Pulihkan dari arsip</h3>
            <p class="redup kecil">
                Restore hanya ke warung baru/kosong. Cari arsip dengan kode pemulihan,
                atau unggah berkas .zip beserta kodenya.
            </p>

            <h4>Cari arsip dengan kode</h4>
            <form action="{{ route('backup.restore.cari') }}" method="POST" class="form-baris">
                @csrf
                <div class="bidang">
                    <label for="kode-cari">Kode pemulihan</label>
                    <input type="text" id="kode-cari" name="kode" class="kode-pemulihan"
                        placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" required>
                </div>
                <button type="submit" class="tombol kecil">Cari arsip</button>
            </form>

            @if ($arsipHasilCari !== null)
                <h4>Hasil pencarian</h4>
                <div class="hasil-cari">
                    @forelse ($arsipHasilCari as $arsipDitemukan)
                        <div class="hasil-baris">
                            <span class="kecil">{{ $arsipDitemukan->nama_berkas }} ·
                                {{ optional($arsipDitemukan->dibuat_pada)->translatedFormat('d M Y') ?? '-' }} ·
                                {{ optional($arsipDitemukan->dibuat_pada)->format('H:i') }} ·
                                {{ ukuran_berkas($arsipDitemukan->ukuran_byte) }}</span>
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
                </div>
            @endif

            <h4>Unggah berkas .zip</h4>
            <form action="{{ route('backup.restore') }}" method="POST" enctype="multipart/form-data" class="form-baris">
                @csrf
                <div class="bidang">
                    <label for="file-restore">Berkas arsip (.zip)</label>
                    <input type="file" id="file-restore" name="file" accept=".zip">
                </div>

                <div class="bidang">
                    <label for="kode-restore">Kode pemulihan</label>
                    <input type="text" id="kode-restore" name="kode" class="kode-pemulihan" required>
                </div>

                <div class="bidang">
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
        var pengaturWaktu;

        if (!tombol || !kode) {
            return;
        }

        function beriUmpanBalik() {
            tombol.textContent = 'Tersalin';
            window.clearTimeout(pengaturWaktu);
            pengaturWaktu = window.setTimeout(function () {
                tombol.textContent = 'Salin';
            }, 2000);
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
                beriUmpanBalik();
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(teks).then(beriUmpanBalik).catch(fallback);
            } else {
                fallback();
            }
        });
    })();
</script>
@endpush
