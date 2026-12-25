<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('pembelians', 'sumber')) {
            return;
        }

        Schema::table('pembelians', function (Blueprint $table) {
            $table->string('sumber', 20)->default('manual')->after('supplier');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('pembelians', 'sumber')) {
            return;
        }

        Schema::table('pembelians', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });
    }
};
