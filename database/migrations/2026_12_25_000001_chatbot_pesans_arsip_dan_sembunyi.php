<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_pesans', function (Blueprint $table) {
            $table->timestamp('disembunyikan_pada')->nullable()->after('dibuat_pada');
            $table->index(['warung_id', 'pengguna_id', 'disembunyikan_pada'], 'chatbot_pesans_riwayat_idx');
        });

        Schema::table('chatbot_pesans', function (Blueprint $table) {
            $table->dropForeign(['warung_id']);
            $table->dropForeign(['pengguna_id']);
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_pesans', function (Blueprint $table) {
            $table->dropIndex('chatbot_pesans_riwayat_idx');
            $table->dropColumn('disembunyikan_pada');
        });

        Schema::table('chatbot_pesans', function (Blueprint $table) {
            $table->foreign('warung_id')->references('id')->on('warungs')->cascadeOnDelete();
            $table->foreign('pengguna_id')->references('id')->on('penggunas')->cascadeOnDelete();
        });
    }
};
