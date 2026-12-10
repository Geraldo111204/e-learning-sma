<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PromotionCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        // Semester genap berjalan dan semua nilai lengkap.
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        TeachingAssignment::query()->update(['semester' => 2]);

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

    private function admin(): User
    {
        return User::where('email', 'admin@sekolah.test')->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => [
                Classroom::where('name', 'X-1')->value('id') => 'XI-1',
                Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
            ],
        ], $extra);
    }

    public function test_pratinjau_jumlah_penugasan_yang_disalin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.promotion.show'))
            ->assertOk()
            ->assertSee('6 penugasan guru akan disalin')
            ->assertSee('Salin penugasan guru ke tahun ajaran baru');
    }

    public function test_tanpa_opsi_penugasan_tidak_disalin_dan_tercatat(): void
    {
        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload())
            ->assertRedirect(route('admin.dashboard'));

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');

        $this->assertSame(0, TeachingAssignment::whereIn('class_id', $classIds)->count());

        $log = AuditLog::where('action', 'promotion.run')->firstOrFail();
        $this->assertStringContainsString('2027/2028', $log->description);
    }

    public function test_opsi_salin_penugasan_membuat_penugasan_semester_ganjil(): void
    {
        $guru = User::where('email', 'guru@sekolah.test')->firstOrFail();

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload(['copy_assignments' => 1]))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');
        $copied = TeachingAssignment::whereIn('class_id', $classIds)->get();

        $this->assertSame(6, $copied->count());
        $this->assertSame([1], $copied->pluck('semester')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([$guru->id], $copied->pluck('teacher_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame(6, GradingWeight::whereIn('teaching_assignment_id', $copied->pluck('id'))->count());

        $this->assertStringContainsString('penugasan guru disalin', AuditLog::where('action', 'promotion.run')->firstOrFail()->description);
    }

    public function test_guru_nonaktif_dilewati_saat_menyalin(): void
    {
        User::where('email', 'guru@sekolah.test')->update(['is_active' => false]);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload(['copy_assignments' => 1]))
            ->assertRedirect(route('admin.dashboard'));

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');

        $this->assertSame(0, TeachingAssignment::whereIn('class_id', $classIds)->count());
    }
}
