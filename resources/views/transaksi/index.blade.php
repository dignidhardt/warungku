@extends('layouts.app')

@section('judul', 'Kasir')

@push('gaya')
<style>
    /* Gaya khusus Kasir yang tidak dipakai di laman lain. Tata letak utama
       (grid, keranjang, kotak metode, papan total) ada di warungku.css. */
    .petunjuk { font-size: 12px; color: var(--abu); margin-top: 5px; }
    .pesan-kasir { margin-bottom: 14px; }

    /* Baris tambah produk: tempel langsung di bawah daftar isi keranjang. */
    .tambah-produk {
        display: flex;
        gap: 10px;
        align-items: flex-end;
        flex-wrap: wrap;
    }
    .tambah-produk .bidang { margin-bottom: 0; }
    .tambah-produk .saran-produk { flex: 1 1 240px; min-width: 0; }
    .tambah-produk .satuan-produk { flex: 0 0 92px; }
    .tambah-produk input { height: 38px; }
    .tambah-produk .tombol { height: 38px; flex: 0 0 auto; }

    /* Stepper jumlah: dua tombol segitiga menumpuk menempel tanpa gap,
       setinggi input (38px). Tombol membagi sisa tinggi secara rata. */
    .stepper-qty { display: flex; flex-direction: column; gap: 0; flex: 0 0 auto; align-self: stretch; }
    .stepper-qty .stepper-tombol {
        width: 44px;
        flex: 1 1 0;
        min-height: 17px;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    #qty-produk { -moz-appearance: textfield; appearance: textfield; }
    #qty-produk::-webkit-outer-spin-button,
    #qty-produk::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

    /* Saran pencarian produk: replaces datalist, which is awkward on a phone.
       Dipakai `position: fixed` supaya tidak ikut terpotong kotak tabel. */
    .saran-produk {
        position: relative;
    }
    .daftar-saran {
        position: fixed;
        z-index: 60;
        background: var(--putih);
        border: 1px solid var(--garis);
        border-radius: 8px;
        box-shadow: 0 8px 22px rgba(15, 23, 42, .13);
        max-height: 260px;
        overflow-y: auto;
        display: none;
    }
    .daftar-saran.aktif { display: block; }
    .saran-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        cursor: pointer;
        border-bottom: 1px solid var(--garis);
    }
    .saran-item:last-child { border-bottom: none; }
    .saran-item:hover, .saran-item.dipilih { background: var(--latar-lembut-2); }
    .saran-item .saran-nama { font-size: 14px; }
    .saran-item .saran-meta { font-size: 12px; color: var(--abu); }
    .saran-item .saran-harga { font-size: 13px; font-weight: 600; white-space: nowrap; }

    /* Papan total di kartu Transaksi (kolom kiri). */
    .papan-total { margin-bottom: 16px; }

    /* Popup top-layer di atas halaman, tidak menangkap klik. */
    .popup-kasir {
        position: fixed;
        top: 16px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 200;
        pointer-events: none;
        background: var(--merah, #c0392b);
        color: #fff;
        padding: 10px 18px;
        border-radius: 10px;
        font-weight: 600;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .25);
    }
    .popup-kasir[hidden] { display: none; }
</style>
@endpush

@section('konten')
    @include('partials.pesan-global')

    {{-- Tempat pesan dari JS: satu wadah, bukan alert() yang memblokir. --}}
    <div id="pesan-kasir"></div>
    <div id="popup-kasir" class="popup-kasir" hidden></div>

    <div class="kasir-grid">
        <div class="kasir-kiri">
            {{-- ---------- Pilih produk ---------- --}}
            <div class="kartu">
                <h3>Pilih Produk</h3>

                <div class="tambah-produk">
                    <div class="bidang saran-produk">
                        <label for="cari-produk" class="label-sr">Pilih Produk</label>
                        <input type="text" id="cari-produk" autocomplete="off"
                               placeholder="Pilih Produk">
                        <div class="daftar-saran" id="daftar-saran"></div>
                    </div>

                    <div class="bidang satuan-produk">
                        <label for="qty-produk" class="label-sr">Jumlah</label>
                        <input type="number" id="qty-produk" value="1" min="1" step="1">
                    </div>
                    <div class="stepper-qty">
                        <button type="button" id="qty-naik" class="tombol hijau stepper-tombol" aria-label="Tambah jumlah">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor" aria-hidden="true">
                                <path d="M12 7l6 9H6z"/>
                            </svg>
                        </button>
                        <button type="button" id="qty-turun" class="tombol hijau stepper-tombol" aria-label="Kurangi jumlah">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor" aria-hidden="true">
                                <path d="M12 17L6 8h12z"/>
                            </svg>
                        </button>
                    </div>

                    <button type="button" id="btn-tambah" class="tombol">+ Tambah</button>
                </div>
            </div>

            {{-- ---------- Transaksi: grand total & pembayaran ---------- --}}
            <div class="kartu" id="kartu-transaksi">
                <h3>Transaksi</h3>

                <div class="papan-total">
                    <span class="label">Grand Total</span>
                    <strong id="teks-total">{{ uang(0) }}</strong>
                </div>

                <div class="bidang">
                    <label>Metode Bayar</label>
                    <div class="metode-grid" id="metode-grid">
                        @php
                            // Kotak yang aktif sejak awal = Tunai bila ada,
                            // selain itu metode pertama. JS memilih ulang saat
                            // halaman siap; ini hanya supaya paint pertama
                            // sudah benar (tidak berkedip).
                            $kodeAwalan = null;
                            foreach ($metode as $m) {
                                if ($m['kode'] === 'tunai') { $kodeAwalan = $m['kode']; break; }
                            }
                            if ($kodeAwalan === null && $metode !== []) {
                                $kodeAwalan = $metode[0]['kode'];
                            }
                        @endphp
                        @foreach ($metode as $m)
                            <button type="button" class="kotak-metode {{ $m['kode'] === $kodeAwalan ? 'aktif' : '' }}"
                                    data-kode="{{ $m['kode'] }}"
                                    data-tipe="{{ $m['tipe'] }}"
                                    data-default="{{ $m['is_default'] ? '1' : '0' }}"
                                    data-nama="{{ $m['nama'] }}"
                                    data-gambar="{{ $m['gambar_url'] ?? '' }}"
                                    aria-pressed="{{ $m['kode'] === $kodeAwalan ? 'true' : 'false' }}">
                                <span class="kotak-metode-gambar">
                                    @if ($m['gambar_url'])
                                        <img src="{{ $m['gambar_url'] }}" alt="Gambar {{ $m['nama'] }}">
                                    @elseif ($m['tipe'] === 'tunai')
                                        <svg class="ikon-uang" viewBox="0 0 64 40" aria-hidden="true">
                                            <rect x="1" y="1" width="62" height="38" rx="5" fill="#E6F6F3" stroke="#0D9D8D" stroke-width="2"/>
                                            <rect x="9" y="9" width="46" height="22" rx="3" fill="#0D9D8D" opacity=".18"/>
                                            <circle cx="32" cy="20" r="7" fill="none" stroke="#0B7E72" stroke-width="2"/>
                                            <text x="32" y="24" text-anchor="middle" font-size="9" font-weight="700" fill="#0B7E72">Rp</text>
                                        </svg>
                                    @else
                                        <span class="teks-qris">QRIS</span>
                                    @endif
                                </span>
                                <span class="kotak-metode-nama">
                                    {{ $m['nama'] }}
                                    @if ($m['is_default'])
                                        <span class="lencana biru">Default</span>
                                    @endif
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="baris-bayar">
                    <label for="input-bayar">Uang Diterima</label>
                    <input type="text" id="input-bayar" inputmode="numeric"
                           data-rupiah-asli="bayar" placeholder="0">
                </div>

                {{-- Kembalian hanya relevan untuk tunai: untuk QRIS/transfer
                     uangnya pas, jadi barisnya disembunyikan (bukan sekadar
                     menampilkan Rp 0 yang bikin bingung). Metode awal adalah
                     Tunai, jadi baris ini tampil sejak paint pertama. --}}
                <div class="baris-bayar" id="baris-kembalian">
                    <span>Kembalian</span>
                    <strong class="kembalian" id="teks-kembalian">{{ uang(0) }}</strong>
                </div>

                <form id="form-transaksi" method="POST" action="{{ route('transaksi.store') }}">
                    @csrf
                    <input type="hidden" name="keranjang" id="input-keranjang">
                    {{-- Input tersembunyi ini yang menerima angka polos dari field
                         tampilan "Rp 100.000,00". Atribut data-rupiah-tujuan
                         menghubungkan keduanya. --}}
                    <input type="hidden" name="bayar" id="input-bayar-hidden" data-rupiah-tujuan="bayar">
                    <input type="hidden" name="metode_bayar" id="input-metode-hidden">
                    <button type="submit" class="tombol hijau blok" id="btn-simpan" disabled>
                        Simpan
                    </button>
                </form>
            </div>
        </div>

        <aside class="kasir-kanan">
            {{-- ---------- Keranjang: daftar barang dibeli ---------- --}}
            <div class="kartu">
                <h3>Keranjang</h3>

                <div class="keranjang-list" id="isi-keranjang">
                    <div class="keranjang-kosong" id="keranjang-kosong">
                        Belum ada produk di keranjang.
                    </div>
                </div>

                <div class="keranjang-subtotal">
                    <span>Subtotal</span>
                    <strong id="teks-subtotal">{{ uang(0) }}</strong>
                </div>
            </div>
        </aside>
    </div>

    {{-- ---------- Popup QRIS ---------- --}}
    <div class="modal-latar" id="modal-qris" hidden>
        <div class="modal-kotak qr-kotak" role="dialog" aria-modal="true" aria-labelledby="judul-qris">
            <div class="modal-kepala">
                <h3 id="judul-qris">Pembayaran QRIS</h3>
                <button type="button" class="modal-tutup" id="btn-tutup-qris" aria-label="Tutup">&times;</button>
            </div>

            <div class="qr-isi">
                <div class="qr-jumlah" id="qris-jumlah">{{ uang(0) }}</div>

                <div class="qr-kanvas-bungkus">
                    <canvas id="qris-kanvas" width="260" height="260" hidden></canvas>
                    <img id="qris-gambar" src="" alt="QRIS pembayaran" hidden>
                </div>

                <div class="qr-status" id="qris-status">
                    <span class="titik"></span>
                    <span id="qris-status-teks">Menunggu pembayaran…</span>
                </div>

                <p class="qr-teks" id="qris-keterangan">
                    Minta pembeli memindai QR di atas. Status diperbarui otomatis.
                </p>

                <p class="qr-teks qr-peringatan" id="qris-peringatan" hidden>
                    QR masih aktif — menutup popup tidak membatalkan pembayaran.
                </p>

                <div class="modal-aksi" id="qris-aksi-gateway">
                    <button type="button" class="tombol abu" id="btn-batal-qris">Batal</button>
                </div>

                {{-- Untuk metode QRIS custom (gambar statis): dua tombol tegas. --}}
                <div class="modal-aksi" id="qris-aksi-custom" hidden>
                    <button type="button" class="tombol abu" id="btn-batal-custom">Batal</button>
                    <button type="button" class="tombol hijau" id="btn-berhasil-custom">Berhasil</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('skrip')
{{--
    Daftar produk & metode dikirim dari server sebagai JSON, bukan lewat
    <datalist>. Alasannya: datalist bawaan browser tampil berbeda di tiap
    perangkat dan di HP sering tidak bisa dipilih dengan rapi.

    PENTING: jangan menulis `@json($produk->map(...))` di dalam view.
    Blade mem-parse `=>` dan `[` sebagai directive-nya sendiri sehingga
    halaman gagal dengan "Unclosed '['". Semua data disiapkan di controller.
--}}
{{--
    Encoder QR vanilla-JS (byte mode, EC level M), ditulis inline agar tidak
    bergantung pada CDN/npm. Algoritmanya port dari qrcode-generator gaya
    Kazuhiko Arase / node-qrcode (MIT); hasilnya sudah diverifikasi identik
    modul-per-modul dengan pustaka itu.
--}}
<script>
(function (root) {
    'use strict';

    var CODEWORDS_COUNT = [
        0, 26, 44, 70, 100, 134, 172, 196, 242, 292, 346,
        404, 466, 532, 581, 655, 733, 815, 901, 991, 1085,
        1156, 1258, 1364, 1474, 1588, 1706, 1828, 1921, 2051, 2185,
        2323, 2465, 2611, 2761, 2876, 3034, 3196, 3362, 3532, 3706
    ];

    // Hanya EC level M: [(v-1)*4 + 1] dari tabel standar.
    var EC_BLOCKS_M = [
        1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
        17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49
    ];
    var EC_CODEWORDS_M = [
        10, 16, 26, 36, 48, 64, 72, 88, 110, 130, 150, 176, 198, 216, 240, 280, 308, 338, 364, 416,
        442, 476, 504, 560, 588, 644, 700, 728, 784, 812, 868, 924, 980, 1036, 1064, 1120, 1204, 1260, 1316, 1372
    ];

    var EXP_TABLE = new Uint8Array(512);
    var LOG_TABLE = new Uint8Array(256);

    (function () {
        var x = 1;
        for (var i = 0; i < 255; i++) {
            EXP_TABLE[i] = x;
            LOG_TABLE[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11D;
        }
        for (var j = 255; j < 512; j++) EXP_TABLE[j] = EXP_TABLE[j - 255];
    })();

    function gfMul(a, b) {
        if (a === 0 || b === 0) return 0;
        return EXP_TABLE[LOG_TABLE[a] + LOG_TABLE[b]];
    }

    function polyMul(p1, p2) {
        var coeff = new Uint8Array(p1.length + p2.length - 1);
        for (var i = 0; i < p1.length; i++) {
            for (var j = 0; j < p2.length; j++) coeff[i + j] ^= gfMul(p1[i], p2[j]);
        }
        return coeff;
    }

    function polyMod(dividend, divisor) {
        var result = new Uint8Array(dividend);
        while (result.length - divisor.length >= 0) {
            var coeff = result[0];
            for (var i = 0; i < divisor.length; i++) result[i] ^= gfMul(divisor[i], coeff);
            var offset = 0;
            while (offset < result.length && result[offset] === 0) offset++;
            result = result.slice(offset);
        }
        return result;
    }

    function generateECPolynomial(degree) {
        var poly = new Uint8Array([1]);
        for (var i = 0; i < degree; i++) poly = polyMul(poly, new Uint8Array([1, EXP_TABLE[i]]));
        return poly;
    }

    function rsEncode(data, degree, genPoly) {
        var padded = new Uint8Array(data.length + degree);
        padded.set(data);
        var remainder = polyMod(padded, genPoly);
        var start = degree - remainder.length;
        if (start > 0) {
            var buff = new Uint8Array(degree);
            buff.set(remainder, start);
            return buff;
        }
        return remainder;
    }

    function BitBuffer() {
        this.buffer = [];
        this.length = 0;
    }
    BitBuffer.prototype.put = function (num, length) {
        for (var i = 0; i < length; i++) this.putBit(((num >>> (length - i - 1)) & 1) === 1);
    };
    BitBuffer.prototype.putBit = function (bit) {
        var bufIndex = Math.floor(this.length / 8);
        if (this.buffer.length <= bufIndex) this.buffer.push(0);
        if (bit) this.buffer[bufIndex] |= (0x80 >>> (this.length % 8));
        this.length++;
    };

    function bchDigit(data) {
        var digit = 0;
        while (data !== 0) {
            digit++;
            data >>>= 1;
        }
        return digit;
    }

    var G15 = (1 << 10) | (1 << 8) | (1 << 5) | (1 << 4) | (1 << 2) | (1 << 1) | (1 << 0);
    var G15_MASK = (1 << 14) | (1 << 12) | (1 << 10) | (1 << 4) | (1 << 1);
    var G15_BCH = bchDigit(G15);

    function formatBits(mask) {
        var data = (0 << 3) | mask; // EC level M -> bit 0
        var d = data << 10;
        while (bchDigit(d) - G15_BCH >= 0) d ^= (G15 << (bchDigit(d) - G15_BCH));
        return ((data << 10) | d) ^ G15_MASK;
    }

    var G18 = (1 << 12) | (1 << 11) | (1 << 10) | (1 << 9) | (1 << 8) | (1 << 5) | (1 << 2) | (1 << 0);
    var G18_BCH = bchDigit(G18);

    function versionBits(version) {
        var d = version << 12;
        while (bchDigit(d) - G18_BCH >= 0) d ^= (G18 << (bchDigit(d) - G18_BCH));
        return (version << 12) | d;
    }

    function Symbol(size) {
        this.size = size;
        this.data = new Uint8Array(size * size);
        this.reserved = new Uint8Array(size * size);
    }
    Symbol.prototype.set = function (row, col, value, reserved) {
        var idx = row * this.size + col;
        this.data[idx] = value ? 1 : 0;
        if (reserved) this.reserved[idx] = 1;
    };
    Symbol.prototype.get = function (row, col) {
        return this.data[row * this.size + col];
    };
    Symbol.prototype.xor = function (row, col, value) {
        this.data[row * this.size + col] ^= value ? 1 : 0;
    };
    Symbol.prototype.isReserved = function (row, col) {
        return this.reserved[row * this.size + col];
    };

    function setupFinderPattern(matrix) {
        var size = matrix.size;
        var pos = [[0, 0], [size - 7, 0], [0, size - 7]];
        for (var i = 0; i < 3; i++) {
            var row = pos[i][0];
            var col = pos[i][1];
            for (var r = -1; r <= 7; r++) {
                if (row + r <= -1 || size <= row + r) continue;
                for (var c = -1; c <= 7; c++) {
                    if (col + c <= -1 || size <= col + c) continue;
                    if ((r >= 0 && r <= 6 && (c === 0 || c === 6)) ||
                        (c >= 0 && c <= 6 && (r === 0 || r === 6)) ||
                        (r >= 2 && r <= 4 && c >= 2 && c <= 4)) {
                        matrix.set(row + r, col + c, true, true);
                    } else {
                        matrix.set(row + r, col + c, false, true);
                    }
                }
            }
        }
    }

    function setupTimingPattern(matrix) {
        var size = matrix.size;
        for (var r = 8; r < size - 8; r++) {
            var value = r % 2 === 0;
            matrix.set(r, 6, value, true);
            matrix.set(6, r, value, true);
        }
    }

    function alignmentPositions(version) {
        if (version === 1) return [];
        var posCount = Math.floor(version / 7) + 2;
        var size = version * 4 + 17;
        var intervals = size === 145 ? 26 : Math.ceil((size - 13) / (2 * posCount - 2)) * 2;
        var positions = [size - 7];
        for (var i = 1; i < posCount - 1; i++) positions[i] = positions[i - 1] - intervals;
        positions.push(6);
        positions.reverse();

        var coords = [];
        var n = positions.length;
        for (var a = 0; a < n; a++) {
            for (var b = 0; b < n; b++) {
                if ((a === 0 && b === 0) || (a === 0 && b === n - 1) || (a === n - 1 && b === 0)) continue;
                coords.push([positions[a], positions[b]]);
            }
        }
        return coords;
    }

    function setupAlignmentPattern(matrix, version) {
        var pos = alignmentPositions(version);
        for (var i = 0; i < pos.length; i++) {
            var row = pos[i][0];
            var col = pos[i][1];
            for (var r = -2; r <= 2; r++) {
                for (var c = -2; c <= 2; c++) {
                    if (r === -2 || r === 2 || c === -2 || c === 2 || (r === 0 && c === 0)) {
                        matrix.set(row + r, col + c, true, true);
                    } else {
                        matrix.set(row + r, col + c, false, true);
                    }
                }
            }
        }
    }

    function setupVersionInfo(matrix, version) {
        var size = matrix.size;
        var bits = versionBits(version);
        for (var i = 0; i < 18; i++) {
            var row = Math.floor(i / 3);
            var col = i % 3 + size - 8 - 3;
            var mod = ((bits >> i) & 1) === 1;
            matrix.set(row, col, mod, true);
            matrix.set(col, row, mod, true);
        }
    }

    function setupFormatInfo(matrix, mask) {
        var size = matrix.size;
        var bits = formatBits(mask);
        for (var i = 0; i < 15; i++) {
            var mod = ((bits >> i) & 1) === 1;
            if (i < 6) {
                matrix.set(i, 8, mod, true);
            } else if (i < 8) {
                matrix.set(i + 1, 8, mod, true);
            } else {
                matrix.set(size - 15 + i, 8, mod, true);
            }

            if (i < 8) {
                matrix.set(8, size - i - 1, mod, true);
            } else if (i < 9) {
                matrix.set(8, 15 - i - 1 + 1, mod, true);
            } else {
                matrix.set(8, 15 - i - 1, mod, true);
            }
        }
        matrix.set(size - 8, 8, 1, true);
    }

    function setupData(matrix, data) {
        var size = matrix.size;
        var inc = -1;
        var row = size - 1;
        var bitIndex = 7;
        var byteIndex = 0;

        for (var col = size - 1; col > 0; col -= 2) {
            if (col === 6) col--;
            while (true) {
                for (var c = 0; c < 2; c++) {
                    if (!matrix.isReserved(row, col - c)) {
                        var dark = false;
                        if (byteIndex < data.length) dark = ((data[byteIndex] >>> bitIndex) & 1) === 1;
                        matrix.set(row, col - c, dark);
                        bitIndex--;
                        if (bitIndex === -1) {
                            byteIndex++;
                            bitIndex = 7;
                        }
                    }
                }
                row += inc;
                if (row < 0 || size <= row) {
                    row -= inc;
                    inc = -inc;
                    break;
                }
            }
        }
    }

    function maskAt(pattern, i, j) {
        switch (pattern) {
            case 0: return (i + j) % 2 === 0;
            case 1: return i % 2 === 0;
            case 2: return j % 3 === 0;
            case 3: return (i + j) % 3 === 0;
            case 4: return (Math.floor(i / 2) + Math.floor(j / 3)) % 2 === 0;
            case 5: return (i * j) % 2 + (i * j) % 3 === 0;
            case 6: return ((i * j) % 2 + (i * j) % 3) % 2 === 0;
            case 7: return ((i * j) % 3 + (i + j) % 2) % 2 === 0;
        }
        throw new Error('mask');
    }

    function applyMask(pattern, matrix) {
        var size = matrix.size;
        for (var col = 0; col < size; col++) {
            for (var row = 0; row < size; row++) {
                if (matrix.isReserved(row, col)) continue;
                matrix.xor(row, col, maskAt(pattern, row, col));
            }
        }
    }

    function penaltyN1(data) {
        var size = data.size;
        var points = 0;
        for (var row = 0; row < size; row++) {
            var sameCol = 0, sameRow = 0, lastCol = null, lastRow = null;
            for (var col = 0; col < size; col++) {
                var m = data.get(row, col);
                if (m === lastCol) {
                    sameCol++;
                } else {
                    if (sameCol >= 5) points += 3 + (sameCol - 5);
                    lastCol = m;
                    sameCol = 1;
                }
                m = data.get(col, row);
                if (m === lastRow) {
                    sameRow++;
                } else {
                    if (sameRow >= 5) points += 3 + (sameRow - 5);
                    lastRow = m;
                    sameRow = 1;
                }
            }
            if (sameCol >= 5) points += 3 + (sameCol - 5);
            if (sameRow >= 5) points += 3 + (sameRow - 5);
        }
        return points;
    }

    function penaltyN2(data) {
        var size = data.size;
        var points = 0;
        for (var row = 0; row < size - 1; row++) {
            for (var col = 0; col < size - 1; col++) {
                var sum = data.get(row, col) + data.get(row, col + 1) +
                    data.get(row + 1, col) + data.get(row + 1, col + 1);
                if (sum === 4 || sum === 0) points++;
            }
        }
        return points * 3;
    }

    function penaltyN3(data) {
        var size = data.size;
        var points = 0;
        for (var row = 0; row < size; row++) {
            var bitsCol = 0, bitsRow = 0;
            for (var col = 0; col < size; col++) {
                bitsCol = ((bitsCol << 1) & 0x7FF) | data.get(row, col);
                if (col >= 10 && (bitsCol === 0x5D0 || bitsCol === 0x05D)) points++;
                bitsRow = ((bitsRow << 1) & 0x7FF) | data.get(col, row);
                if (col >= 10 && (bitsRow === 0x5D0 || bitsRow === 0x05D)) points++;
            }
        }
        return points * 40;
    }

    function penaltyN4(data) {
        var dark = 0;
        var total = data.data.length;
        for (var i = 0; i < total; i++) dark += data.data[i];
        var k = Math.abs(Math.ceil((dark * 100 / total) / 5) - 10);
        return k * 10;
    }

    function bestMask(matrix) {
        var best = 0;
        var lowest = Infinity;
        for (var p = 0; p < 8; p++) {
            setupFormatInfo(matrix, p);
            applyMask(p, matrix);
            var score = penaltyN1(matrix) + penaltyN2(matrix) + penaltyN3(matrix) + penaltyN4(matrix);
            applyMask(p, matrix);
            if (score < lowest) {
                lowest = score;
                best = p;
            }
        }
        return best;
    }

    function bestVersion(byteLength) {
        for (var v = 1; v <= 40; v++) {
            var total = CODEWORDS_COUNT[v];
            var ec = EC_CODEWORDS_M[v - 1];
            var dataBits = (total - ec) * 8;
            var usable = dataBits - 4 - (v < 10 ? 8 : 16);
            if (byteLength * 8 <= usable) return v;
        }
        throw new Error('Data terlalu panjang untuk QR.');
    }

    function utf8Bytes(text) {
        if (typeof TextEncoder !== 'undefined') return new TextEncoder().encode(text);
        var out = [];
        for (var i = 0; i < text.length; i++) {
            var code = text.charCodeAt(i);
            if (code < 0x80) out.push(code);
            else if (code < 0x800) out.push(0xC0 | (code >> 6), 0x80 | (code & 0x3F));
            else out.push(0xE0 | (code >> 12), 0x80 | ((code >> 6) & 0x3F), 0x80 | (code & 0x3F));
        }
        return new Uint8Array(out);
    }

    function createCodewords(buffer, version) {
        var total = CODEWORDS_COUNT[version];
        var ecTotal = EC_CODEWORDS_M[version - 1];
        var dataTotal = total - ecTotal;
        var blockCount = EC_BLOCKS_M[version - 1];

        var blocksInGroup2 = total % blockCount;
        var blocksInGroup1 = blockCount - blocksInGroup2;
        var totalInGroup1 = Math.floor(total / blockCount);
        var dataInGroup1 = Math.floor(dataTotal / blockCount);
        var dataInGroup2 = dataInGroup1 + 1;
        var ecCount = totalInGroup1 - dataInGroup1;

        var genPoly = generateECPolynomial(ecCount);
        var bufferBytes = new Uint8Array(buffer.buffer);

        var dcData = [];
        var ecData = [];
        var offset = 0;
        var maxDataSize = 0;

        for (var b = 0; b < blockCount; b++) {
            var dataSize = b < blocksInGroup1 ? dataInGroup1 : dataInGroup2;
            var block = bufferBytes.slice(offset, offset + dataSize);
            dcData[b] = block;
            ecData[b] = rsEncode(block, ecCount, genPoly);
            offset += dataSize;
            maxDataSize = Math.max(maxDataSize, dataSize);
        }

        var data = new Uint8Array(total);
        var index = 0;
        for (var i = 0; i < maxDataSize; i++) {
            for (var r = 0; r < blockCount; r++) {
                if (i < dcData[r].length) data[index++] = dcData[r][i];
            }
        }
        for (var e = 0; e < ecCount; e++) {
            for (var q = 0; q < blockCount; q++) data[index++] = ecData[q][e];
        }
        return data;
    }

    function createData(version, bytes) {
        var buffer = new BitBuffer();
        buffer.put(4, 4); // indikator mode byte
        buffer.put(bytes.length, version < 10 ? 8 : 16);
        for (var i = 0; i < bytes.length; i++) buffer.put(bytes[i], 8);

        var total = CODEWORDS_COUNT[version];
        var ecTotal = EC_CODEWORDS_M[version - 1];
        var dataBits = (total - ecTotal) * 8;

        if (buffer.length + 4 <= dataBits) buffer.put(0, 4);
        while (buffer.length % 8 !== 0) buffer.putBit(false);

        var remaining = (dataBits - buffer.length) / 8;
        for (var p = 0; p < remaining; p++) buffer.put(p % 2 ? 0x11 : 0xEC, 8);

        return createCodewords(buffer, version);
    }

    function encode(text) {
        var bytes = utf8Bytes(String(text));
        var version = bestVersion(bytes.length);
        var data = createData(version, bytes);
        var size = version * 4 + 17;
        var matrix = new Symbol(size);

        setupFinderPattern(matrix);
        setupTimingPattern(matrix);
        setupAlignmentPattern(matrix, version);
        setupFormatInfo(matrix, 0);
        if (version >= 7) setupVersionInfo(matrix, version);
        setupData(matrix, data);

        var mask = bestMask(matrix);
        applyMask(mask, matrix);
        setupFormatInfo(matrix, mask);

        return { size: size, data: matrix.data, version: version, mask: mask };
    }

    root.QR = { encode: encode };
})(window);
</script>

<script>
(function () {
    'use strict';

    const daftarProduk = @json($daftarProduk);
    const daftarMetode = @json($metode);
    const urlStore = @json(route('transaksi.store'));
    const urlQris = @json(route('transaksi.qris'));
    const urlQrisStatus = @json(route('transaksi.qris.status', ['draft' => '__DRAFT__']));
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    let keranjang = [];
    // Metode awal = Tunai (pembayaran paling sering, dan Uang Diterima bisa
    // langsung diketik). Dipakai juga setelah transaksi selesai, supaya kasir
    // tidak harus memilih ulang Tunai tiap kali.
    // Dicocokkan lewat KODE 'tunai', bukan tipe: Transfer & Kartu debit
    // bertipe 'tunai' di master data (uang tunai-non-kembalian), tetapi
    // hanya metode berkode 'tunai' yang punya kembalian.
    const metodeAwal = function () {
        return daftarMetode.find(function (m) { return m.kode === 'tunai'; })
            || (daftarMetode.length ? daftarMetode[0] : null);
    };
    let metodeAktif = metodeAwal();

    const elCari = document.getElementById('cari-produk');
    const elQty = document.getElementById('qty-produk');
    const elBody = document.getElementById('isi-keranjang');
    const elTotal = document.getElementById('teks-total');
    const elSubtotal = document.getElementById('teks-subtotal');
    const elBayar = document.getElementById('input-bayar');
    const elKembalian = document.getElementById('teks-kembalian');
    const elBarisKembalian = document.getElementById('baris-kembalian');
    const elKeranjang = document.getElementById('input-keranjang');
    const elBayarHidden = document.getElementById('input-bayar-hidden');
    const elMetodeHidden = document.getElementById('input-metode-hidden');
    const elMetodeGrid = document.getElementById('metode-grid');
    const btnSimpan = document.getElementById('btn-simpan');
    const wadahPesan = document.getElementById('pesan-kasir');
    const elPopup = document.getElementById('popup-kasir');
    const wadahSaran = document.getElementById('daftar-saran');

    const modalQris = document.getElementById('modal-qris');
    const judulQris = document.getElementById('judul-qris');
    const qrisJumlah = document.getElementById('qris-jumlah');
    const qrisKanvas = document.getElementById('qris-kanvas');
    const qrisGambar = document.getElementById('qris-gambar');
    const qrisStatus = document.getElementById('qris-status');
    const qrisStatusTeks = document.getElementById('qris-status-teks');
    const qrisKeterangan = document.getElementById('qris-keterangan');
    const qrisPeringatan = document.getElementById('qris-peringatan');
    const qrisAksiGateway = document.getElementById('qris-aksi-gateway');
    const qrisAksiCustom = document.getElementById('qris-aksi-custom');

    let timerPolling = null;
    let popupTerbuka = false;
    // Menandai POST transaksi sedang berjalan. Enter ganda di input qty/uang
    // tetap memicu implicit submission walau tombol Simpan disabled, jadi
    // handler submit wajib menolak kiriman kedua di sini.
    let sedangKirim = false;
    // Draft QRIS Default yang masih dipantau. Selama tidak null, polling tetap
    // jalan walau popup ditutup — menutup popup TIDAK membatalkan pembayaran.
    let draftQrisAktif = null;
    // Payload/gambar QR draft aktif, disimpan supaya popup yang dibuka lagi
    // menampilkan QR yang sama (bukan kanvas kosong).
    let payloadQrisAktif = null;
    let gambarQrisAktif = null;
    // Nominal draft (dari respons POST /transaksi/qris) — popup yang dibuka
    // lagi harus menampilkan nilai draft ini, bukan total keranjang terkini.
    let jumlahDraftAktif = null;
    // Snapshot keranjang saat draft dibuat. Polling latar hanya boleh
    // mengosongkan form bila keranjang memang belum berubah sejak itu.
    let snapshotKeranjangDraft = null;
    // Cache status terakhir supaya popup yang dibuka lagi menampilkan keadaan
    // terkini, bukan teks awal.
    let statusQrisDefault = null;

    /* ---------- Format & hitungan ---------- */

    // Format rupiah: "Rp 100.000,00" — sama dengan helper `uang()` di PHP.
    const rupiah = function (angka) {
        const n = Math.round((Number(angka) || 0) * 100) / 100;
        const absolut = Math.abs(n).toFixed(2).replace('.', ',');
        const ribuan = absolut.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        return (n < 0 ? '\u2212 ' : '') + 'Rp ' + ribuan;
    };

    const subtotal = function () {
        return keranjang.reduce(function (jumlah, item) {
            return jumlah + item.harga * item.qty;
        }, 0);
    };

    // Diskon per item tidak boleh melebihi subtotal item itu: kalau iya,
    // harga item bisa negatif dan laporan omzet rusak.
    const diskonItem = function (item) {
        return Math.max(0, Math.min(item.diskon || 0, item.harga * item.qty));
    };

    const totalDiskon = function () {
        return keranjang.reduce(function (jumlah, item) {
            return jumlah + diskonItem(item);
        }, 0);
    };

    const totalItem = function (item) {
        return item.harga * item.qty - diskonItem(item);
    };

    const grandTotal = function () {
        return subtotal() - totalDiskon();
    };

    // Kembalian hanya untuk metode berkode 'tunai'. Transfer/Kartu debit
    // bertipe 'tunai' di master data tetapi uangnya dianggap pas (server
    // memaksa bayar = total, kembali = 0), jadi layar harus sama.
    const metodeTunai = function () {
        return !!metodeAktif && metodeAktif.kode === 'tunai';
    };

    function tampilkanPesan(teks, jenis) {
        wadahPesan.innerHTML = '';

        if (!teks) {
            return;
        }

        const div = document.createElement('div');
        div.className = 'pesan ' + (jenis || 'galat') + ' pesan-kasir';
        div.textContent = teks;
        wadahPesan.appendChild(div);
    }

    let timerPopup = null;

    function tampilkanPopup(teks) {
        elPopup.textContent = teks;
        elPopup.hidden = false;
        clearTimeout(timerPopup);
        timerPopup = setTimeout(function () {
            elPopup.hidden = true;
        }, 5000);
    }

    /* ---------- Pencarian dengan saran ---------- */

    let produkTerpilih = null;
    let saranTerlihat = [];
    let indeksSaran = -1;

    function cariSaran(kata) {
        const kunci = kata.trim().toLowerCase();

        if (!kunci) {
            return [];
        }

        return daftarProduk.filter(function (p) {
            return p.nama.toLowerCase().indexOf(kunci) !== -1
                || String(p.barcode).indexOf(kunci) !== -1;
        }).slice(0, 8);
    }

    function gambarSaran(daftar) {
        wadahSaran.innerHTML = '';
        saranTerlihat = daftar;
        indeksSaran = -1;

        if (!daftar.length) {
            wadahSaran.classList.remove('aktif');
            return;
        }

        daftar.forEach(function (p, i) {
            const item = document.createElement('div');
            item.className = 'saran-item';
            item.dataset.index = i;

            const kiri = document.createElement('div');
            const nama = document.createElement('div');
            nama.className = 'saran-nama';
            nama.textContent = p.nama;
            const meta = document.createElement('div');
            meta.className = 'saran-meta';
            meta.textContent = p.stok > 0
                ? 'stok ' + p.stok + ' ' + p.satuan + ' · ' + p.barcode
                : 'stok habis · ' + p.barcode;
            kiri.appendChild(nama);
            kiri.appendChild(meta);

            const harga = document.createElement('div');
            harga.className = 'saran-harga';
            harga.textContent = rupiah(p.harga);

            item.appendChild(kiri);
            item.appendChild(harga);
            item.addEventListener('mousedown', function (event) {
                // mousedown, bukan click: klik berikutnya menghilangkan fokus
                // input dan menutup daftar sebelum event click sempat terjadi.
                event.preventDefault();
            });
            item.addEventListener('click', function () {
                pilihProduk(p);
            });

            wadahSaran.appendChild(item);
        });

        posisikanSaran();
        wadahSaran.classList.add('aktif');
    }

    /* Daftar saran memakai `position: fixed`, jadi posisinya dihitung dari
       kotak layar input, bukan dari kotak dokumen. */
    function posisikanSaran() {
        const kotak = elCari.getBoundingClientRect();

        wadahSaran.style.left = kotak.left + 'px';
        wadahSaran.style.top = (kotak.bottom + 4) + 'px';
        wadahSaran.style.width = kotak.width + 'px';
    }

    function sembunyikanSaran() {
        wadahSaran.classList.remove('aktif');
        wadahSaran.innerHTML = '';
        saranTerlihat = [];
        indeksSaran = -1;
    }

    function tandaiSaranTerpilih() {
        wadahSaran.querySelectorAll('.saran-item').forEach(function (item, i) {
            item.classList.toggle('dipilih', i === indeksSaran);
        });
    }

    function pilihProduk(p) {
        produkTerpilih = p;
        elCari.value = p.nama;
        sembunyikanSaran();
        elQty.focus();
        elQty.select();
    }

    /* ---------- Keranjang ---------- */

    // Input diskon per baris memakai format ribuan sederhana: hanya digit,
    // dipisah titik tiap tiga angka. Nilainya disimpan sebagai angka polos.
    function formatRibuan(nilai) {
        const bersih = String(nilai == null ? '' : nilai).replace(/[^0-9]/g, '');

        if (bersih === '') {
            return '';
        }

        return bersih.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function angkaDariTeks(teks) {
        const bersih = String(teks == null ? '' : teks).replace(/[^0-9]/g, '');

        return bersih === '' ? 0 : parseInt(bersih, 10);
    }

    function gambarKeranjang() {
        elBody.innerHTML = '';

        if (keranjang.length === 0) {
            const kosong = document.createElement('div');
            kosong.className = 'keranjang-kosong';
            kosong.textContent = 'Belum ada produk di keranjang.';
            elBody.appendChild(kosong);
        } else {
            keranjang.forEach(function (item, indeks) {
                const baris = document.createElement('div');
                baris.className = 'keranjang-item';

                const atas = document.createElement('div');
                atas.className = 'keranjang-baris-atas';

                const nama = document.createElement('div');
                nama.className = 'keranjang-nama';
                nama.textContent = item.nama;

                const total = document.createElement('div');
                total.className = 'keranjang-total-item';
                total.textContent = rupiah(totalItem(item));

                atas.appendChild(nama);
                atas.appendChild(total);

                const bawah = document.createElement('div');
                bawah.className = 'keranjang-baris-bawah';

                const hargaSatuan = document.createElement('span');
                hargaSatuan.className = 'keranjang-meta';
                hargaSatuan.textContent = rupiah(item.harga) + ' x';

                const inputQty = document.createElement('input');
                inputQty.type = 'number';
                inputQty.min = '1';
                inputQty.max = String(item.stok);
                inputQty.value = item.qty;
                inputQty.title = 'Jumlah';
                inputQty.addEventListener('change', function () {
                    const baru = Math.max(1, parseInt(inputQty.value, 10) || 1);

                    if (baru > item.stok) {
                        tampilkanPesan('Stok "' + item.nama + '" hanya ' + item.stok + ' ' + item.satuan + '.');
                        inputQty.value = item.qty;
                        return;
                    }

                    keranjang[indeks].qty = baru;
                    // Diskon tidak boleh melebihi subtotal baris setelah qty
                    // turun. Nilai uang tetap aman (server ikut clamp), tetapi
                    // tanpa clamp di layar total diskon terlihat membingungkan.
                    keranjang[indeks].diskon = Math.min(
                        keranjang[indeks].diskon || 0,
                        item.harga * baru
                    );
                    gambarKeranjang();
                });

                const labelDiskon = document.createElement('label');
                labelDiskon.textContent = 'Diskon';

                const inputDiskon = document.createElement('input');
                inputDiskon.type = 'text';
                inputDiskon.inputMode = 'numeric';
                inputDiskon.className = 'input-diskon-item';
                inputDiskon.placeholder = '0';
                inputDiskon.value = formatRibuan(item.diskon || 0);
                inputDiskon.addEventListener('input', function () {
                    const angka = angkaDariTeks(inputDiskon.value);
                    const batas = item.harga * item.qty;

                    if (angka > batas) {
                        // Koreksi di layar, bukan diam-diam: kasir harus tahu
                        // diskonnya dipotong ke harga barang.
                        inputDiskon.value = formatRibuan(batas);
                        keranjang[indeks].diskon = batas;
                        tampilkanPesan('Diskon "' + item.nama + '" paling besar ' + rupiah(batas) + '.');
                    } else {
                        keranjang[indeks].diskon = angka;
                    }

                    gambarKeranjangRingkas();
                });

                const btnHapus = document.createElement('button');
                btnHapus.type = 'button';
                btnHapus.className = 'hapus-item';
                btnHapus.innerHTML = '&times;';
                btnHapus.title = 'Hapus item';
                btnHapus.addEventListener('click', function () {
                    keranjang.splice(indeks, 1);
                    gambarKeranjang();
                });

                bawah.appendChild(hargaSatuan);
                bawah.appendChild(inputQty);
                bawah.appendChild(labelDiskon);
                bawah.appendChild(inputDiskon);
                bawah.appendChild(btnHapus);

                baris.appendChild(atas);
                baris.appendChild(bawah);
                elBody.appendChild(baris);
            });
        }

        gambarKeranjangRingkas();
    }

    // Serialisasi keranjang yang dikirim ke server (dan dipakai sebagai
    // snapshot draft QRIS). Disatukan supaya perbandingan snapshot selalu
    // memakai bentuk yang persis sama.
    function serialisasiKeranjang() {
        return JSON.stringify(keranjang.map(function (item) {
            return { id: item.id, qty: item.qty, diskon: diskonItem(item) };
        }));
    }

    // Bagian keranjang yang berubah saat qty/diskon diketik: subtotal, total
    // kartu transaksi, input tersembunyi, dan status tombol Simpan. Dipisah
    // dari gambarKeranjang supaya mengetik diskon tidak menghapus fokus.
    function gambarKeranjangRingkas() {
        elSubtotal.textContent = rupiah(subtotal());
        elTotal.textContent = rupiah(grandTotal());
        elKeranjang.value = serialisasiKeranjang();

        hitungKembalian();
        btnSimpan.disabled = keranjang.length === 0 || popupTerbuka;
    }

    function hitungKembalian() {
        const nilaiTotal = grandTotal();
        elMetodeHidden.value = metodeAktif ? metodeAktif.kode : '';

        // Kembalian hanya untuk tunai. Baris kembalian disembunyikan untuk
        // metode lain: Transfer/Kartu debit tidak punya kembalian, dan hanya
        // menampilkan "Rp 0,00" akan membingungkan.
        //
        // Disembunyikan lewat `style.display`, bukan atribut `hidden`:
        // `.baris-bayar` punya `display: flex` di CSS yang MENANG atas
        // `[hidden]` bawaan browser, jadi atribut itu tidak berefek.
        //
        // Baris "Uang Diterima" TETAP tampil (dinonaktifkan, berisi total):
        // itu menunjukkan jumlah yang memang ditagihkan untuk metode non-tunai.
        const tampilTunai = metodeTunai();
        elBarisKembalian.style.display = tampilTunai ? '' : 'none';

        // Untuk QRIS/transfer/debit tidak ada kembalian: uang yang diterima
        // dianggap pas, jadi kolom uang diterima dinonaktifkan.
        if (!metodeTunai()) {
            elBayar.value = window.Rupiah.format(nilaiTotal);
            elBayar.disabled = true;
            elKembalian.textContent = rupiah(0);
            elBayarHidden.value = nilaiTotal;
            return;
        }

        elBayar.disabled = false;

        // Nilai uang dibaca dari input tersembunyi, bukan dari field
        // tampilan: field tampilan berisi "Rp 100.000,00" yang tidak bisa
        // di-parse langsung sebagai angka.
        const bayar = parseInt(elBayarHidden.value, 10) || 0;
        const selisih = bayar - nilaiTotal;

        elKembalian.textContent = rupiah(selisih > 0 ? selisih : 0);
        elKembalian.style.color = (bayar > 0 && selisih < 0) ? 'var(--merah-teks)' : 'var(--hijau)';
        elBayarHidden.value = bayar;
    }

    function resetForm() {
        keranjang = [];
        produkTerpilih = null;
        elCari.value = '';
        elQty.value = 1;
        elBayar.value = '';
        elBayarHidden.value = '';
        pilihMetode(metodeAwal());
        gambarKeranjang();
    }

    /* ---------- Metode bayar ---------- */

    function pilihMetode(metode) {
        metodeAktif = metode;

        elMetodeGrid.querySelectorAll('.kotak-metode').forEach(function (kotak) {
            const aktif = !!metode && kotak.dataset.kode === metode.kode;
            kotak.classList.toggle('aktif', aktif);
            kotak.setAttribute('aria-pressed', aktif ? 'true' : 'false');
        });

        hitungKembalian();
    }

    elMetodeGrid.addEventListener('click', function (event) {
        const kotak = event.target.closest('.kotak-metode');

        if (!kotak) {
            return;
        }

        const metode = daftarMetode.find(function (m) {
            return m.kode === kotak.dataset.kode;
        });

        if (metode) {
            pilihMetode(metode);
        }
    });

    /* ---------- Kirim transaksi (tunai / non-QRIS-default) ---------- */

    function kirimTransaksi(metodeKode) {
        return fetch(urlStore, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                keranjang: elKeranjang.value,
                bayar: parseInt(elBayarHidden.value, 10) || 0,
                metode_bayar: metodeKode
            })
        }).then(function (respons) {
            return respons.json().catch(function () { return {}; }).then(function (data) {
                return { ok: respons.ok, status: respons.status, data: data };
            });
        });
    }

    /* ---------- Modal QRIS ---------- */

    function bukaModalQris(judul) {
        modalQris.hidden = false;
        popupTerbuka = true;
        judulQris.textContent = judul || 'Pembayaran QRIS';
        qrisJumlah.textContent = rupiah(grandTotal());
        btnSimpan.disabled = true;
        qrisKanvas.hidden = true;
        qrisGambar.hidden = true;
        // Peringatan hanya relevan untuk QR gateway yang benar-benar aktif.
        qrisPeringatan.hidden = true;
    }

    function tutupModalQris() {
        modalQris.hidden = true;
        popupTerbuka = false;

        // Popup gateway yang draftnya masih aktif: polling DILANJUTKAN di
        // latar. Menutup popup tidak membatalkan pembayaran, jadi status harus
        // tetap dipantau supaya uang yang masuk tidak berakhir tanpa nota.
        if (!draftQrisAktif) {
            hentikanPolling();
        }

        qrisKanvas.hidden = true;
        qrisGambar.hidden = true;
        btnSimpan.disabled = keranjang.length === 0;
    }

    function aturStatusQris(teks, gagal) {
        qrisStatusTeks.textContent = teks;
        qrisStatus.classList.toggle('gagal', !!gagal);
    }

    function tampilkanQrPayload(payload) {
        // Payload EMV dirender di sisi klien memakai encoder inline (MIT).
        // ini menghindari ketergantungan CDN/npm dan tetap bisa dipindai.
        //
        // Quiet zone 4 modul digambar DI DALAM kanvas (bukan sekadar padding
        // CSS): standar QRIS/EMV mewajibkan area putih selebar 4 modul di
        // sekeliling simbol, kalau tidak banyak pemindai menolak membacanya.
        try {
            const qr = window.QR.encode(payload);
            const QUIET_MODUL = 4;
            const skala = Math.max(1, Math.floor(260 / (qr.size + QUIET_MODUL * 2)));
            const sisi = (qr.size + QUIET_MODUL * 2) * skala;
            const offset = QUIET_MODUL * skala;

            qrisKanvas.width = sisi;
            qrisKanvas.height = sisi;

            const ctx = qrisKanvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, sisi, sisi);
            ctx.fillStyle = '#111827';

            for (let baris = 0; baris < qr.size; baris++) {
                for (let kolom = 0; kolom < qr.size; kolom++) {
                    if (qr.data[baris * qr.size + kolom]) {
                        ctx.fillRect(offset + kolom * skala, offset + baris * skala, skala, skala);
                    }
                }
            }

            qrisKanvas.hidden = false;
            qrisGambar.hidden = true;
            return true;
        } catch (e) {
            return false;
        }
    }

    function tampilkanGambarQr(url) {
        if (!url) {
            return false;
        }

        qrisGambar.src = url;
        qrisGambar.hidden = false;
        qrisKanvas.hidden = true;
        return true;
    }

    function hentikanPolling() {
        if (timerPolling) {
            clearInterval(timerPolling);
            timerPolling = null;
        }
    }

    function mulaiPolling(draftId) {
        hentikanPolling();

        draftQrisAktif = draftId;
        statusQrisDefault = 'pending';

        const url = urlQrisStatus.replace('__DRAFT__', String(draftId));

        const cek = function () {
            fetch(url, {
                headers: { 'Accept': 'application/json' }
            }).then(function (respons) {
                return respons.json().catch(function () { return {}; });
            }).then(function (data) {
                if (data.status === 'paid') {
                    hentikanPolling();

                    const jumlahDraft = jumlahDraftAktif;
                    const keranjangUtuh = snapshotKeranjangDraft !== null
                        && serialisasiKeranjang() === snapshotKeranjangDraft;

                    draftQrisAktif = null;
                    payloadQrisAktif = null;
                    gambarQrisAktif = null;
                    jumlahDraftAktif = null;
                    snapshotKeranjangDraft = null;
                    statusQrisDefault = 'paid';

                    // Nota sudah dibuat server: keranjang tidak boleh dipakai
                    // lagi walau popup sudah ditutup. Popup ditutup hanya bila
                    // masih terbuka.
                    if (!modalQris.hidden) {
                        tutupModalQris();
                    }

                    // Kasir mungkin sudah menyusun keranjang BARU setelah draft
                    // dibuat. Mengosongkannya di sini akan membuang pekerjaan
                    // itu, jadi hanya reset bila keranjang belum tersentuh.
                    if (keranjangUtuh) {
                        resetForm();
                        tampilkanPesan('Pembayaran QRIS diterima. Transaksi tersimpan.', 'sukses');
                    } else {
                        tampilkanPesan(
                            'Pembayaran QRIS diterima'
                                + (jumlahDraft !== null ? ' (' + rupiah(jumlahDraft) + ')' : '')
                                + '. Transaksi tersimpan; keranjang yang sedang disusun tidak diubah.',
                            'sukses'
                        );
                    }

                    return;
                }

                if (data.status === 'gagal') {
                    hentikanPolling();
                    draftQrisAktif = null;
                    payloadQrisAktif = null;
                    gambarQrisAktif = null;
                    jumlahDraftAktif = null;
                    snapshotKeranjangDraft = null;
                    statusQrisDefault = 'gagal';

                    aturStatusQris(data.alasan || 'Pembayaran gagal.', true);
                    qrisKeterangan.textContent = 'Keranjang dipertahankan. Coba lagi atau pilih metode lain.';

                    // Popup mungkin sudah ditutup: beri tahu lewat pesan halaman
                    // supaya kegagalan tidak hilang diam-diam.
                    if (modalQris.hidden) {
                        tampilkanPesan(data.alasan || 'Pembayaran QRIS gagal. Keranjang dipertahankan.');
                    }
                    return;
                }

                // Masih menunggu: perbarui status bila popup terbuka.
                statusQrisDefault = 'pending';

                if (!modalQris.hidden) {
                    aturStatusQris('Menunggu pembayaran…', false);
                }
            }).catch(function () {
                // Gangguan jaringan sesaat: biarkan polling berikutnya mencoba.
            });
        };

        timerPolling = setInterval(cek, 3000);
        cek();
    }

    function mulaiQrisDefault() {
        // Draft sebelumnya masih aktif (popup ditutup lalu dibuka lagi):
        // tampilkan QR/status yang sudah ada, JANGAN buat draft kedua —
        // pembeli bisa memindai QR lama dan uang masuk dua kali.
        if (draftQrisAktif) {
            bukaModalQris('Pembayaran QRIS');
            qrisAksiGateway.hidden = false;
            qrisAksiCustom.hidden = true;
            qrisJumlah.textContent = rupiah(jumlahDraftAktif !== null ? jumlahDraftAktif : grandTotal());
            qrisKeterangan.textContent = 'Minta pembeli memindai QR di atas. Status diperbarui otomatis.';
            qrisPeringatan.hidden = false;

            // Tampilkan kembali QR yang masih aktif supaya pembeli bisa
            // memindai ulang.
            let tampil = false;

            if (payloadQrisAktif) {
                tampil = tampilkanQrPayload(payloadQrisAktif);
            }

            if (!tampil && gambarQrisAktif) {
                tampil = tampilkanGambarQr(gambarQrisAktif);
            }

            if (statusQrisDefault === 'pending') {
                aturStatusQris('Menunggu pembayaran…', false);
            }

            return;
        }

        bukaModalQris('Pembayaran QRIS');
        qrisAksiGateway.hidden = false;
        qrisAksiCustom.hidden = true;
        aturStatusQris('Menyiapkan QR…', false);
        qrisKeterangan.textContent = 'Minta pembeli memindai QR di atas. Status diperbarui otomatis.';

        // Snapshot diambil dari body yang benar-benar dikirim: bila keranjang
        // berubah selama permintaan berjalan, draft tetap terikat pada isi lama.
        const keranjangDraft = elKeranjang.value;
        snapshotKeranjangDraft = keranjangDraft;

        fetch(urlQris, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                keranjang: keranjangDraft,
                metode: metodeAktif ? metodeAktif.kode : 'qris'
            })
        }).then(function (respons) {
            return respons.json().catch(function () { return {}; }).then(function (data) {
                return { ok: respons.ok, data: data };
            });
        }).then(function (hasil) {
            const data = hasil.data || {};

            if (!hasil.ok || !data.success) {
                snapshotKeranjangDraft = null;
                aturStatusQris(data.message || 'Gagal membuat QRIS.', true);
                qrisKeterangan.textContent = 'Keranjang dipertahankan. Periksa konfigurasi gateway atau pilih metode lain.';
                return;
            }

            // Nominal draft disimpan: popup yang dibuka lagi harus menampilkan
            // nilai QR yang benar-benar terbit, bukan total keranjang terkini.
            jumlahDraftAktif = (data.jumlah === null || data.jumlah === undefined || data.jumlah === '')
                ? null
                : Number(data.jumlah);

            qrisJumlah.textContent = rupiah(data.jumlah);
            aturStatusQris('Menunggu pembayaran…', false);

            payloadQrisAktif = data.qris_payload || null;
            gambarQrisAktif = data.qris_image_url || null;

            let tampil = false;

            if (data.qris_payload) {
                tampil = tampilkanQrPayload(data.qris_payload);
            }

            // Fallback: gambar QR dari gateway bila payload kosong atau gagal
            // dirender.
            if (!tampil && data.qris_image_url) {
                tampil = tampilkanGambarQr(data.qris_image_url);
            }

            if (!tampil) {
                aturStatusQris('QR tidak bisa ditampilkan.', true);
            }

            qrisPeringatan.hidden = false;

            mulaiPolling(data.draft_id);
        }).catch(function () {
            aturStatusQris('Tidak dapat menghubungi server.', true);
        });
    }

    function mulaiQrisCustom() {
        bukaModalQris(metodeAktif ? metodeAktif.nama : 'Pembayaran QRIS');
        qrisAksiGateway.hidden = true;
        qrisAksiCustom.hidden = false;
        qrisKeterangan.textContent = 'Pindai QR di atas, lalu tekan Berhasil setelah pembayaran diterima.';

        const url = metodeAktif ? metodeAktif.gambar_url : '';

        if (!tampilkanGambarQr(url)) {
            aturStatusQris('Gambar QRIS belum diunggah untuk metode ini.', true);
        } else {
            aturStatusQris('Menunggu konfirmasi kasir…', false);
        }
    }

    /* ---------- Kejadian ---------- */

    elCari.addEventListener('input', function () {
        const daftar = cariSaran(elCari.value);

        // Teks yang persis sama dengan nama produk (dipakai scanner barcode
        // yang mengirim label lengkap) langsung dipilih, tanpa perlu klik.
        const persis = daftar.find(function (p) { return p.nama === elCari.value.trim(); });

        if (persis && daftar.length === 1) {
            pilihProduk(persis);
            return;
        }

        produkTerpilih = null;
        gambarSaran(daftar);
    });

    elCari.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (!saranTerlihat.length) {
                return;
            }
            event.preventDefault();
            indeksSaran += (event.key === 'ArrowDown' ? 1 : -1);
            if (indeksSaran < 0) indeksSaran = saranTerlihat.length - 1;
            if (indeksSaran >= saranTerlihat.length) indeksSaran = 0;
            tandaiSaranTerpilih();
            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();

            if (indeksSaran >= 0 && saranTerlihat[indeksSaran]) {
                pilihProduk(saranTerlihat[indeksSaran]);
                return;
            }

            document.getElementById('btn-tambah').click();
            return;
        }

        if (event.key === 'Escape') {
            sembunyikanSaran();
        }
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.saran-produk')) {
            sembunyikanSaran();
        }
    });

    window.addEventListener('scroll', function () {
        if (wadahSaran.classList.contains('aktif')) {
            posisikanSaran();
        }
    }, true);

    window.addEventListener('resize', function () {
        if (wadahSaran.classList.contains('aktif')) {
            posisikanSaran();
        }
    });

    document.getElementById('btn-tambah').addEventListener('click', function () {
        if (!produkTerpilih) {
            // Belum pilih dari saran: cari persis berdasarkan teks yang diketik.
            const teks = elCari.value.trim();
            const cocok = daftarProduk.find(function (p) {
                return p.nama.toLowerCase() === teks.toLowerCase() || String(p.barcode) === teks;
            });

            if (!cocok) {
                tampilkanPopup('Produk tidak dikenali. Pilih dari daftar yang muncul saat mengetik.');
                elCari.focus();
                return;
            }

            produkTerpilih = cocok;
        }

        const produk = produkTerpilih;
        const qty = Math.max(1, parseInt(elQty.value, 10) || 1);
        const sudahAda = keranjang.find(function (item) { return item.id === produk.id; });
        const totalQty = (sudahAda ? sudahAda.qty : 0) + qty;

        if (totalQty > produk.stok) {
            tampilkanPesan('Stok "' + produk.nama + '" tidak cukup. Sisa: ' + produk.stok + ' ' + produk.satuan + '.');
            return;
        }

        if (sudahAda) {
            sudahAda.qty = totalQty;
        } else {
            keranjang.push({
                id: produk.id, nama: produk.nama, harga: produk.harga,
                qty: qty, stok: produk.stok, satuan: produk.satuan, diskon: 0
            });
        }

        tampilkanPesan('');
        produkTerpilih = null;
        elCari.value = '';
        elQty.value = 1;
        elCari.focus();
        gambarKeranjang();
    });

    elBayar.addEventListener('input', hitungKembalian);

    // Uang Diterima diformat langsung di sini (bukan oleh rupiah.js, yang
    // sudah dilepas dari input ini lewat hilangnya atribut data-rupiah).
    // Angka mentah disimpan terpisah dari tampilan. Membaca semua digit dari
    // tampilan terformat ikut membawa dua nol desimal (",00"), sehingga
    // setiap ketikan mengalikan nilai dengan 100. Karena itu yang dibaca
    // hanya bagian sebelum koma desimal; posisi kursor dipertahankan dari
    // jumlah digit integer di kirinya.
    let bayarMentah = '';
    elBayar.addEventListener('input', function () {
        const bagianInteger = elBayar.value.split(',')[0];
        const posisiLama = elBayar.selectionStart || 0;
        const digitKiri = elBayar.value.slice(0, posisiLama).split(',')[0].replace(/\D/g, '').length;

        bayarMentah = bagianInteger.replace(/\D/g, '');
        const angka = bayarMentah === '' ? 0 : parseInt(bayarMentah, 10);

        elBayar.value = angka > 0 ? rupiah(angka) : '';
        elBayarHidden.value = String(angka);
        hitungKembalian();

        if (digitKiri > 0 && document.activeElement === elBayar) {
            let hitung = 0;
            let posisiBaru = elBayar.value.length;
            for (let i = 0; i < elBayar.value.length; i++) {
                if (elBayar.value[i] === ',') {
                    break;
                }
                if (/\d/.test(elBayar.value[i])) {
                    hitung++;
                    if (hitung === digitKiri) {
                        posisiBaru = i + 1;
                        break;
                    }
                }
            }
            elBayar.setSelectionRange(posisiBaru, posisiBaru);
        }
    });

    document.getElementById('qty-naik').addEventListener('click', function () {
        elQty.value = (parseInt(elQty.value, 10) || 0) + 1;
        elQty.dispatchEvent(new Event('input', { bubbles: true }));
    });

    document.getElementById('qty-turun').addEventListener('click', function () {
        elQty.value = Math.max(1, (parseInt(elQty.value, 10) || 0) - 1);
        elQty.dispatchEvent(new Event('input', { bubbles: true }));
    });

    // Tombol Batal di popup gateway: tutup tanpa efek, keranjang dipertahankan.
    document.getElementById('btn-tutup-qris').addEventListener('click', tutupModalQris);
    document.getElementById('btn-batal-qris').addEventListener('click', tutupModalQris);

    modalQris.addEventListener('click', function (event) {
        if (event.target === modalQris) {
            tutupModalQris();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modalQris.hidden) {
            tutupModalQris();
        }
    });

    // QRIS custom: Batal hanya menutup; Berhasil baru menyimpan transaksi.
    document.getElementById('btn-batal-custom').addEventListener('click', tutupModalQris);

    document.getElementById('btn-berhasil-custom').addEventListener('click', function () {
        if (!konfirmasiTransaksiSaatDraftQris()) {
            return;
        }

        const tombol = this;
        tombol.disabled = true;
        tombol.textContent = 'Menyimpan...';

        kirimTransaksi(metodeAktif ? metodeAktif.kode : 'qris').then(function (hasil) {
            tombol.disabled = false;
            tombol.textContent = 'Berhasil';

            if (!hasil.ok || !hasil.data.success) {
                tampilkanPesan((hasil.data && hasil.data.message) || 'Transaksi gagal disimpan.');
                return;
            }

            tutupModalQris();
            resetForm();
            tampilkanPesan('Transaksi ' + hasil.data.nomor_transaksi + ' tersimpan.', 'sukses');
        }).catch(function () {
            tombol.disabled = false;
            tombol.textContent = 'Berhasil';
            tampilkanPesan('Tidak dapat menghubungi server.');
        });
    });

    // Draft QRIS Default masih dipantau: menyimpan transaksi baru bisa
    // berakhir dua nota (QR lama ikut lunas) dan stok terpotong dua kali.
    // Kasir harus menyetujuinya secara eksplisit.
    function konfirmasiTransaksiSaatDraftQris() {
        if (!draftQrisAktif) {
            return true;
        }

        const nominal = jumlahDraftAktif !== null ? rupiah(jumlahDraftAktif) : '(nominal tidak diketahui)';

        return window.confirm('Ada QRIS menunggu pembayaran ' + nominal + '. Buat transaksi baru? QR lama tetap dipantau.');
    }

    /* ---------- Submit form (Tunai) ---------- */

    document.getElementById('form-transaksi').addEventListener('submit', function (event) {
        event.preventDefault();

        // Guard in-flight: Enter ganda (implicit submission) tidak boleh
        // mengirim POST dobel dan memotong stok dua kali.
        if (sedangKirim || btnSimpan.disabled) {
            return;
        }

        if (keranjang.length === 0) {
            tampilkanPesan('Keranjang masih kosong.');
            return;
        }

        if (popupTerbuka) {
            return;
        }

        const nilaiTotal = grandTotal();
        const bayar = parseInt(elBayarHidden.value, 10) || 0;

        if (metodeTunai() && bayar < nilaiTotal) {
            tampilkanPesan('Uang pembayaran kurang ' + rupiah(nilaiTotal - bayar) + '.');
            return;
        }

        // Draft QRIS lama masih dipantau. Menyimpan transaksi baru sekarang
        // berarti pembeli bisa membayar QR lama juga: nota kedua + stok
        // terpotong lagi. Wajib konfirmasi tegas. Jalur QRIS dikecualikan di
        // sini karena popup-nya tidak langsung menyimpan; konfirmasi ada di
        // tombol Berhasil (custom) dan popup hanya menampilkan draft (default).
        const metodeQris = !!metodeAktif && metodeAktif.tipe === 'qris';

        if (draftQrisAktif && !metodeQris && !konfirmasiTransaksiSaatDraftQris()) {
            return;
        }

        // QRIS Default: minta draft ke gateway lalu tampilkan QR + polling.
        if (metodeAktif && metodeAktif.tipe === 'qris' && metodeAktif.is_default) {
            mulaiQrisDefault();
            return;
        }

        // QRIS custom / metode lain bertipe qris: popup gambar + Batal/Berhasil.
        if (metodeAktif && metodeAktif.tipe === 'qris') {
            mulaiQrisCustom();
            return;
        }

        // Tunai / metode non-qris lain: langsung simpan.
        sedangKirim = true;
        btnSimpan.disabled = true;
        btnSimpan.textContent = 'Menyimpan...';

        kirimTransaksi(metodeAktif ? metodeAktif.kode : 'tunai').then(function (hasil) {
            sedangKirim = false;
            btnSimpan.textContent = 'Simpan';

            if (!hasil.ok || !hasil.data.success) {
                btnSimpan.disabled = keranjang.length === 0;
                tampilkanPesan((hasil.data && hasil.data.message) || 'Transaksi gagal disimpan.');
                return;
            }

            resetForm();
            tampilkanPesan('Transaksi ' + hasil.data.nomor_transaksi + ' tersimpan. Kembali ' + rupiah(hasil.data.kembali) + '.', 'sukses');
        }).catch(function () {
            sedangKirim = false;
            btnSimpan.disabled = keranjang.length === 0;
            btnSimpan.textContent = 'Simpan';
            tampilkanPesan('Tidak dapat menghubungi server.');
        });
    });

    pilihMetode(metodeAwal());
    gambarKeranjang();
    elCari.focus();
})();
</script>
@endpush
