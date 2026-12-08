<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();

            // FK ke teaching_assignments.id (tabel milik Aldo).
            // TODO: setelah tabelnya ada, tambahkan:
            // $table->foreign('teaching_assignment_id')->references('id')->on('teaching_assignments')->cascadeOnDelete();
            $table->unsignedBigInteger('teaching_assignment_id')->index();

            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('meeting_number');

            // Kolom tambahan (perlu disepakati tim)
            $table->string('material_type', 20)->default('file'); // file | video
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('file_size')->nullable();     // dalam KB
            $table->string('video_url')->nullable();

            $table->timestamps(); // created_at sesuai ERD
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};