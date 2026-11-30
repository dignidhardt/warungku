<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sesi S5 — undangan anggota warung lewat UID publik.
 *
 * Hanya PEMILIK warung yang boleh mengundang. Undangan hanya menambah baris
 * pivot `anggota` (akses ke daftar warung); akun panel (Admin/Kasir/Gudang)
 * tetap dibuat admin lewat menu Karyawan — itu bukan urusan undangan.
 *
 * Database test persisten antar-run: fixture memakai nomor/nama unik yang
 * dihitung saat test berjalan, dan jumlah absolut tidak pernah di-assert.
 */
class UndanganWarungTest extends TestCase
{
    use RefreshDatabase;

    // ---------- Helpers ----------

    private function teleponUnik(): string
    {
        do {
            $telepon = '62'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (
            DB::table('penggunas')->where('telepon', $telepon)->exists()
            || DB::table('warungs')->where('telepon', $telepon)->exists()
        );

        return $telepon;
    }

    private function namaWarungUnik(string $awalan = 'Warung Undang'): string
    {
        return $awalan.' '.bin2hex(random_bytes(4));
    }

    private function buatPengguna(array $atribut = []): Pengguna
    {
        return Pengguna::create(array_merge([
            'nama' => 'Pengguna Uji',
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'password' => 'rahasia123',
        ], $atribut));
    }

    private function buatWarung(array $atribut = []): Warung
    {
        return Warung::create(array_merge([
            'nama' => $this->namaWarungUnik(),
            'telepon' => $this->teleponUnik(),
            'email' => null,
            'email_terverifikasi' => false,
            'password' => 'rahasia123',
            'aktif' => true,
        ], $atribut));
    }

    private function lekatkan(Pengguna $pengguna, Warung $warung, string $peran = 'pemilik'): void
    {
        $pengguna->warungs()->attach($warung->getKey(), ['peran' => $peran]);
    }

    private function uidTidakAda(): string
    {
        do {
            $uid = strtoupper(bin2hex(random_bytes(4)));
        } while (Pengguna::query()->where('uid', $uid)->exists());

        return $uid;
    }

    private function pivot(Pengguna $pengguna, Warung $warung): ?object
    {
        return DB::table('anggota_warung')
            ->where('pengguna_id', $pengguna->getKey())
            ->where('warung_id', $warung->getKey())
            ->first();
    }

    // ---------- 1. Pemilik mengundang UID valid ----------

    public function test_pemilik_mengundang_uid_valid_membuat_pivot_anggota(): void
    {
        $pemilik = $this->buatPengguna(['nama' => 'Bu Siti']);
        $target = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung();

        $this->lekatkan($pemilik, $warung, 'pemilik');

        $respons = $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons->assertRedirect(route('warungku.index'));

        $pivot = $this->pivot($target, $warung);
        $this->assertNotNull($pivot, 'Pivot anggota harus dibuat.');
        $this->assertSame('anggota', $pivot->peran);

        // Pesan sukses menyebut nama target.
        $respons->assertSessionHas('success', function (string $pesan) use ($target): bool {
            return str_contains($pesan, $target->nama);
        });
    }

    // ---------- 2. Target melihat warung dengan lencana Anggota ----------

    public function test_target_melihat_warung_di_list_dengan_lencana_anggota(): void
    {
        $pemilik = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Diundang')]);

        $this->lekatkan($pemilik, $warung, 'pemilik');

        $this->actingAs($pemilik, 'pengguna')
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons = $this->actingAs($target, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee($warung->nama, false);
        $respons->assertSee('Anggota', false);
        $respons->assertSee('Buka Panel', false);
    }

    // ---------- 3. UID tak dikenal ----------

    public function test_uid_tidak_dikenal_ditolak_tanpa_pivot(): void
    {
        $pemilik = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($pemilik, $warung, 'pemilik');

        $sebelum = DB::table('anggota_warung')->where('warung_id', $warung->getKey())->count();

        $respons = $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $this->uidTidakAda()]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'UID tidak ditemukan.');
        });

        $this->assertSame(
            $sebelum,
            DB::table('anggota_warung')->where('warung_id', $warung->getKey())->count(),
            'Tidak boleh ada baris pivot baru saat UID tak dikenal.'
        );
    }

    // ---------- 4. Target sudah anggota / pemilik mengundang diri sendiri ----------

    public function test_target_sudah_anggota_ditolak(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung();

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $anggota->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'sudah jadi anggota');
        });

        // Tetap satu baris pivot (tak ada duplikat).
        $this->assertSame(1, DB::table('anggota_warung')
            ->where('pengguna_id', $anggota->getKey())
            ->where('warung_id', $warung->getKey())
            ->count());
    }

    public function test_pemilik_mengundang_diri_sendiri_ditolak(): void
    {
        $pemilik = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($pemilik, $warung, 'pemilik');

        $respons = $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $pemilik->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'sudah jadi anggota');
        });

        // Peran pemilik tidak berubah jadi anggota.
        $this->assertSame('pemilik', $this->pivot($pemilik, $warung)->peran);
    }

    // ---------- 5. Bukan pemilik → 403 ----------

    public function test_anggota_biasa_tidak_boleh_mengundang(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $this->actingAs($anggota, 'pengguna')
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid])
            ->assertForbidden();

        $this->assertNull($this->pivot($target, $warung));
    }

    public function test_bukan_anggota_sama_sekali_mengundang_ditolak_403(): void
    {
        $orang = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();

        $this->actingAs($orang, 'pengguna')
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid])
            ->assertForbidden();

        $this->assertNull($this->pivot($target, $warung));
    }

    // ---------- 6. Input huruf kecil + spasi dinormalisasi ----------

    public function test_uid_huruf_kecil_dan_spasi_tetap_cocok(): void
    {
        $pemilik = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($pemilik, $warung, 'pemilik');

        $uidKecil = '  '.strtolower($target->uid).' ';

        $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $uidKecil])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertNotNull($this->pivot($target, $warung), 'UID uppercase harus tetap cocok.');
    }

    // ---------- 7. Warung non-aktif ditolak ----------

    public function test_warung_nonaktif_menolak_undangan(): void
    {
        $pemilik = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung(['aktif' => false]);
        $this->lekatkan($pemilik, $warung, 'pemilik');

        $respons = $this->actingAs($pemilik, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Warung ini tidak aktif.');

        $this->assertNull($this->pivot($target, $warung));
    }

    // ---------- 8. Tampilan pemilik vs anggota ----------

    public function test_item_pemilik_menampilkan_form_undang_dan_daftar_anggota(): void
    {
        $pemilik = $this->buatPengguna(['nama' => 'Pemilik Tampil']);
        $anggota = $this->buatPengguna(['nama' => 'Anggota Tampil']);
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Tampil')]);

        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($pemilik, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee('Undang Anggota', false);
        $respons->assertSee('name="uid"', false);
        // Daftar anggota memuat nama pemilik & anggota beserta perannya.
        $respons->assertSee('Pemilik Tampil', false);
        $respons->assertSee('Anggota Tampil', false);
    }

    public function test_item_anggota_tidak_menampilkan_form_undang(): void
    {
        $pemilik = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($pemilik, $warung, 'pemilik');
        $this->lekatkan($anggota, $warung, 'anggota');

        $respons = $this->actingAs($anggota, 'pengguna')->get('/warungku');

        $respons->assertOk();
        // Anggota hanya melihat warungnya, tanpa form/daftar anggota.
        $respons->assertDontSee('Undang Anggota', false);
        $respons->assertDontSee('name="uid"', false);
    }
}
