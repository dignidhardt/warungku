<?php

namespace Tests\Feature;

use App\Models\AnggotaWarung;
use App\Models\Pengguna;
use App\Models\Warung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Undangan anggota warung lewat UID publik (login terpadu).
 *
 * Hanya ADMIN warung (dulu "pemilik") yang boleh mengundang. Undangan hanya
 * menambah baris pivot peran `kasir`; akun panel dibuat otomatis saat anggota
 * memilih warung dan perannya disinkronkan dari pivot.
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

    private function lekatkan(
        Pengguna $pengguna,
        Warung $warung,
        string $peran = AnggotaWarung::PERAN_ADMIN,
        string $status = AnggotaWarung::STATUS_AKTIF
    ): void {
        $pengguna->warungs()->attach($warung->getKey(), ['peran' => $peran, 'status' => $status]);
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

    // ---------- 1. Admin mengundang UID valid ----------

    public function test_admin_mengundang_uid_valid_membuat_pivot_kasir(): void
    {
        $admin = $this->buatPengguna(['nama' => 'Bu Siti']);
        $target = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung();

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $respons = $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons->assertRedirect(route('warungku.index'));

        $pivot = $this->pivot($target, $warung);
        $this->assertNotNull($pivot, 'Pivot anggota harus dibuat.');
        $this->assertSame(AnggotaWarung::PERAN_KASIR, $pivot->peran);
        $this->assertSame(AnggotaWarung::STATUS_PENDING, $pivot->status, 'Undangan baru harus PENDING sampai diterima.');

        $respons->assertSessionHas('success', function (string $pesan) use ($target): bool {
            return str_contains($pesan, $target->nama);
        });

        // Admin mengundang → target menerima notifikasi UNDANGAN.
        $this->assertDatabaseHas('notifikasis', [
            'pengguna_id' => $target->getKey(),
            'tipe' => 'UNDANGAN',
        ]);
    }

    // ---------- 2. Target melihat warung dengan badge perannya ----------

    public function test_target_melihat_warung_di_list_dengan_badge_kasir(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Diundang')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons = $this->actingAs($target, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertSee($warung->nama, false);
        $respons->assertSee('Kasir', false);
        // Tombol lama "Buka Panel" sudah dihapus; kartu = tombol pilih.
        $respons->assertDontSee('Buka Panel', false);
    }

    // ---------- 3. UID tak dikenal ----------

    public function test_uid_tidak_dikenal_ditolak_tanpa_pivot(): void
    {
        $admin = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $sebelum = DB::table('anggota_warung')->where('warung_id', $warung->getKey())->count();

        $respons = $this->actingAs($admin, 'pengguna')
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

    // ---------- 4. Target sudah anggota / admin mengundang diri sendiri ----------

    public function test_target_sudah_anggota_ditolak(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung();

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $respons = $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $anggota->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'sudah jadi anggota');
        });

        $this->assertSame(1, DB::table('anggota_warung')
            ->where('pengguna_id', $anggota->getKey())
            ->where('warung_id', $warung->getKey())
            ->count());
    }

    public function test_admin_mengundang_diri_sendiri_ditolak(): void
    {
        $admin = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $respons = $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $admin->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'sudah jadi anggota');
        });

        $this->assertSame(AnggotaWarung::PERAN_ADMIN, $this->pivot($admin, $warung)->peran);
    }

    // ---------- 5. Bukan admin → 403 ----------

    public function test_anggota_kasir_tidak_boleh_mengundang(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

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
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $uidKecil = '  '.strtolower($target->uid).' ';

        $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $uidKecil])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertNotNull($this->pivot($target, $warung), 'UID uppercase harus tetap cocok.');
    }

    // ---------- 7. Warung non-aktif ditolak ----------

    public function test_warung_nonaktif_menolak_undangan(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung(['aktif' => false]);
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $respons = $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Warung ini tidak aktif.');

        $this->assertNull($this->pivot($target, $warung));
    }

    // ---------- 8. Tampilan admin vs anggota ----------

    public function test_form_undang_dan_daftar_anggota_pindah_ke_konfigurasi(): void
    {
        $admin = $this->buatPengguna(['nama' => 'Admin Tampil']);
        $anggota = $this->buatPengguna(['nama' => 'Anggota Tampil']);
        $warung = $this->buatWarung(['nama' => $this->namaWarungUnik('Warung Tampil')]);

        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        // Laman index TIDAK lagi memuat daftar anggota maupun form undang.
        $index = $this->actingAs($admin, 'pengguna')->get('/warungku');
        $index->assertOk();
        $index->assertDontSee('Undang Anggota', false);
        $index->assertDontSee('name="uid"', false);
        $index->assertDontSee('Anggota Tampil', false);

        // Keduanya pindah ke laman Konfigurasi Warung.
        $config = $this->actingAs($admin, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung));

        $config->assertOk();
        $config->assertSee('Undang Anggota', false);
        $config->assertSee('name="uid"', false);
        // Baris admin & anggota lain sama-sama terdaftar di Konfigurasi.
        $config->assertSee('Admin Tampil', false);
        $config->assertSee('Anggota Tampil', false);
    }

    public function test_item_anggota_tidak_menampilkan_form_undang(): void
    {
        $admin = $this->buatPengguna();
        $anggota = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($anggota, $warung, AnggotaWarung::PERAN_KASIR);

        $respons = $this->actingAs($anggota, 'pengguna')->get('/warungku');

        $respons->assertOk();
        $respons->assertDontSee('Undang Anggota', false);
        $respons->assertDontSee('name="uid"', false);

        // Anggota (kasir) tidak boleh membuka Konfigurasi Warung sama sekali.
        $this->actingAs($anggota, 'pengguna')
            ->get(route('warungku.konfigurasi', $warung))
            ->assertForbidden();
    }

    // ---------- 9. Undangan PENDING tidak dianggap akses ----------

    public function test_undangan_pending_tidak_memberi_akses_warung(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($target, $warung, AnggotaWarung::PERAN_KASIR, AnggotaWarung::STATUS_PENDING);

        $this->assertFalse($target->aksesWarung((int) $warung->getKey()));
        $this->assertTrue($admin->aksesWarung((int) $warung->getKey()));
    }

    public function test_admin_mengundang_ulang_saat_pending_memberi_pesan_menunggu(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);

        $this->actingAs($admin, 'pengguna')
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons = $this->actingAs($admin, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undang', $warung), ['uid' => $target->uid]);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', function (string $pesan): bool {
            return str_contains($pesan, 'masih menunggu jawaban');
        });
    }

    // ---------- 10. Terima undangan: PENDING → AKTIF + notif admin ----------

    public function test_terima_undangan_mengaktifkan_dan_menotifikasi_admin(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($target, $warung, AnggotaWarung::PERAN_KASIR, AnggotaWarung::STATUS_PENDING);

        $respons = $this->actingAs($target, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undangan.terima', $warung));

        $respons->assertRedirect(route('warungku.index'));

        $pivot = $this->pivot($target, $warung);
        $this->assertNotNull($pivot);
        $this->assertSame(AnggotaWarung::STATUS_AKTIF, $pivot->status);
        $this->assertTrue($target->aksesWarung((int) $warung->getKey()));

        $this->assertDatabaseHas('notifikasis', [
            'pengguna_id' => $admin->getKey(),
            'tipe' => 'UNDANGAN_DITERIMA',
        ]);
    }

    public function test_terima_tanpa_undangan_pending_ditolak(): void
    {
        $pengguna = $this->buatPengguna();
        $warung = $this->buatWarung();

        $respons = $this->actingAs($pengguna, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undangan.terima', $warung));

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Tidak ada undangan menunggu.');
    }

    // ---------- 11. Tolak undangan: baris hilang + notif admin ----------

    public function test_tolak_undangan_menghapus_baris_dan_menotifikasi_admin(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna(['nama' => 'Pak Budi']);
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($target, $warung, AnggotaWarung::PERAN_KASIR, AnggotaWarung::STATUS_PENDING);

        $respons = $this->actingAs($target, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.undangan.tolak', $warung));

        $respons->assertRedirect(route('warungku.index'));

        $this->assertNull($this->pivot($target, $warung), 'Baris pivot harus terhapus saat ditolak.');

        $this->assertDatabaseHas('notifikasis', [
            'pengguna_id' => $admin->getKey(),
            'tipe' => 'UNDANGAN_DITOLAK',
        ]);
    }

    // ---------- 12. pilih() menolak baris PENDING ----------

    public function test_pilih_warung_saat_pending_ditolak_dengan_pesan_surat(): void
    {
        $admin = $this->buatPengguna();
        $target = $this->buatPengguna();
        $warung = $this->buatWarung();
        $this->lekatkan($admin, $warung, AnggotaWarung::PERAN_ADMIN);
        $this->lekatkan($target, $warung, AnggotaWarung::PERAN_KASIR, AnggotaWarung::STATUS_PENDING);

        $respons = $this->actingAs($target, 'pengguna')
            ->from(route('warungku.index'))
            ->post(route('warungku.pilih', $warung), ['password' => 'rahasia123']);

        $respons->assertRedirect(route('warungku.index'));
        $respons->assertSessionHas('error', 'Terima undangan ini dulu lewat tombol Surat.');
    }

    // ---------- 13. Tandai dibaca mengosongkan badge ----------

    public function test_tandai_notifikasi_dibaca_mengisi_dibaca_at(): void
    {
        $pengguna = $this->buatPengguna();

        \App\Models\Notifikasi::kirim((int) $pengguna->getKey(), 'UNDANGAN', 'Judul uji', 'Isi uji');

        $this->assertSame(1, \App\Models\Notifikasi::query()
            ->where('pengguna_id', $pengguna->getKey())
            ->belumDibaca()
            ->count());

        $this->actingAs($pengguna, 'pengguna')
            ->post(route('notifikasi.tandai-dibaca'))
            ->assertRedirect();

        $this->assertSame(0, \App\Models\Notifikasi::query()
            ->where('pengguna_id', $pengguna->getKey())
            ->belumDibaca()
            ->count());

        $this->assertDatabaseMissing('notifikasis', [
            'pengguna_id' => $pengguna->getKey(),
            'dibaca_at' => null,
        ]);
    }
}
