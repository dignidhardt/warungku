<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks unik `warungs.email` (multi-tenant S3a).
 *
 * Sebelum ini email warung hanya kolom biasa: dua pendaftaran dengan email
 * Google yang sama bisa lolos pengecekan aplikasi (race) dan menghasilkan
 * baris kembar. Pencarian saat login Google (`LOWER(email) = ?`) lalu memilih
 * salah satu secara nondeterministik. Indeks unik menutup celah itu di
 * lapisan database.
 *
 * Email boleh NULL (warung tanpa email), dan MySQL/SQLite menganggap NULL
 * berbeda satu sama lain pada indeks unik, jadi baris tanpa email tetap
 * boleh berapa pun. Controller selalu menyimpan email lowercase, sehingga
 * indeks sederhana sudah cukup untuk keunikan lintas kapitalisasi.
 */
return new class extends Migration
{
    private const NAMA_INDEX = 'warungs_email_unique';

    public function up(): void
    {
        if (! Schema::hasTable('warungs') || $this->punyaIndex()) {
            return;
        }

        Schema::table('warungs', function (Blueprint $table) {
            $table->unique('email', self::NAMA_INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('warungs') || ! $this->punyaIndex()) {
            return;
        }

        Schema::table('warungs', function (Blueprint $table) {
            $table->dropUnique(self::NAMA_INDEX);
        });
    }

    private function punyaIndex(): bool
    {
        return collect(Schema::getIndexes('warungs'))
            ->contains(fn (array $index) => ($index['name'] ?? null) === self::NAMA_INDEX);
    }
};
