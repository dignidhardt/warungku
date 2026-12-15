<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_pesans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')->constrained('warungs')->cascadeOnDelete();
            $table->foreignId('pengguna_id')->constrained('penggunas')->cascadeOnDelete();
            $table->string('peran', 16);
            $table->longText('isi');
            $table->timestamp('dibuat_pada');
            $table->index(['warung_id', 'pengguna_id', 'dibuat_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_pesans');
    }
};
