<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cek penugasan ganda dulu supaya error-nya jelas, bukan pesan mentah dari database.
        $duplicates = DB::table('teaching_assignments')
            ->select('class_id', 'subject_id', 'semester', DB::raw('COUNT(*) as total'))
            ->groupBy('class_id', 'subject_id', 'semester')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $list = $duplicates
                ->map(fn ($d) => "kelas #{$d->class_id}, mapel #{$d->subject_id}, semester {$d->semester} ({$d->total} baris)")
                ->implode('; ');

            throw new RuntimeException(
                'Tidak bisa menambah unique index karena ada penugasan guru ganda: ' . $list . '. '
                . 'Bersihkan dulu lewat menu Penugasan Guru (hapus baris yang tidak dipakai, atau pindahkan data ke satu baris), lalu jalankan migrate lagi.'
            );
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unique(['class_id', 'subject_id', 'semester'], 'teaching_assignments_class_subject_semester_unique');
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropUnique('teaching_assignments_class_subject_semester_unique');
        });
    }
};
