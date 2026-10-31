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

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertSee('Keranjang');
    }

    public function test_halaman_kasir_rusak_jika_produk_kosong(): void
    {
        // Kasus yang pernah jadi bug: tidak ada produk, view harus tetap
        // bisa dirender (JSON kosong, bukan error).
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)
            ->get(route('transaksi.index'))
            ->assertOk()
            ->assertSee('Belum ada produk yang stoknya tersedia');
    }

    public function test_halaman_kasir_dua_kolom_dengan_tutup_buku_di_kanan(): void
    {
        // Kasir 70% di kiri (pilih produk + keranjang), Tutup Buku 30% di
        // kanan. Riwayat & filter tanggal tutup buku tidak ikut pindah.
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $html = $this->actingAs($kasir)->get(route('transaksi.index'))->assertOk()->getContent();

        $this->assertStringContainsString('kasir-grid', $html);
        $this->assertStringContainsString('kasir-kiri', $html);
        $this->assertStringContainsString('kasir-kanan', $html);
        $this->assertStringContainsString('Tutup Buku', $html);
        $this->assertStringContainsString('Seharusnya Ada', $html);
        $this->assertStringContainsString('Dari mana angkanya', $html);
        $this->assertStringNotContainsString('Riwayat Tutup Buku', $html);

        $this->assertLessThan(
            strpos($html, '<aside class="kasir-kanan">'),
            strpos($html, '<div class="kasir-kiri">'),
            'Kolom kasir harus di kiri dan Tutup Buku di kanan.'
        );

        $this->assertStringContainsString('align-items: stretch', $html);

        // Urutan di kolom kiri: "Pilih Produk" sebelum "Keranjang".
        $posisiPilih = strpos($html, 'Pilih Produk');
        $posisiKeranjang = strpos($html, '>Keranjang<');

        $this->assertNotFalse($posisiPilih);
        $this->assertNotFalse($posisiKeranjang);
        $this->assertLessThan(
            $posisiKeranjang,
            $posisiPilih,
            'Card "Pilih Produk" harus di atas card "Keranjang".'
        );

        // Placeholder lama & tombol nominal harus hilang.
        $this->assertStringNotContainsString('Ketik nama produk atau scan barcode', $html);
        $this->assertStringNotContainsString('Pilih produk untuk melihat sisa stok', $html);
        $this->assertStringNotContainsString('data-uang', $html);
        $this->assertStringNotContainsString('Uang pas', $html);
    }

    public function test_halaman_utama_tidak_memakai_wadah_lebar_tetap(): void
    {
        // Konten mengisi penuh ruang di samping sidebar, tanpa batas 1200px.
        $admin = User::factory()->admin()->create();

        $halaman = [
            'transaksi.index' => route('transaksi.index'),
            'transaksi.riwayat' => route('transaksi.riwayat'),
            'stok.index' => route('stok.index'),
            'laporan.index' => route('laporan.index'),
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
        $admin = User::factory()->admin()->create();

        $halaman = [
            'home' => route('home'),
            'transaksi.index' => route('transaksi.index'),
            'transaksi.riwayat' => route('transaksi.riwayat'),
            'stok.index' => route('stok.index'),
            'stok.create' => route('stok.create'),
            'laporan.index' => route('laporan.index'),
            'keuangan.index' => route('keuangan.index'),
            'keuangan.index (laba-rugi)' => route('keuangan.index', ['tab' => 'laba-rugi']),
            'keuangan.index (buku-kas)' => route('keuangan.index', ['tab' => 'buku-kas']),
            'keuangan.pengeluaran' => route('keuangan.pengeluaran'),
            'keuangan.pemasukan' => route('keuangan.pemasukan'),
            'master.kategori-pengeluaran' => route('master.kategori-pengeluaran'),
            'master.kategori-pemasukan' => route('master.kategori-pemasukan'),
            'master.satuan' => route('master.satuan'),
            'users.index' => route('users.index'),
            'users.create' => route('users.create'),
        ];

        foreach ($halaman as $nama => $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk("Halaman $nama gagal dirender: ".$url);
        }
    }
}
