<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\GradeCompleteness;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeCompletenessTest extends TestCase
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

    private function taSatu(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function laporan(TeachingAssignment $ta): array
    {
        return GradeCompleteness::forActive()->firstWhere('ta_id', (int) $ta->id);
    }

    private function jumlah(array $report, string $key): ?int
    {
        return collect($report['issues'])->pluck('count', 'key')->get($key);
    }

    /** Membuat semua penugasan lengkap: bobot 100, UTS dan UAS semua siswa, tugas ternilai. */
    private function lengkapiSemuaNilai(): void
    {
        foreach (TeachingAssignment::all() as $ta) {
            GradingWeight::updateOrCreate(
                ['teaching_assignment_id' => $ta->id],
                ['assignment_weight' => 25, 'quiz_weight' => 25, 'uts_weight' => 25, 'uas_weight' => 25]
            );

            foreach (ClassMember::where('class_id', $ta->class_id)->pluck('student_id') as $studentId) {
                ExamScore::updateOrCreate(
                    ['teaching_assignment_id' => $ta->id, 'student_id' => $studentId],
                    ['uts' => 80, 'uas' => 85]
                );
            }
        }

        Submission::whereNull('graded_at')->update(['score' => 80, 'graded_at' => now()]);
    }

    private function masukSemesterGenap(): void
    {
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        TeachingAssignment::query()->update(['semester' => 2]);
    }

    public function test_laporan_mendeteksi_bobot_dan_nilai_ujian_yang_kurang(): void
    {
        $ta = $this->taSatu();
        $report = $this->laporan($ta);

        $this->assertFalse($report['complete']);
        $this->assertSame(5, $this->jumlah($report, 'exams'));
        $this->assertNull($this->jumlah($report, 'weights'));

        // Penugasan kedua belum punya bobot sama sekali.
        $kedua = TeachingAssignment::orderBy('id')->skip(1)->firstOrFail();
        $this->assertNotNull($this->jumlah($this->laporan($kedua), 'weights'));
    }

    public function test_siswa_nonaktif_tidak_dihitung(): void
    {
        User::where('email', 'budi@sekolah.test')->update(['is_active' => false]);

        $this->assertSame(4, $this->jumlah($this->laporan($this->taSatu()), 'exams'));
    }

    public function test_essay_belum_dinilai_dan_attempt_kedaluwarsa_terdeteksi(): void
    {
        $quiz = Quiz::firstOrFail();

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(20),
            'score' => null,
        ]);
        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $this->user('budi@sekolah.test')->id,
            'started_at' => now()->subHours(3),
        ]);

        $report = $this->laporan($this->taSatu());

        $this->assertSame(1, $this->jumlah($report, 'essays'));
        $this->assertSame(1, $this->jumlah($report, 'expired'));
    }

    public function test_semua_lengkap_setelah_dilengkapi(): void
    {
        $this->lengkapiSemuaNilai();

        $summary = GradeCompleteness::summary(GradeCompleteness::forActive());

        $this->assertTrue($summary['ok']);
        $this->assertSame(100, $summary['percent']);
    }

    public function test_kenaikan_kelas_ditolak_lalu_berhasil_setelah_lengkap(): void
    {
        $this->masukSemesterGenap();
        $admin = $this->user('admin@sekolah.test');

        $payload = [
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => [
                Classroom::where('name', 'X-1')->value('id') => 'XI-1',
                Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
            ],
        ];

        // Halaman menyembunyikan form selama belum lengkap.
        $this->actingAs($admin)->get(route('admin.promotion.show'))
            ->assertOk()->assertSee('belum lengkap')->assertDontSee('name="confirm"', false);

        $this->actingAs($admin)->post(route('admin.promotion.store'), $payload)
            ->assertSessionHas('error');

        $this->assertSame(1, AcademicYear::count());
        $this->assertStringContainsString('Guru Contoh', session('error'));

        $this->lengkapiSemuaNilai();

        $this->actingAs($admin)->get(route('admin.promotion.show'))
            ->assertOk()->assertSee('name="confirm"', false);

        $this->actingAs($admin)->post(route('admin.promotion.store'), $payload)
            ->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('academic_years', ['name' => '2027/2028', 'is_active' => true]);
    }

    public function test_penutupan_semester_hanya_peringatan_tidak_memblokir(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->get(route('admin.semester.show'))
            ->assertOk()->assertSee('Kelengkapan Nilai')->assertSee('hanya peringatan');

        $this->actingAs($admin)->post(route('admin.semester.close'), ['confirm' => 1])
            ->assertSessionHas('success');

        $this->assertSame(2, (int) AcademicYear::where('is_active', true)->value('active_semester'));
    }

    public function test_admin_mengingatkan_guru_dan_tidak_dobel_dalam_12_jam(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Kelengkapan Nilai')->assertSee('Ingatkan semua guru');

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('success');

        $notice = Notice::where('recipient_id', $guru->id)->where('type', 'grade_reminder')->firstOrFail();
        $this->assertSame($admin->id, (int) $notice->sender_id);
        $this->assertStringContainsString('UTS', $notice->body);
        $this->assertSame('/guru', $notice->safe_link);

        // Kedua kali dalam 12 jam: ditolak.
        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.reminders.all'))
            ->assertSessionHas('error');
        $this->assertSame(1, Notice::where('type', 'grade_reminder')->count());

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Terakhir diingatkan')->assertSee('Sudah diingatkan');

        // Setelah 13 jam boleh lagi.
        $this->travel(13)->hours();
        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('success');
        $this->assertSame(2, Notice::where('type', 'grade_reminder')->count());
    }

    public function test_ingatkan_semua_guru_dan_guru_lengkap_tidak_diingatkan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($admin)->post(route('admin.reminders.all'))->assertSessionHas('success');
        $this->assertSame(1, Notice::where('recipient_id', $guru->id)->where('type', 'grade_reminder')->count());

        $this->lengkapiSemuaNilai();
        $this->travel(13)->hours();

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('error');
        $this->assertSame(1, Notice::where('type', 'grade_reminder')->count());
    }

    public function test_hanya_admin_yang_bisa_mengingatkan(): void
    {
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($guru)->post(route('admin.reminders.teacher', $guru))->assertForbidden();
        $this->actingAs($guru)->post(route('admin.reminders.all'))->assertForbidden();
    }

    public function test_dashboard_guru_menampilkan_banner_dan_checklist(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()->assertSee('Kelengkapan nilai kelasmu')->assertDontSee('Lengkapi nilai sebelum akhir semester');

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru));

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()
            ->assertSee('Lengkapi nilai sebelum akhir semester')
            ->assertSee('belum punya nilai UTS atau UAS');

        $notice = Notice::where('type', 'grade_reminder')->firstOrFail();
        $this->actingAs($guru)->post(route('notices.read', $notice))->assertRedirect();

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()->assertDontSee('Lengkapi nilai sebelum akhir semester');
    }
}
