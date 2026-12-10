<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grading_weights', function (Blueprint $table) {
            // Bila aktif: tugas lewat batas tanpa pengumpulan dan quiz tertutup tanpa dikerjakan dihitung 0.
            $table->boolean('count_missing_as_zero')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('grading_weights', function (Blueprint $table) {
            $table->dropColumn('count_missing_as_zero');
        });
    }
};
