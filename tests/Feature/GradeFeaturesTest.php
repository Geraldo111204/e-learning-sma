<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\GradingWeight;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\GradeCalculator;
use App\Support\Gradebook;
use App\Support\QuizFinalizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeFeaturesTest extends TestCase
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

    private function guru(): User
    {
        return User::where('email', 'guru@sekolah.test')->firstOrFail();
    }

    private function siswa(): User
    {
        return User::where('email', 'siswa@sekolah.test')->firstOrFail();
    }

    private function taSatu(): TeachingAssignment
    {
        return TeachingAssignment::where('teacher_id', $this->guru()->id)->orderBy('id')->firstOrFail();
    }

    private function quizEssay(): array
    {
        $quiz = Quiz::create([
            'teaching_assignment_id' => $this->taSatu()->id,
            'title' => 'Quiz essay',
            'start_at' => now()->subDay(),
            'end_at' => now()->addDay(),
            'duration_minutes' => 30,
            'is_published' => true,
        ]);
        $question = $quiz->questions()->create(['question_text' => 'Jelaskan konsep ini.', 'type' => 'essay', 'sort_order' => 1]);

        return [$quiz, $question];
    }

    // B7

    public function test_bobot_total_harus_tepat_100_dan_flag_tersimpan(): void
    {
        $ta = $this->taSatu();
        $url = route('teacher.weights.update', $ta->id);

        $this->actingAs($this->guru())
            ->put($url, ['assignment_weight' => 20, 'quiz_weight' => 20, 'uts_weight' => 30, 'uas_weight' => 20])
            ->assertSessionHasErrors('weight');

        $this->actingAs($this->guru())
            ->put($url, ['assignment_weight' => 20, 'quiz_weight' => 20, 'uts_weight' => 30, 'uas_weight' => 30, 'count_missing_as_zero' => 1])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('grading_weights', [
            'teaching_assignment_id' => $ta->id,
            'uas_weight' => 30,
            'count_missing_as_zero' => 1,
        ]);
    }

    public function test_bobot_periode_arsip_tidak_bisa_diubah(): void
    {
        $ta = $this->taSatu();
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($this->guru())
            ->put(route('teacher.weights.update', $ta->id), ['assignment_weight' => 25, 'quiz_weight' => 25, 'uts_weight' => 25, 'uas_weight' => 25])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('grading_weights', ['teaching_assignment_id' => $ta->id, 'assignment_weight' => 40]);
    }

    // B8

    public function test_nilai_akhir_ditandai_belum_lengkap(): void
    {
        $bobot = GradeCalculator::DEFAULTS;

        $sebagian = GradeCalculator::summary(['assignment' => 80.0, 'quiz' => null, 'uts' => null, 'uas' => null], $bobot);
        $this->assertEquals(80.0, $sebagian['final']);
        $this->assertFalse($sebagian['complete']);

        $penuh = GradeCalculator::summary(['assignment' => 80.0, 'quiz' => 90.0, 'uts' => 70.0, 'uas' => 60.0], $bobot);
        $this->assertEquals(73.0, $penuh['final']);
        $this->assertTrue($penuh['complete']);

        $this->assertNull(GradeCalculator::finalScore(['assignment' => null, 'quiz' => null, 'uts' => null, 'uas' => null], $bobot));
    }

    public function test_tugas_dan_quiz_tidak_dikerjakan_dihitung_nol_bila_diaktifkan(): void
    {
        $ta = $this->taSatu();
        $budi = User::where('email', 'budi@sekolah.test')->firstOrFail();
        $siswa = $this->siswa();

        Assignment::create([
            'teaching_assignment_id' => $ta->id, 'title' => 'Tugas lewat', 'instructions' => 'x',
            'deadline_at' => now()->subDay(), 'is_published' => true,
        ]);
        Quiz::create([
            'teaching_assignment_id' => $ta->id, 'title' => 'Quiz tutup',
            'start_at' => now()->subDays(3), 'end_at' => now()->subDay(),
            'duration_minutes' => 30, 'is_published' => true,
        ]);

        $row = fn (User $u) => Gradebook::forAssignment($ta->id)['rows']->firstWhere('id', $u->id);

        // Tanpa opsi: yang tidak dikerjakan diabaikan.
        $this->assertNull($row($budi)['scores']['assignment']);
        $this->assertNull($row($budi)['scores']['quiz']);
        $this->assertEquals(85.0, $row($siswa)['scores']['assignment']);

        GradingWeight::where('teaching_assignment_id', $ta->id)->update(['count_missing_as_zero' => true]);

        $this->assertEquals(0.0, $row($budi)['scores']['assignment']);
        $this->assertEquals(0.0, $row($budi)['scores']['quiz']);
        $this->assertEquals(42.5, $row($siswa)['scores']['assignment']);
    }

    public function test_badge_belum_lengkap_tampil_di_rekap_dan_nilai_siswa(): void
    {
        $this->actingAs($this->siswa())->get(route('student.grades.index'))
            ->assertOk()->assertSee('Belum lengkap');

        $this->actingAs($this->guru())->get(route('teacher.recap.index'))
            ->assertOk()->assertSee('Belum lengkap');
    }

    // B6

    public function test_guru_bisa_menyimpan_saat_semua_essay_dikosongkan_siswa(): void
    {
        [$quiz] = $this->quizEssay();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $this->siswa()->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], []);

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), [])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('teacher.quizzes.results', $quiz));

        $this->assertEquals(0.0, (float) $attempt->fresh()->score);
    }

    public function test_essay_yang_dijawab_wajib_dinilai(): void
    {
        [$quiz, $question] = $this->quizEssay();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $this->siswa()->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], [$question->id => 'Jawaban saya']);

        $this->assertNull($attempt->fresh()->score);

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), [])
            ->assertSessionHasErrors('scores');

        $answerId = QuizAnswer::where('quiz_attempt_id', $attempt->id)->value('id');

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), ['scores' => [$answerId => 80]])
            ->assertSessionHasNoErrors();

        $this->assertEquals(80.0, (float) $attempt->fresh()->score);
    }

    // B9

    public function test_penugasan_ganda_ditolak_database(): void
    {
        $ta = TeachingAssignment::firstOrFail();

        $this->expectException(QueryException::class);

        TeachingAssignment::create([
            'teacher_id' => $ta->teacher_id,
            'class_id' => $ta->class_id,
            'subject_id' => $ta->subject_id,
            'semester' => $ta->semester,
        ]);
    }

    // B10

    public function test_quiz_periode_arsip_tidak_bisa_diubah_tapi_hasilnya_bisa_dilihat(): void
    {
        $quiz = Quiz::firstOrFail();
        $questionsBefore = $quiz->questions()->count();

        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        $guru = $this->guru();
        $hasil = route('teacher.quizzes.results', $quiz);

        $this->actingAs($guru)->get(route('teacher.quizzes.edit', $quiz))
            ->assertRedirect($hasil)->assertSessionHas('error');

        $this->actingAs($guru)->put(route('teacher.quizzes.update', $quiz), ['title' => 'Diubah'])
            ->assertRedirect($hasil)->assertSessionHas('error');

        $this->actingAs($guru)->delete(route('teacher.quizzes.destroy', $quiz))
            ->assertRedirect($hasil);

        $this->actingAs($guru)->post(route('teacher.quizzes.questions.store', $quiz), ['question_text' => 'Baru'])
            ->assertRedirect($hasil);

        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'title' => $quiz->title]);
        $this->assertSame($questionsBefore, $quiz->questions()->count());

        $this->actingAs($guru)->get($hasil)->assertOk();
    }

    // B11

    public function test_halaman_hasil_menghapus_draf_jawaban_di_browser(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = $this->siswa();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $siswa->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], []);

        $this->actingAs($siswa)->get(route('student.quizzes.result', $quiz))
            ->assertOk()
            ->assertSee('localStorage.removeItem', false);
    }
}
