<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Pembungkus ZipArchive dengan enkripsi AES-256 per entri (WinZip AES).
 *
 * Passphrase dibaca dari `config('backup.passphrase')`
 * (`WARUNGKU_BACKUP_PASSPHRASE`) dan TIDAK PERNAH ada fallback ke arsip
 * tanpa enkripsi: passphrase kosong selalu gagal cepat
 * (RuntimeException) sebelum berkas apa pun dibuat/diubah.
 *
 * Penulisan: `buat()` membuka arsip baru, `tambahIsi()`/`tambahBerkas()`
 * menampung entri, lalu `kunci()` memanggil
 * `setEncryptionName($namaEntri, ZipArchive::EM_AES_256, $passphrase)`
 * untuk SETIAP entri sebelum `close()`.
 *
 * Pembacaan: `buka()` membuka arsip dengan `setPassword()` dan memverifikasi
 * bahwa entri pertama terbaca; sandi salah menghasilkan RuntimeException
 * bersih `Sandi arsip tidak cocok` tanpa membocorkan isi apa pun.
 */
class ArchiveCrypto
{
    private ?ZipArchive $zip = null;

    /**
     * @var list<string>
     */
    private array $entri = [];

    private ?string $passphrase;

    public function __construct(?string $passphrase = null)
    {
        $this->passphrase = $passphrase;
    }

    /**
     * Passphrase efektif: argumen konstruktor bila diberikan, selain itu config.
     * Kosong selalu melempar exception (fail-fast, tanpa fallback).
     */
    public function passphrase(): string
    {
        $passphrase = $this->passphrase ?? config('backup.passphrase');

        if (! is_string($passphrase) || $passphrase === '') {
            throw new RuntimeException('Sandi backup belum diatur — hubungi pemilik platform.');
        }

        return $passphrase;
    }

    /**
     * Buka (buat/timpa) arsip baru di $path. Fail-fast bila passphrase kosong.
     */
    public function buat(string $path): static
    {
        $this->passphrase();

        $this->zip = new ZipArchive();

        if ($this->zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuat.');
        }

        $this->entri = [];

        return $this;
    }

    public function tambahIsi(string $namaEntri, string $isi): static
    {
        $this->zipAktif();

        if (! $this->zip->addFromString($namaEntri, $isi)) {
            throw new RuntimeException('Arsip backup tidak dapat ditulis.');
        }

        $this->entri[] = $namaEntri;

        return $this;
    }

    public function tambahBerkas(string $namaEntri, string $pathFile): static
    {
        $this->zipAktif();

        if (! $this->zip->addFile($pathFile, $namaEntri)) {
            throw new RuntimeException('Arsip backup tidak dapat ditulis.');
        }

        $this->entri[] = $namaEntri;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function daftarEntriDitulis(): array
    {
        return $this->entri;
    }

    /**
     * Kunci setiap entri dengan WinZip AES-256 lalu tutup arsipnya.
     */
    public function kunci(): void
    {
        $this->zipAktif();
        $passphrase = $this->passphrase();

        foreach ($this->entri as $namaEntri) {
            if (! $this->zip->setEncryptionName($namaEntri, ZipArchive::EM_AES_256, $passphrase)) {
                $this->zip->close();
                $this->zip = null;
                throw new RuntimeException('Enkripsi arsip backup gagal.');
            }
        }

        if (! $this->zip->close()) {
            $this->zip = null;
            throw new RuntimeException('Arsip backup gagal ditutup.');
        }

        $this->zip = null;
    }

    /**
     * Buka arsip terenkripsi dan verifikasi sandinya dengan membaca entri
     * pertama. Mengembalikan ZipArchive yang SIAP dibaca pemanggil
     * (pemanggil wajib menutupnya). Sandi salah / arsip rusak melempar
     * RuntimeException `Sandi arsip tidak cocok; tidak ada isi yang bocor`.
     */
    public static function buka(string $path, ?string $passphrase = null): ZipArchive
    {
        $krypto = new static($passphrase);
        $sandi = $krypto->passphrase();

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Sandi arsip tidak cocok');
        }

        $zip->setPassword($sandi);

        if ($zip->numFiles < 1) {
            $zip->close();
            throw new RuntimeException('Sandi arsip tidak cocok');
        }

        if ($zip->getFromIndex(0) === false) {
            $zip->close();
            throw new RuntimeException('Sandi arsip tidak cocok');
        }

        return $zip;
    }

    /**
     * Daftar nama entri arsip (memverifikasi sandi lebih dulu).
     *
     * @return list<string>
     */
    public static function daftarEntri(string $path, ?string $passphrase = null): array
    {
        $zip = static::buka($path, $passphrase);
        $daftar = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $daftar[] = (string) $zip->getNameIndex($i);
        }

        $zip->close();

        return $daftar;
    }

    /**
     * Isi satu entri arsip, atau null bila entri tidak ada.
     */
    public static function ambilIsi(string $path, string $namaEntri, ?string $passphrase = null): ?string
    {
        $zip = static::buka($path, $passphrase);
        $isi = $zip->getFromName($namaEntri);
        $zip->close();

        return $isi === false ? null : $isi;
    }

    private function zipAktif(): void
    {
        if ($this->zip === null) {
            throw new RuntimeException('Arsip backup belum dibuka.');
        }
    }
}
