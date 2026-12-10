<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            // Kriteria Ketuntasan Minimal (0-100). Mapel yang sudah ada otomatis 75.
            $table->unsignedTinyInteger('kkm')->default(75)->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('kkm');
        });
    }
};
