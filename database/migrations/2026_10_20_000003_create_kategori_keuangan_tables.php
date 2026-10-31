<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori pengeluaran/pemasukan + tabel pemasukan.
 *
 * `jenis` di pengeluarans diganti flag `adalah_prive` pada kategorinya:
 * prive bukan jenis transaksi yang diketik ulang setiap kali, tapi sifat
 * kategori. Dengan begitu laporan cukup melihat kategorinya, dan admin
 * tidak bisa lagi salah memilih "operasional" untuk pengambilan pribadi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tabel induk dulu supaya foreign key di bawahnya valid.
        if (! Schema::hasTable('kategori_pengeluarans')) {
            Schema::create('kategori_pengeluarans', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 60)->unique();
                $table->boolean('adalah_prive')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('kategori_pemasukans')) {
            Schema::create('kategori_pemasukans', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 60)->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pemasukans')) {
            Schema::create('pemasukans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kategori_id')
                    ->nullable()
                    ->constrained('kategori_pemasukans')
                    ->nullOnDelete();
                // Salinan tampilan, pola yang sama dengan stok.kategori.
                $table->string('kategori', 60)->index();
                $table->date('tanggal')->index();
                $table->unsignedBigInteger('jumlah');
                $table->text('keterangan')->nullable();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamps();

                $table->index(['kategori_id', 'tanggal']);
            });
        }

        if (! Schema::hasColumn('pengeluarans', 'kategori_id')) {
            Schema::table('pengeluarans', function (Blueprint $table) {
                $table->foreignId('kategori_id')
                    ->nullable()
                    ->after('kategori')
                    ->constrained('kategori_pengeluarans')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasColumn('pengeluarans', 'jenis')) {
            // Index yang menyertakan kolom jenis harus dilepas dulu; sebagian
            // database menolak drop kolom selama masih dipakai index.
            try {
                Schema::table('pengeluarans', function (Blueprint $table) {
                    $table->dropIndex(['jenis', 'tanggal']);
                });
            } catch (\Throwable $e) {
                // Index mungkin sudah tidak ada (mis. hasil migrasi lama).
            }

            try {
                Schema::table('pengeluarans', function (Blueprint $table) {
                    $table->dropIndex(['jenis']);
                });
            } catch (\Throwable $e) {
                // Sama seperti di atas.
            }

            Schema::table('pengeluarans', function (Blueprint $table) {
                $table->dropColumn('jenis');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pengeluarans', 'jenis')) {
            Schema::table('pengeluarans', function (Blueprint $table) {
                $table->string('jenis', 20)->default('operasional')->index()->after('id');
            });
        }

        if (Schema::hasColumn('pengeluarans', 'kategori_id')) {
            Schema::table('pengeluarans', function (Blueprint $table) {
                $table->dropForeign(['kategori_id']);
                $table->dropColumn('kategori_id');
            });
        }

        Schema::dropIfExists('pemasukans');
        Schema::dropIfExists('kategori_pemasukans');
        Schema::dropIfExists('kategori_pengeluarans');
    }
};
