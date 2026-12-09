<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('type', 10)->default('pg')->after('question_text');
        });

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->unsignedBigInteger('quiz_option_id')->nullable()->change();
            $table->text('essay_text')->nullable();
            $table->decimal('essay_score', 5, 2)->nullable();
        });

        Schema::table('grading_weights', function (Blueprint $table) {
            $table->unsignedTinyInteger('uts_weight')->default(0);
            $table->unsignedTinyInteger('uas_weight')->default(0);
        });

        Schema::create('exam_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->decimal('uts', 5, 2)->nullable();
            $table->decimal('uas', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['teaching_assignment_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_scores');
        Schema::table('grading_weights', fn (Blueprint $table) => $table->dropColumn(['uts_weight', 'uas_weight']));
        Schema::table('quiz_answers', fn (Blueprint $table) => $table->dropColumn(['essay_text', 'essay_score']));
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
