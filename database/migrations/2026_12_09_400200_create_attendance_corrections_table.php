<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan audit: koreksi absensi pada sesi yang sudah ditutup. Tidak pernah dihapus.
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('attendance_records')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            // Kosong bila siswa sebelumnya tidak punya catatan di sesi itu.
            $table->string('old_status', 1)->nullable();
            $table->string('new_status', 1);
            $table->text('reason');
            // Persetujuan terjadi OFFLINE; admin hanya mencatatnya.
            $table->string('approved_by_name');
            $table->string('approval_reference');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
