<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table) {
            // 1 = Ganjil, 2 = Genap. Hanya relevan untuk tahun ajaran yang aktif.
            $table->unsignedTinyInteger('active_semester')->default(1)->after('is_active');
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unsignedTinyInteger('semester')->default(1)->after('subject_id');
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropColumn('semester');
        });

        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropColumn('active_semester');
        });
    }
};