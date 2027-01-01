<?php

namespace Tests\Feature;

use App\Models\Stok;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\Warung;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function buatWarung(): Warung
    {
        return Warung::create([
            'nama' => 'Warung Dashboard',
            'telepon' => '6281110000099',
            'email' => null,
            'password' => 'rahasia123',
            'aktif' => true,
        ]);
    }

    private function buatUser(Warung $warung, string $peran = User::ROLE_ADMIN): User
    {
        return User::factory()->create(['role' => $peran, 'warung_id' => $warung->id]);
    }

    private function buatProduk(Warung $warung, string $nama = 'Kopi', int $stok = 20, int $stokMinimal = 2, int $hargaBeli = 2000, int $hargaJual = 3000): Stok
    {
        return Stok::create([
            'barcode' => 'DB-'.uniqid(),
            'nama_produk' => $nama,
            'kategori' => 'Minuman',
            'harga_beli' => $hargaBeli,
            'harga_jual' => $hargaJual,
            'stok' => $stok,
            'stok_minimal' => $stokMinimal,
            'warung_id' => $warung->id,
        ]);
    }

    private function jual(User $kasir, Stok $produk, int $qty, int $bayar = 100000): Transaksi
    {
        $this->actingAs($kasir)->postJson(route('transaksi.store'), [
            'keranjang' => json_encode([['id' => $produk->id, 'qty' => $qty]]),
            'bayar' => $bayar,
        ])->assertOk();

        return Transaksi::latest('id')->firstOrFail();
    }

    private function ambilJudulBaris(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $judul = [];

        foreach ($xpath->query("//article[contains(@class,'kartu-metrik')]/span[contains(@class,'tab-metrik')]") as $span) {
            $judul[] = trim(preg_replace('/[▲▼]/u', '', $span->textContent));
        }

        return $judul;
    }

    public function test_urutan_empat_judul_baris_benar_dan_tanpa_frasa_waktu(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        // Empat metrik kini di Ringkasan (/keuangan), terbuka semua tanpa
        // toggle; Beranda hanya sambutan.
        $html = $this->actingAs($admin)->get(route('keuangan.index'))->assertOk()->getContent();
        $judul = $this->ambilJudulBaris($html);

        $this->assertSame(['Omzet', 'Omzet Bersih', 'Laba Kotor', 'Laba Bersih'], $judul);
        $this->assertStringNotContainsString('kepala-dashboard', $html);
        $this->assertStringNotContainsString('>Transaksi<', $html);

        foreach ($judul as $teks) {
            $this->assertStringNotContainsString('Hari Ini', $teks);
            $this->assertStringNotContainsString('Bulan Ini', $teks);
        }
    }

    public function test_kartu_lama_dan_tombol_mulai_transaksi_tidak_ada(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();

        foreach ([
            'Jumlah Produk', 'Biaya Operasional', 'Nilai Persediaan',
            'Saran Pembelian', 'Perlu Perhatian', 'Terlaris Hari Ini',
            'Lihat riwayat lengkap', 'Tambah stok', 'Mulai Transaksi',
            'Kas yang seharusnya ada hari ini', 'Tutup buku terakhir',
        ] as $teks) {
            $this->assertStringNotContainsString($teks, $html, "Teks lama '{$teks}' masih ada di Beranda.");
        }
    }

    public function test_default_rentang_bersama_awal_sampai_akhir_bulan_berjalan(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        $dari = now()->startOfMonth()->toDateString();
        $sampai = now()->endOfMonth()->toDateString();

        $this->actingAs($admin)->get(route('keuangan.index'))
            ->assertOk()
            ->assertViewHas('dariInput', $dari)
            ->assertViewHas('sampaiInput', $sampai)
            ->assertViewHas('metrik', function (array $metrik) {
                if (count($metrik) !== 4) {
                    return false;
                }

                foreach ($metrik as $baris) {
                    if (! isset($baris['seri']) || count($baris['seri']) !== (int) now()->daysInMonth) {
                        return false;
                    }
                }

                return array_column($metrik, 'kunci') === ['omzet', 'omzet_bersih', 'laba_kotor', 'laba_bersih'];
            });
    }

    public function test_filter_bersama_mengubah_semua_metrik(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $produk = $this->buatProduk($warung);

        $bulanLalu = now()->subMonthNoOverflow()->startOfMonth();
        $trx = $this->jual($admin, $produk, 2);
        Transaksi::whereKey($trx->id)->update(['created_at' => $bulanLalu]);

        $respons = $this->actingAs($admin)->get(route('keuangan.index', [
            'dari' => $bulanLalu->toDateString(),
            'sampai' => $bulanLalu->copy()->endOfMonth()->toDateString(),
        ]))->assertOk();

        $respons->assertViewHas('metrik', function (array $metrik) {
            $nilai = array_column($metrik, 'nilai', 'kunci');

            return $nilai['omzet'] === 6000
                && $nilai['omzet_bersih'] === 6000
                && $nilai['laba_kotor'] === 2000
                && $nilai['laba_bersih'] === 2000;
        });
    }

    public function test_tanggal_invalid_jatuh_ke_default(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $produk = $this->buatProduk($warung);

        $this->jual($admin, $produk, 2);

        $this->actingAs($admin)->get(route('keuangan.index', ['dari' => '0000-13-45']))
            ->assertOk()
            ->assertViewHas('dariInput', now()->startOfMonth()->toDateString())
            ->assertViewHas('metrik', function (array $metrik) {
                return count($metrik) === 4
                    && $metrik[0]['kunci'] === 'omzet'
                    && $metrik[0]['nilai'] === 6000;
            });
    }

    public function test_filter_tunggal_berada_di_atas_tumpukan_tanpa_hidden_duplikat(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        // Ringkasan kini memuat filter bersama + empat metrik terbuka.
        $html = $this->actingAs($admin)->get(route('keuangan.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="baris-filter filter-rentang'));
        $this->assertStringContainsString('name="dari"', $html);
        $this->assertStringContainsString('name="sampai"', $html);
        $this->assertStringContainsString('name="rentang"', $html);
        $this->assertDoesNotMatchRegularExpression('/name="omzet_/', $html);
        $this->assertSame(0, substr_count($html, 'type="hidden" name="omzet_'));
        $this->assertStringNotContainsString('name="transaksi_', $html);

        $posFilter = strpos($html, 'class="baris-filter filter-rentang');
        $posOmzet = strpos($html, 'data-metrik="omzet"');
        $this->assertNotFalse($posFilter);
        $this->assertNotFalse($posOmzet);
        $this->assertLessThan($posOmzet, $posFilter);
        $this->assertStringNotContainsString('tumpukan-dashboard', $html);
        $this->assertStringNotContainsString('dasar-beranda', $html);

        // Beranda kini hanya sambutan terpusat: tanpa filter & tanpa metrik.
        $beranda = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('Selamat Datang', $beranda);
        $this->assertStringContainsString('sambutan-beranda', $beranda);
        $this->assertStringNotContainsString('filter-rentang', $beranda);
        $this->assertStringNotContainsString('tumpukan-dashboard', $beranda);
    }

    public function test_sidebar_kanan_stok_menipis_kondisional_dan_tanpa_lencana(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('>Stok Menipis<', $html);
        $this->assertStringContainsString('Tidak ada stok menipis.', $html);
        $this->assertSame(2, substr_count($html, 'class="pemisah-kanan"'));

        $this->buatProduk($warung, 'Kopi Kosong', 0, 2);
        $this->buatProduk($warung, 'Teh Menipis', 2, 2);
        $this->buatProduk($warung, 'Susu Aman', 20, 2);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('Stok Menipis', $html);
        $this->assertStringContainsString('Kopi Kosong', $html);
        $this->assertStringContainsString('Teh Menipis', $html);
        $this->assertStringNotContainsString('Susu Aman', $html);
        $this->assertStringContainsString('href="'.route('stok.index').'"', $html);

        preg_match('/<div class="judul-blok-kanan">Stok Menipis<\/div>(.*?)<div class="pemisah-kanan"/s', $html, $blok);
        $this->assertNotEmpty($blok);
        $this->assertStringNotContainsString('lencana', $blok[1]);
        $this->assertStringNotContainsString('Habis', $blok[1]);
    }

    public function test_terlaris_bulan_ini_selalu_ada_maks_lima_dan_tidak_masuk_bulan_lalu(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('Terlaris Bulan Ini', $html);
        $this->assertStringContainsString('Belum ada penjualan bulan ini.', $html);

        for ($i = 1; $i <= 6; $i++) {
            $produk = $this->buatProduk($warung, 'Produk '.$i, 200);
            $this->jual($admin, $produk, $i * 2);
        }

        $lalu = $this->buatProduk($warung, 'Produk Bulan Lalu', 200);
        $trx = $this->jual($admin, $lalu, 99, 1_000_000);
        Transaksi::whereKey($trx->id)->update(['created_at' => now()->subMonthNoOverflow()->startOfMonth()]);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        preg_match('/<div class="judul-blok-kanan">Terlaris Bulan Ini<\/div>(.*?)<div class="pemisah-kanan"/s', $html, $blok);
        $entri = $blok[1];

        $this->assertSame(5, substr_count($entri, 'class="entri-kanan"'));
        $this->assertStringContainsString('Produk 6', $entri);
        $this->assertStringNotContainsString('Produk 1<', $entri);
        $this->assertStringNotContainsString('Produk Bulan Lalu', $entri);
        $this->assertStringContainsString('>12<', $entri);
        $this->assertStringContainsString('href="'.route('transaksi.riwayat').'"', $entri);
    }

    public function test_terlaris_bulan_ini_diurutkan_dari_qty_terbesar(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $kopi = $this->buatProduk($warung, 'Kopi', 100);
        $teh = $this->buatProduk($warung, 'Teh', 100);

        $this->jual($admin, $kopi, 2);
        $this->jual($admin, $teh, 9);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        preg_match('/<div class="judul-blok-kanan">Terlaris Bulan Ini<\/div>(.*?)<div class="pemisah-kanan"/s', $html, $blok);

        $this->assertLessThan(strpos($blok[1], 'Kopi'), strpos($blok[1], 'Teh'));
        $this->assertLessThan(strpos($blok[1], '>2<'), strpos($blok[1], '>9<'));
    }

    public function test_transaksi_terakhir_maks_sepuluh_terbaru_dulu(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $produk = $this->buatProduk($warung, 'Kopi', 100);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('Transaksi Terakhir', $html);
        $this->assertStringContainsString('Belum ada transaksi.', $html);

        $nota = [];
        for ($i = 0; $i < 12; $i++) {
            $nota[] = $this->jual($admin, $produk, 1)->nomor_transaksi;
        }
        $terbaru = array_slice(array_reverse($nota), 0, 10);

        $html = $this->actingAs($admin)->get(route('home'))->assertOk()->getContent();
        preg_match('/<div class="judul-blok-kanan">Transaksi Terakhir<\/div>(.*?)<\/aside>/s', $html, $blok);
        $entri = $blok[1];

        $this->assertSame(10, substr_count($entri, 'class="entri-kanan"'));
        $this->assertStringContainsString('href="'.route('transaksi.riwayat').'"', $entri);
        $posisiSebelumnya = -1;
        foreach ($terbaru as $nomor) {
            $posisi = strpos($entri, $nomor);
            $this->assertNotFalse($posisi, "Nota {$nomor} harus tampil.");
            $this->assertGreaterThan($posisiSebelumnya, $posisi);
            $posisiSebelumnya = $posisi;
        }
        $this->assertStringNotContainsString($nota[0], $entri);
    }

    public function test_semua_peran_mendapat_empat_baris_dan_sidebar_kanan(): void
    {
        $warung = $this->buatWarung();
        $this->buatProduk($warung, 'Roti', 1, 2);

        foreach ([User::ROLE_ADMIN, User::ROLE_KASIR, User::ROLE_GUDANG] as $peran) {
            $user = $this->buatUser($warung, $peran);
            $html = $this->actingAs($user)->get(route('home'))->assertOk()->getContent();

            $this->assertStringContainsString('id="sidebar-kanan"', $html);
            $this->assertStringContainsString('Stok Menipis', $html);
            $this->assertStringContainsString('Roti', $html);

            if ($peran === User::ROLE_ADMIN) {
                // Empat metrik kini di Ringkasan (khusus admin).
                $ringkasan = $this->actingAs($user)->get(route('keuangan.index'))->assertOk()->getContent();
                $this->assertSame(
                    ['Omzet', 'Omzet Bersih', 'Laba Kotor', 'Laba Bersih'],
                    $this->ambilJudulBaris($ringkasan),
                    'Empat baris harus tampil untuk admin di Ringkasan.'
                );
            } else {
                // Kasir/gudang: Beranda hanya sambutan, tanpa metrik.
                $this->assertStringContainsString('Selamat Datang', $html);
                $this->assertStringNotContainsString('baris-dashboard', $html);
            }
        }
    }

    public function test_sidebar_kanan_mode_per_laman_dan_aman_saat_warung_null(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $this->buatProduk($warung, 'Susu Kedaluwarsa', 0, 2);
        $tanpaWarung = User::factory()->create(['role' => User::ROLE_ADMIN, 'warung_id' => null]);

        // Inventaris memakai mode inventaris: 2 blok angka, bukan daftar realtime.
        $html = $this->actingAs($admin)->get(route('stok.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="sidebar-kanan"', $html);
        $this->assertStringContainsString('sidebar-kanan-inventaris', $html);
        $this->assertStringContainsString('Stok Habis', $html);
        $this->assertStringContainsString('Stok Menipis', $html);
        preg_match('/<aside class="sidebar-kanan.*?<\/aside>/s', $html, $aside);
        $this->assertNotEmpty($aside);
        $this->assertStringNotContainsString('Susu Kedaluwarsa', $aside[0]);

        // Laman panel lain tetap mode realtime.
        $htmlRiwayat = $this->actingAs($admin)->get(route('transaksi.riwayat'))->assertOk()->getContent();
        $this->assertStringContainsString('sidebar-kanan-realtime', $htmlRiwayat);
        $this->assertStringContainsString('Susu Kedaluwarsa', $htmlRiwayat);

        $htmlNull = $this->actingAs($tanpaWarung)->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('id="sidebar-kanan"', $htmlNull);
        $this->assertStringNotContainsString('Susu Kedaluwarsa', $htmlNull);
    }

    public function test_perbandingan_hanya_dari_preset_dan_menghitung_pembanding(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $produk = $this->buatProduk($warung);

        // Hari ini: 2 kopi = Rp6.000. Kemarin (pembanding hari-ini): 1 kopi = Rp3.000.
        $trxHariIni = $this->jual($admin, $produk, 2);
        $trxKemarin = $this->jual($admin, $produk, 1);
        Transaksi::whereKey($trxKemarin->id)->update(['created_at' => now()->subDay()]);

        $respons = $this->actingAs($admin)->get(route('keuangan.index', ['rentang' => 'hari-ini']))->assertOk();
        $respons->assertViewHas('metrik', function (array $metrik) {
            $omzet = $metrik[0];
            if ($omzet['kunci'] !== 'omzet' || $omzet['nilai'] !== 6000) {
                return false;
            }

            return $omzet['banding'] !== null
                && $omzet['banding']['persen'] === 100.0
                && $omzet['banding']['selisih'] === 3000
                && $omzet['banding']['label'] === 'kemarin';
        });
        $html = $respons->getContent();
        $this->assertStringContainsString('banding naik', $html);
        $this->assertStringContainsString('100,0%', $html);

        // Tanpa preset: tidak ada baris perbandingan sama sekali.
        $htmlTanpa = $this->actingAs($admin)->get(route('keuangan.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('class="banding', $htmlTanpa);
        $this->actingAs($admin)->get(route('keuangan.index'))
            ->assertViewHas('metrik', fn (array $metrik) => $metrik[0]['banding'] === null);
    }

    public function test_perbandingan_pembanding_nol_tanpa_persen(): void
    {
        $warung = $this->buatWarung();
        $admin = $this->buatUser($warung, User::ROLE_ADMIN);
        $produk = $this->buatProduk($warung);

        // Hanya hari ini yang punya transaksi; kemarin kosong -> persen null.
        $this->jual($admin, $produk, 2);

        $this->actingAs($admin)->get(route('keuangan.index', ['rentang' => 'hari-ini']))
            ->assertOk()
            ->assertViewHas('metrik', function (array $metrik) {
                $banding = $metrik[0]['banding'];

                return $banding !== null
                    && $banding['persen'] === null
                    && $banding['selisih'] === 6000;
            });
    }
}
