<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Pembungkus ZipArchive dengan enkripsi AES-256 per entri (WinZip AES).
 *
 * Passphrase WAJIB diberikan melalui konstruktor: kode pemulihan milik
 * warung. TIDAK ADA fallback ke config/fail-open — passphrase kosong
 * melempar RuntimeException sebelum berkas apa pun dibuat/diubah.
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

    private string $passphrase;

    public function __construct(string $passphrase)
    {
        if (trim($passphrase) === '') {
            throw new RuntimeException('Kode pemulihan tidak valid.');
        }

        $this->passphrase = $passphrase;
    }

    /**
     * Buka (buat/timpa) arsip baru di $path. Fail-fast bila passphrase kosong.
     */
    public function buat(string $path): static
    {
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

        foreach ($this->entri as $namaEntri) {
            if (! $this->zip->setEncryptionName($namaEntri, ZipArchive::EM_AES_256, $this->passphrase)) {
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
    public static function buka(string $path, string $passphrase): ZipArchive
    {
        $krypto = new static($passphrase);

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Sandi arsip tidak cocok');
        }

        $zip->setPassword($krypto->passphrase);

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
    public static function daftarEntri(string $path, string $passphrase): array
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
    public static function ambilIsi(string $path, string $namaEntri, string $passphrase): ?string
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
