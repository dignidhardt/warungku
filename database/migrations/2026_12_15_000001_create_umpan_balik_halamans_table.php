<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('umpan_balik_halamans')) {
            return;
        }

        Schema::create('umpan_balik_halamans', function (Blueprint $table) {
            $table->id();
            $table->string('halaman', 255);
            $table->string('suara', 16);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('umpan_balik_halamans');
    }
};
