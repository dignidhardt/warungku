<?php

namespace Tests\Feature;

use App\Models\Stok;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test halaman kasir.
 *
 * Fokusnya: halaman ini punya blok JavaScript besar, dan Blade punya
 * kebiasaan yang rapi sekali untuk menjebak: dia mem-proses directive
 * (`@json`, `@if`, ...) yang PENAMPILANNYA cuma ada di dalam komentar atau
 * di dalam string. Awalnya daftar produk dirakit langsung di view dengan
 * `@json($produk->map(fn ($p) => [...]))` — Blade mengurai `=>` dan `[` sebagai
 * directive-nya sendiri, hasilnya "Unclosed '['" dan halaman 500.
 *
 * Test di bawah mengunci supaya view ini (dan view lain) tetap bisa
 * dirender tanpa error Blade.
 */
class TransaksiHalamanTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_kasir_bisa_dirender(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $html = $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertSee('Keranjang')
            ->assertSee('qty-naik')
            ->assertSee('qty-turun')
            ->assertSee('popup-kasir')
            ->getContent();

        $this->assertStringNotContainsString(' data-rupiah data-rupiah-asli', $html);

        // Label di atas input Pilih Produk & Jumlah tidak tampil lagi
        // (hanya untuk screen reader). Kata "Pilih Produk" sendiri tetap
        // ada sebagai placeholder; yang dikunci adalah label visualnya.
        $this->assertStringContainsString('<label for="cari-produk" class="label-sr">Pilih Produk</label>', $html);
        $this->assertStringContainsString('<label for="qty-produk" class="label-sr">Jumlah</label>', $html);
        $this->assertStringNotContainsString('<label for="cari-produk">Pilih Produk</label>', $html);
        $this->assertStringNotContainsString('<label for="qty-produk">Jumlah</label>', $html);

        // Kasir tidak memakai tab judul laman (keputusan pemilik 29 Des
        // 2026): kartu Pilih Produk rata biasa, tanpa elemen tab.
        $this->assertStringNotContainsString('class="tab-judul-laman"', $html);
        $this->assertStringNotContainsString('kartu-bertabs', $html);
    }

    public function test_halaman_kasir_rusak_jika_produk_kosong(): void
    {
        // Kasus yang pernah jadi bug: tidak ada produk, view harus tetap
        // bisa dirender (JSON kosong, bukan error).
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertDontSee('Belum ada produk yang stoknya tersedia');
    }

    public function test_halaman_kasir_dua_kolom_dengan_keranjang_di_kanan(): void
    {
        // Sejak S2: kolom kiri = Pilih Produk + Transaksi (grand total, metode
        // bayar, uang diterima, kembalian), kolom kanan = Keranjang (daftar
        // barang + diskon per item + subtotal). Tutup Buku pindah ke lamannya
        // sendiri, jadi kartu kecil "Seharusnya Ada" tidak lagi di sini.
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $html = $this->actingAs($kasir)->get(route('transaksi.index'))->assertOk()->getContent();

        $this->assertStringContainsString('kasir-grid', $html);
        $this->assertStringContainsString('kasir-kiri', $html);
        $this->assertStringContainsString('kasir-kanan', $html);

        // Tombol gerbang Tutup Buku ada di header, mengarah ke lamannya.
        $this->assertStringContainsString('Tutup Buku', $html);
        $this->assertStringContainsString(route('keuangan.tutup-buku'), $html);

        // Kartu tutup buku lama dan rumusnya sudah tidak ada di laman kasir.
        $this->assertStringNotContainsString('Seharusnya Ada', $html);
        $this->assertStringNotContainsString('Dari mana angkanya', $html);
        $this->assertStringNotContainsString('Riwayat Tutup Buku', $html);
        $this->assertStringNotContainsString('Penjualan tunai − retur', $html);

        $this->assertLessThan(
            strpos($html, '<aside class="kasir-kanan">'),
            strpos($html, '<div class="kasir-kiri">'),
            'Kolom kasir harus di kiri dan Keranjang di kanan.'
        );

        // Urutan di kolom kiri: "Pilih Produk" sebelum "Transaksi".
        $posisiPilih = strpos($html, 'Pilih Produk');
        $posisiTransaksi = strpos($html, '>Transaksi<');

        $this->assertNotFalse($posisiPilih);
        $this->assertNotFalse($posisiTransaksi);
        $this->assertLessThan(
            $posisiTransaksi,
            $posisiPilih,
            'Card "Pilih Produk" harus di atas card "Transaksi".'
        );

        // Keranjang ada di kolom kanan, setelah kolom kiri di markup.
        $posisiKeranjang = strpos($html, '>Keranjang<');
        $this->assertNotFalse($posisiKeranjang);
        $this->assertLessThan(
            $posisiKeranjang,
            $posisiTransaksi,
            'Card "Keranjang" berada di kolom kanan, setelah "Transaksi".'
        );

        // Placeholder lama & tombol nominal harus hilang.
        $this->assertStringNotContainsString('Ketik nama produk atau scan barcode', $html);
        $this->assertStringNotContainsString('Pilih produk untuk melihat sisa stok', $html);
        $this->assertStringNotContainsString('data-uang', $html);
        $this->assertStringNotContainsString('Uang pas', $html);
        $this->assertStringNotContainsString('Pilih produk, masukkan jumlah, lalu simpan transaksi.', $html);
    }

    public function test_halaman_utama_tidak_memakai_wadah_lebar_tetap(): void
    {
        // Konten mengisi penuh ruang di samping sidebar, tanpa batas 1200px.
        $admin = User::factory()->admin()->create();

        $halaman = [
            'transaksi.index' => route('transaksi.index'),
            'transaksi.riwayat' => route('transaksi.riwayat'),
            'stok.index' => route('stok.index'),
            'keuangan.index' => route('keuangan.index'),
        ];

        foreach ($halaman as $nama => $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString(
                'lebar-tetap',
                $html,
                "Halaman $nama tidak boleh memakai wadah .lebar-tetap."
            );
        }
    }

    public function test_menu_ponsel_tertutup_secara_default(): void
    {
        // Di layar kecil sidebar jadi menu slide-in. Kalau tidak disembunyikan
        // secara default, ~70% isi halaman tertutup dan tidak bisa dibaca.
        $admin = User::factory()->admin()->create();

        $html = $this->actingAs($admin)->get(route('transaksi.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="menu-toggle"', $html);
        $this->assertStringContainsString('id="tirai-sidebar"', $html);

        // Tombol menu harus punya kontrol JS, bukan toggle kelas inline.
        $this->assertStringNotContainsString(
            "onclick=\"document.getElementById('sidebar').classList.toggle('tutup')\"",
            $html,
            'Tombol menu harus ditangani JavaScript, bukan atribut onclick inline.'
        );
    }

    public function test_daftar_produk_dikirim_sebagai_json_yang_valid(): void
    {
        Stok::create([
            'barcode' => 'JSON-1',
            'nama_produk' => 'Kopi Uji JSON',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'harga_beli' => 1000,
            'harga_jual' => 2500,
            'stok' => 10,
            'stok_minimal' => 5,
        ]);

        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $html = $this->actingAs($kasir)->get(route('transaksi.index'))->getContent();

        // JSON harus muncul sebagai array yang bisa di-parse JavaScript.
        $this->assertMatchesRegularExpression(
            '/const daftarProduk = \[\{"id":\d+/',
            $html,
            'Daftar produk harus dikirim sebagai JSON yang valid untuk JavaScript.'
        );

        // Dan isi JSON-nya harus benar-benar bisa di-decode.
        preg_match('/const daftarProduk = (\[.*?\]);/s', $html, $cocok);
        $this->assertNotEmpty($cocok, 'Blok JSON daftar produk tidak ditemukan.');

        $data = json_decode($cocok[1], true);
        $this->assertIsArray($data);
        $this->assertSame('Kopi Uji JSON', $data[0]['nama']);
        $this->assertSame(2500, $data[0]['harga']);
        $this->assertSame('pcs', $data[0]['satuan']);
    }

    public function test_produk_stok_nol_tidak_dikirim_ke_kasir(): void
    {
        // Produk stok 0 tidak boleh muncul di kasir: kasir tidak bisa
        // menjual barang yang tidak ada.
        Stok::create([
            'barcode' => 'HABIS-1',
            'nama_produk' => 'Produk Habis',
            'satuan' => 'pcs',
            'kategori' => 'Minuman',
            'harga_beli' => 1000,
            'harga_jual' => 2500,
            'stok' => 0,
            'stok_minimal' => 5,
        ]);

        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertDontSee('Produk Habis');
    }

    /**
     * Test ini yang paling penting: memaksa SEMUA view dirender. Kalau ada
     * view yang salah sintaks Blade-nya, test ini gagal dengan pesan yang
     * menyebut view yang bermasalah — bukan "halaman 500" tanpa penjelasan.
     */
    public function test_semua_view_dasar_bisa_dirender_tanpa_error_blade(): void
    {
        // Kelola user ter-scope panel warung aktif, jadi admin view-harness ini
        // ditempelkan ke sebuah warung supaya `users.index/create` merender
        // (tanpa warung panel: 403).
        $warung = \App\Models\Warung::create([
            'nama' => 'Warung Uji',
            'telepon' => '6281110000001',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
        $admin = User::factory()->admin()->create(['warung_id' => $warung->id]);

        $halaman = [
            'home' => route('home'),
            'transaksi.index' => route('transaksi.index'),
            'transaksi.riwayat' => route('transaksi.riwayat'),
            'stok.index' => route('stok.index'),
            'stok.create' => route('stok.create'),
            'keuangan.index' => route('keuangan.index'),
            'keuangan.laba-rugi' => route('keuangan.laba-rugi'),
            'keuangan.buku-kas' => route('keuangan.buku-kas'),
            'keuangan.pengeluaran' => route('keuangan.buku-kas', ['jenis' => 'pengeluaran']),
            'keuangan.pemasukan' => route('keuangan.buku-kas', ['jenis' => 'pemasukan']),
            'master.kategori-pengeluaran' => route('master.kategori-pengeluaran'),
            'master.kategori-pemasukan' => route('master.kategori-pemasukan'),
            'master.kategori' => route('master.kategori'),
            'master.supplier' => route('master.supplier'),
            'master.metode-bayar' => route('master.metode-bayar'),
            'master.satuan-jual' => route('master.satuan-jual'),
            'master.satuan-beli' => route('master.satuan-beli'),
        ];

        foreach ($halaman as $nama => $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk("Halaman $nama gagal dirender: ".$url);
        }
    }
}
