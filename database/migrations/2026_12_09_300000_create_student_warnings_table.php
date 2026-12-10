<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            // Snapshot kelas dan tahun ajaran saat peringatan dibuat.
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            // akademik | absensi | disiplin | lainnya
            $table->string('category', 20);
            // 1 ringan, 2 sedang, 3 berat
            $table->unsignedTinyInteger('level');
            $table->text('message');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'revoked_at']);
            $table->index(['academic_year_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_warnings');
    }
};
