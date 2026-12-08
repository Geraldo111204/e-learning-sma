<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite tidak bisa menambah foreign key lewat ALTER TABLE (dipakai saat tes).
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('materials', function (Blueprint $table) {
            $table->foreign('teaching_assignment_id')
                ->references('id')->on('teaching_assignments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('materials', function (Blueprint $table) {
            $table->dropForeign(['teaching_assignment_id']);
        });
    }
};
