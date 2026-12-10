<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            // online = jarak jauh (dari mana saja), offline = tatap muka (dalam radius sekolah)
            $table->string('mode', 7)->default('online');
            // Terisi saat guru membuka presensi untuk siswa; kosong = belum dibuka.
            $table->timestamp('opened_at')->nullable();
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            // guru = diisi guru, siswa = siswa presensi sendiri
            $table->string('source', 5)->default('guru');
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', fn (Blueprint $t) => $t->dropColumn(['source', 'checked_at', 'distance_m']));
        Schema::table('attendance_sessions', fn (Blueprint $t) => $t->dropColumn(['mode', 'opened_at']));
    }
};
