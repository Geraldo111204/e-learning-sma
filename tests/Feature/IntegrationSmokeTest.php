<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassMember;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntegrationSmokeTest extends TestCase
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

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (['/', '/materials', '/teacher/materials', '/teacher/assignments', '/student/quizzes'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_halaman_admin_terbuka(): void
    {
        $admin = $this->user('admin@sekolah.test');

        foreach ([
            'admin.dashboard', 'admin.users.index', 'admin.academic-years.index', 'admin.classes.index',
            'admin.subjects.index', 'admin.teaching-assignments.index', 'profile.edit',
        ] as $name) {
            $this->actingAs($admin)->get(route($name))->assertOk();
        }

        foreach (['guru', 'siswa'] as $role) {
            $this->actingAs($admin)->get(route('admin.users.import', $role))->assertOk();
        }
    }

    public function test_halaman_guru_terbuka(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $quiz = Quiz::firstOrFail();
        $task = Assignment::firstOrFail();

        foreach ([
            route('guru.dashboard'), route('guru.classes.index'), route('teacher.materials.index'),
            route('teacher.assignments.index'), route('teacher.assignments.create'),
            route('teacher.assignments.show', $task), route('teacher.assignments.edit', $task),
            route('teacher.quizzes.index'), route('teacher.quizzes.create'), route('teacher.quizzes.edit', $quiz),
            route('teacher.quizzes.results', $quiz), route('teacher.weights.index'), route('teacher.recap.index'),
        ] as $url) {
            $this->actingAs($guru)->get($url)->assertOk();
        }
    }

    public function test_halaman_siswa_terbuka(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $task = Assignment::where('is_published', true)->orderBy('id')->firstOrFail();

        foreach ([
            route('siswa.dashboard'), route('siswa.classes.index'), route('materials.index'),
            route('student.assignments.index'), route('student.assignments.show', $task),
            route('student.quizzes.index'), route('student.grades.index'),
        ] as $url) {
            $this->actingAs($siswa)->get($url)->assertOk();
        }
    }

    public function test_role_tidak_boleh_menyeberang(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($siswa)->get(route('teacher.quizzes.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('teacher.materials.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('teacher.assignments.index'))->assertForbidden();
        $this->actingAs($guru)->get(route('materials.index'))->assertForbidden();
        $this->actingAs($guru)->get(route('student.quizzes.index'))->assertForbidden();
    }

    public function test_siswa_mengerjakan_ujian_dan_nilai_masuk(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $quiz = Quiz::firstOrFail();

        $this->actingAs($siswa)->post(route('student.quizzes.start', $quiz))
            ->assertRedirect(route('student.quizzes.take', $quiz));
        $this->actingAs($siswa)->get(route('student.quizzes.take', $quiz))->assertOk();

        $answers = [];
        foreach ($quiz->questions as $question) {
            $answers[$question->id] = $question->options()->where('is_correct', true)->value('id');
        }

        $this->actingAs($siswa)->post(route('student.quizzes.submit', $quiz), ['answers' => $answers])
            ->assertRedirect(route('student.quizzes.result', $quiz));

        $this->assertEquals(100.0, (float) QuizAttempt::firstOrFail()->score);
        $this->actingAs($siswa)->get(route('student.grades.index'))->assertOk();
    }

    public function test_siswa_mengumpulkan_tugas_lalu_guru_menilai(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $classIds = ClassMember::where('student_id', $siswa->id)->pluck('class_id');
        $taIds = TeachingAssignment::whereIn('class_id', $classIds)->pluck('id');
        $task = Assignment::where('is_published', true)
            ->whereIn('teaching_assignment_id', $taIds)
            ->whereDoesntHave('submissions')
            ->firstOrFail();

        $file = UploadedFile::fake()->create('jawaban.pdf', 100, 'application/pdf');

        $this->actingAs($siswa)->post(route('student.assignments.submit', $task), ['file' => $file, 'note' => 'ok'])
            ->assertRedirect(route('student.assignments.show', $task));

        $this->assertDatabaseHas('submissions', ['assignment_id' => $task->id, 'student_id' => $siswa->id]);

        $submission = Submission::where('assignment_id', $task->id)->firstOrFail();

        $this->actingAs($guru)->put(
            route('teacher.assignments.grade', [$task, $submission]),
            ['score' => 90, 'feedback' => 'Baik']
        )->assertRedirect();

        $this->assertEquals(90.0, (float) $submission->fresh()->score);
        $this->actingAs($guru)->get(route('teacher.recap.index'))->assertOk();
    }
}
