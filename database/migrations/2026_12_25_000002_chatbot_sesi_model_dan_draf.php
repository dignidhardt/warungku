<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chatbot_sesies')) {
            Schema::create('chatbot_sesies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warung_id')->index('chatbot_sesies_warung_idx');
                $table->unsignedBigInteger('pengguna_id');
                $table->string('judul', 255)->default('');
                $table->timestamp('dibuat_pada')->nullable();
                $table->timestamp('diperbarui_pada')->nullable();
                $table->timestamp('disembunyikan_pada')->nullable();
                $table->index(['warung_id', 'pengguna_id', 'disembunyikan_pada', 'diperbarui_pada'], 'chatbot_sesies_riwayat_idx');
            });
        }

        if (Schema::hasTable('chatbot_pesans') && ! Schema::hasColumn('chatbot_pesans', 'sesi_id')) {
            Schema::table('chatbot_pesans', function (Blueprint $table) {
                $table->unsignedBigInteger('sesi_id')->nullable()->index('chatbot_pesans_sesi_idx');
            });
        }

        if (! Schema::hasTable('chatbot_drafs')) {
            Schema::create('chatbot_drafs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warung_id');
                $table->unsignedBigInteger('pengguna_id');
                $table->unsignedBigInteger('sesi_id');
                $table->string('tipe', 40);
                $table->json('payload')->nullable();
                $table->boolean('siap')->default(false);
                $table->timestamp('dibuat_pada')->nullable();
                $table->index(['warung_id', 'pengguna_id', 'sesi_id'], 'chatbot_drafs_sesi_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chatbot_drafs')) {
            Schema::dropIfExists('chatbot_drafs');
        }

        if (Schema::hasTable('chatbot_pesans') && Schema::hasColumn('chatbot_pesans', 'sesi_id')) {
            Schema::table('chatbot_pesans', function (Blueprint $table) {
                if (collect(Schema::getIndexes('chatbot_pesans'))->pluck('name')->contains('chatbot_pesans_sesi_idx')) {
                    $table->dropIndex('chatbot_pesans_sesi_idx');
                }
            });

            Schema::table('chatbot_pesans', function (Blueprint $table) {
                $table->dropColumn('sesi_id');
            });
        }

        if (Schema::hasTable('chatbot_sesies')) {
            Schema::dropIfExists('chatbot_sesies');
        }
    }
};
