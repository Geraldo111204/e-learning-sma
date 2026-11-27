<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_weights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teaching_assignment_id')
                ->unique()
                ->constrained('teaching_assignments')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('assignment_weight');
            $table->unsignedTinyInteger('quiz_weight');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_weights');
    }
};