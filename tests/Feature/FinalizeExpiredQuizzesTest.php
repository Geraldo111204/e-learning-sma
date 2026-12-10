<?php

namespace Tests\Feature;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalizeExpiredQuizzesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_percobaan_kedaluwarsa_ditutup_otomatis_dan_yang_berjalan_dibiarkan(): void
    {
        $quiz = Quiz::firstOrFail();
        $lama = User::where('email', 'siswa@sekolah.test')->firstOrFail();
        $baru = User::where('email', 'budi@sekolah.test')->firstOrFail();

        $expired = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $lama->id, 'started_at' => now()->subHours(3)]);
        $running = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $baru->id, 'started_at' => now()->subMinutes(5)]);

        $this->artisan('quizzes:finalize-expired')->assertSuccessful();

        $expired->refresh();
        $this->assertNotNull($expired->submitted_at);
        $this->assertEquals(0.0, (float) $expired->score);
        $this->assertNull($running->fresh()->submitted_at);
    }

    public function test_menjalankan_command_dua_kali_aman(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = User::where('email', 'siswa@sekolah.test')->firstOrFail();
        QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $siswa->id, 'started_at' => now()->subHours(3)]);

        $this->artisan('quizzes:finalize-expired')->assertSuccessful();
        $this->artisan('quizzes:finalize-expired')->assertSuccessful();

        $this->assertSame(1, QuizAttempt::whereNotNull('submitted_at')->count());
        $this->assertSame(0, QuizAttempt::whereNull('submitted_at')->count());
        $this->assertSame(0, QuizAnswer::count());
    }

    public function test_command_terdaftar_di_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('quizzes:finalize-expired')
            ->assertSuccessful();
    }

    public function test_siswa_tidak_bisa_memulai_quiz_periode_arsip(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = User::where('email', 'siswa@sekolah.test')->firstOrFail();

        // Semester dimajukan: penugasan semester 1 menjadi arsip.
        \App\Models\AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($siswa)->post(route('student.quizzes.start', $quiz))
            ->assertSessionHasErrors('quiz');

        $this->assertSame(0, QuizAttempt::count());
    }
}
