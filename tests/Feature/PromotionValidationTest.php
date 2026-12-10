<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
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

class PromotionValidationTest extends TestCase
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

    private function base(array $target): array
    {
        return [
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => $target,
        ];
    }

    public function test_kelas_tujuan_kosong_ditolak(): void
    {
        $payload = $this->base([Classroom::where('name', 'XI-1')->value('id') => 'XII-1']);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('target');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_nama_tujuan_bentrok_dengan_kelas_tingkat_lain_ditolak(): void
    {
        $payload = $this->base([
            Classroom::where('name', 'X-1')->value('id') => 'XI-1',
            Classroom::where('name', 'XI-1')->value('id') => 'X-1',
        ]);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('target');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_siswa_tinggal_kelas_harus_valid(): void
    {
        $payload = $this->base([
            Classroom::where('name', 'X-1')->value('id') => 'XI-1',
            Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
        ]) + ['repeat' => [999999]];

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('repeat.0');

        $this->assertSame(1, AcademicYear::count());
    }
}
