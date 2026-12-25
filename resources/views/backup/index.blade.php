@extends('layouts.app')

@section('judul', 'Backup')
@section('kelas-isi', 'isi-backup')

@section('konten')
    <div class="kontainer-patokan">
        <div class="judul-halaman">
            <div>
                <div class="judul-baris">
                    <h2>Backup</h2>
                    <span class="tanda-info" tabindex="0" role="note" aria-label="Kelola arsip, kode pemulihan, dan Google Drive." data-info="Kelola arsip, kode pemulihan, dan Google Drive.">!</span>
                </div>
            </div>
        </div>

        @include('partials.pesan-global')

        <div class="kartu kartu-backup">
            <div class="baris-judul">
                <h3>Kode pemulihan</h3>
                <span class="tanda-info" tabindex="0" role="note" aria-label="Kode ini mengenkripsi arsip dan diperlukan untuk memulihkannya. Simpan di tempat aman — tanpa kode ini arsip tidak bisa dibuka." data-info="Kode ini mengenkripsi arsip dan diperlukan untuk memulihkannya. Simpan di tempat aman — tanpa kode ini arsip tidak bisa dibuka.">!</span>
            </div>

            <div class="baris-kode">
                <div class="kotak-kode kotak-kode-aktif">
                    <div class="kotak-kode-isi">
                        <span class="label-kecil">Kode pemulihan aktif</span>
                        <code class="kode-pemulihan" id="kode-pemulihan-aktif">{{ \App\Models\BackupKode::format($kodeAktif) }}</code>
                    </div>
                </div>
                <div class="aksi-ikon">
                    <button type="button" class="tombol-ikon putih" id="salin-kode" aria-label="Salin" title="Salin" aria-live="polite">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                    </button>
                    <form action="{{ route('backup.kode.ganti') }}" method="POST"
                        data-konfirmasi="Ganti kode? Arsip berikutnya memakai kode baru; arsip lama tetap memakai kode lama."
                        onsubmit="return confirm(this.dataset.konfirmasi)">
                        @csrf
                        <button type="submit" class="tombol-ikon" aria-label="Ganti kode" title="Ganti kode">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                        </button>
                    </form>
                </div>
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

        <div class="kartu kartu-backup kartu-kompak">
            <div class="baris-judul baris-tunggal">
                <h3>Backup lokal server Warungku</h3>
                <span class="tanda-info" tabindex="0" role="note" aria-label="Arsip tersimpan di server Warungku. Terpakai {{ ukuran_berkas($totalUkuranLokal) }} dari {{ ukuran_berkas($kuotaLokalByte) }} kuota." data-info="Arsip tersimpan di server Warungku. Terpakai {{ ukuran_berkas($totalUkuranLokal) }} dari {{ ukuran_berkas($kuotaLokalByte) }} kuota.">!</span>
                <form action="{{ route('backup.jalankan') }}" method="POST">
                    @csrf
                    <button type="submit" class="tombol-ikon" aria-label="Backup sekarang" title="Backup sekarang">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                    </button>
                </form>
            </div>
        </div>

        <div class="kartu kartu-backup">
            <div @class(['baris-judul', 'baris-tunggal' => $driveTerhubung, 'baris-drive' => $driveTerhubung])>
                <h3>Google Drive</h3>
                @if ($driveTerhubung)
                    <span class="status-drive">
                        <span class="lencana biru">Terhubung</span> <span class="kata-sebagai">sebagai</span> <strong title="{{ $drive->email_drive }}">{{ $drive->email_drive }}</strong>
                    </span>
                @endif
                <div class="aksi-ikon">
                    @if ($driveTerhubung)
                        <form action="{{ route('backup.drive.sync') }}" method="POST">
                            @csrf
                            <button type="submit" class="tombol-ikon putih" aria-label="Sync ke Google Drive" title="Sync ke Google Drive">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 2 19h20L12 2Z"></path><path d="M2 19h8l4-7"></path><path d="M22 19h-8l-4-7"></path></svg>
                            </button>
                        </form>
                        <form action="{{ route('backup.drive.putuskan') }}" method="POST">
                            @csrf
                            <button type="submit" class="tombol-ikon" aria-label="Putuskan" title="Putuskan">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 15 15 9"></path><path d="M11 6l1-1a5 5 0 0 1 7 7l-1 1"></path><path d="M13 18l-1 1a5 5 0 0 1-7-7l1-1"></path></svg>
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($driveTerhubung)
                @if ($arsipBelumSync > 0)
                    <p class="redup kecil">{{ $arsipBelumSync }} arsip belum tersinkron.</p>
                @endif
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
                            <th class="sel-aksi">Aksi</th>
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
                                        <span class="status-teks">Sukses</span>
                                    @elseif ($arsip->status === 'gagal')
                                        <span class="status-teks" title="{{ $arsip->pesan_gagal }}">Gagal</span>
                                    @else
                                        {{ $arsip->status }}
                                    @endif
                                </td>
                                <td class="sel-aksi" data-label="Aksi">
                                    <span class="aksi-baris">
                                        @if ($arsip->tujuan !== 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh', $arsip) }}" class="tombol-ikon kecil" aria-label="Unduh" title="Unduh">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"></path><polyline points="7 10 12 15 17 10"></polyline><path d="M5 21h14"></path></svg>
                                            </a>
                                        @endif
                                        @if ($arsip->tujuan === 'google_drive' && $arsip->status === 'sukses')
                                            <a href="{{ route('backup.unduh-drive', $arsip) }}" class="tombol-ikon kecil" aria-label="Unduh Drive" title="Unduh Drive">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"></path><polyline points="7 10 12 15 17 10"></polyline><path d="M5 21h14"></path></svg>
                                            </a>
                                        @endif
                                        <form action="{{ route('backup.hapus', $arsip) }}" method="POST" class="form-baris"
                                            data-konfirmasi="Hapus arsip ini? Tindakan tidak bisa dibatalkan."
                                            onsubmit="return confirm(this.dataset.konfirmasi)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tombol-ikon kecil merah" aria-label="Hapus" title="Hapus">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                                            </button>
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
            <div class="baris-judul">
                <h3>Pulihkan dari arsip</h3>
                <span class="tanda-info" tabindex="0" role="note" aria-label="Restore hanya ke warung baru/kosong. Unggah berkas .zip dari Google Drive, atau cari arsip dengan kode pemulihan." data-info="Restore hanya ke warung baru/kosong. Unggah berkas .zip dari Google Drive, atau cari arsip dengan kode pemulihan.">!</span>
            </div>

            <form action="{{ route('backup.restore') }}" method="POST" enctype="multipart/form-data" class="form-baris" id="form-restore-zip">
                @csrf
                <input type="file" id="file-restore" name="file" accept=".zip" class="berkas-sembunyi">
                <div class="baris-judul baris-sub">
                    <h4>Unggah berkas .zip</h4>
                    <span class="nama-berkas-dipilih" id="nama-berkas-restore" aria-live="polite"></span>
                    <label for="file-restore" id="label-file-restore" class="tombol-ikon kecil putih tombol-pilih-berkas" aria-label="Pilih Berkas" title="Pilih Berkas">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#9ec1f0" d="M3 6.5A2.5 2.5 0 0 1 5.5 4h4.1c.68 0 1.33.27 1.8.76L13 6.5h5.5A2.5 2.5 0 0 1 21 9v1.4L3 10.4V6.5Z"></path>
                            <path fill="#3584e4" d="M3.2 9.5h18.6a1 1 0 0 1 .98 1.2l-1.6 8.4A2 2 0 0 1 19.22 21H4.78a2 2 0 0 1-1.96-1.9l-1.6-8.4a1 1 0 0 1 .98-1.2Z"></path>
                        </svg>
                    </label>
                </div>

                <div class="pemisah-atau" role="separator"><span>Atau</span></div>

                <div class="bidang">
                    <label for="kode-cari">Kode pemulihan</label>
                    <div class="baris-input-ikon">
                        <input type="text" id="kode-cari" name="kode" class="kode-pemulihan"
                            placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX">
                        <button type="submit" class="tombol-ikon" aria-label="Cari arsip" title="Cari arsip"
                            formaction="{{ route('backup.restore.cari') }}" formnovalidate>
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        </button>
                    </div>
                </div>

                <hr class="pemisah-kuat">

                <div class="bidang">
                    <label for="warung-tujuan">Warung tujuan (kosong)</label>
                    <div class="baris-warung-tujuan">
                        <select id="warung-tujuan" name="warung_id" required data-warung-tujuan>
                            <option value="">— Pilih warung kosong —</option>
                            @foreach ($warungKosong as $warungTujuan)
                                <option value="{{ $warungTujuan->getKey() }}">{{ $warungTujuan->nama }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="tombol-ikon" id="tambah-warung" aria-label="Buat warung baru" title="Buat warung baru" aria-expanded="false">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        </button>
                    </div>
                </div>

                <div class="panel-warung-baru" id="panel-warung-baru" hidden>
                    <div class="bidang">
                        <label for="warung-baru-nama">Nama Warung</label>
                        <input type="text" id="warung-baru-nama">
                    </div>
                    <div class="bidang">
                        <label for="warung-baru-sandi">Kata Sandi Admin Panel</label>
                        <input type="password" id="warung-baru-sandi" autocomplete="new-password">
                    </div>
                    <div class="aksi-panel-warung-baru">
                        <button type="button" class="tombol kecil" id="warung-baru-simpan">Simpan</button>
                        <button type="button" class="tombol kecil abu" id="warung-baru-batal">Batal</button>
                    </div>
                    <p class="pesan galat" id="warung-baru-pesan" hidden></p>
                </div>

                <button type="submit" class="tombol">Pulihkan</button>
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
                            <form action="{{ route('backup.restore') }}" method="POST" class="form-baris" data-ikut-warung-form>
                                @csrf
                                <input type="hidden" name="arsip_id" value="{{ $arsipDitemukan->getKey() }}">
                                <input type="hidden" name="warung_id" value="" data-ikut-warung>
                                <button type="submit" class="tombol kecil">Pulihkan</button>
                            </form>
                        </div>
                    @empty
                        <p class="redup kecil">Tidak ada arsip untuk kode ini.</p>
                    @endforelse
                </div>
            @endif
        </div>
    </div>
@endsection

@push('skrip')
<script>
    (function () {
        var tombol = document.getElementById('salin-kode');
        var kode = document.getElementById('kode-pemulihan-aktif');
        var pengaturWaktu;

        if (tombol && kode) {
            var htmlAsli = tombol.innerHTML;
            var labelAsli = tombol.getAttribute('aria-label') || 'Salin';
            var judulAsli = tombol.getAttribute('title') || labelAsli;

            function kembalikanIkon() {
                tombol.innerHTML = htmlAsli;
                tombol.setAttribute('aria-label', labelAsli);
                tombol.setAttribute('title', judulAsli);
            }

            function beriUmpanBalik() {
                tombol.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
                tombol.setAttribute('aria-label', 'Tersalin');
                tombol.setAttribute('title', 'Tersalin');
                window.clearTimeout(pengaturWaktu);
                pengaturWaktu = window.setTimeout(kembalikanIkon, 2000);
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
        }

        var fileRestore = document.getElementById('file-restore');
        var labelFileRestore = document.getElementById('label-file-restore');
        var namaBerkasRestore = document.getElementById('nama-berkas-restore');

        function perbaruiNamaBerkas() {
            if (!namaBerkasRestore) return;
            var berkas = fileRestore.files && fileRestore.files[0];
            var nama = berkas ? berkas.name : '';
            namaBerkasRestore.textContent = nama;
            namaBerkasRestore.title = nama;
            namaBerkasRestore.classList.remove('terpotong');
            if (nama && namaBerkasRestore.scrollWidth > namaBerkasRestore.clientWidth) {
                namaBerkasRestore.classList.add('terpotong');
            }
        }

        if (fileRestore && labelFileRestore) {
            fileRestore.addEventListener('change', perbaruiNamaBerkas);
            window.addEventListener('resize', perbaruiNamaBerkas);
        }

        var tambahWarung = document.getElementById('tambah-warung');
        var panelWarungBaru = document.getElementById('panel-warung-baru');
        var warungBaruNama = document.getElementById('warung-baru-nama');
        var warungBaruSandi = document.getElementById('warung-baru-sandi');
        var warungBaruSimpan = document.getElementById('warung-baru-simpan');
        var warungBaruBatal = document.getElementById('warung-baru-batal');
        var warungBaruPesan = document.getElementById('warung-baru-pesan');
        var warungTujuan = document.getElementById('warung-tujuan');

        function sinkronWarung() {
            if (! warungTujuan) return;
            var semua = document.querySelectorAll('input[data-ikut-warung]');
            for (var i = 0; i < semua.length; i++) {
                semua[i].value = warungTujuan.value;
            }
        }

        if (warungTujuan) {
            warungTujuan.addEventListener('change', sinkronWarung);
            sinkronWarung();
        }

        var formIkutWarung = document.querySelectorAll('form[data-ikut-warung-form]');
        for (var k = 0; k < formIkutWarung.length; k++) {
            formIkutWarung[k].addEventListener('submit', function (e) {
                if (! warungTujuan || warungTujuan.value === '') {
                    e.preventDefault();
                    if (warungTujuan) warungTujuan.reportValidity();
                    return;
                }
                sinkronWarung();
            });
        }

        function tutupPanelWarungBaru() {
            panelWarungBaru.hidden = true;
            tambahWarung.setAttribute('aria-expanded', 'false');
            warungBaruNama.value = '';
            warungBaruSandi.value = '';
            warungBaruPesan.textContent = '';
            warungBaruPesan.hidden = true;
        }

        function tampilkanPesanWarungBaru(pesan) {
            warungBaruPesan.textContent = pesan;
            warungBaruPesan.hidden = false;
        }

        if (tambahWarung && panelWarungBaru) {
            tambahWarung.addEventListener('click', function () {
                var dibuka = panelWarungBaru.hidden;
                panelWarungBaru.hidden = !dibuka;
                tambahWarung.setAttribute('aria-expanded', dibuka ? 'true' : 'false');
                if (dibuka) {
                    warungBaruNama.focus();
                }
            });

            warungBaruBatal.addEventListener('click', tutupPanelWarungBaru);

            warungBaruSimpan.addEventListener('click', function () {
                var nama = warungBaruNama.value.trim();
                var sandi = warungBaruSandi.value;

                warungBaruPesan.hidden = true;
                warungBaruPesan.textContent = '';

                if (nama === '') {
                    tampilkanPesanWarungBaru('Nama warung wajib diisi.');
                    return;
                }
                if (sandi.length < 8) {
                    tampilkanPesanWarungBaru('Kata sandi minimal 8 karakter.');
                    return;
                }

                var meta = document.querySelector('meta[name="csrf-token"]');
                var token = meta ? meta.content : '';

                warungBaruSimpan.disabled = true;

                fetch('{{ route('backup.warung.buat') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ nama: nama, password: sandi })
                }).then(function (res) {
                    return res.json().then(function (json) {
                        return { ok: res.ok, json: json };
                    });
                }).then(function (hasil) {
                    if (!hasil.ok) {
                        var errors = hasil.json.errors || {};
                        tampilkanPesanWarungBaru(
                            (errors.nama && errors.nama[0])
                            || (errors.password && errors.password[0])
                            || hasil.json.message
                            || 'Gagal membuat warung.'
                        );
                        return;
                    }

                    var opsi = document.createElement('option');
                    opsi.value = hasil.json.id;
                    opsi.textContent = hasil.json.nama;

                    if (warungTujuan) {
                        warungTujuan.appendChild(opsi);
                        warungTujuan.value = String(hasil.json.id);
                    }
                    sinkronWarung();

                    tutupPanelWarungBaru();
                }).catch(function () {
                    tampilkanPesanWarungBaru('Gagal membuat warung.');
                }).finally(function () {
                    warungBaruSimpan.disabled = false;
                });
            });
        }
    })();
</script>
@endpush
