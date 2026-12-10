<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\Gradebook;
use App\Support\GradeCalculator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeReportTest extends TestCase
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

    /** Matematika X-1 milik guru contoh. Siswa Contoh punya nilai tugas 85, bobot 40/60/0/0. */
    private function ta(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function setKkm(int $kkm): void
    {
        Subject::where('id', $this->ta()->subject_id)->update(['kkm' => $kkm]);
    }

    private function baris(): array
    {
        return Gradebook::forAssignment($this->ta()->id)['rows']
            ->firstWhere('id', $this->user('siswa@sekolah.test')->id);
    }

    public function test_predikat_berdasarkan_kkm(): void
    {
        $this->assertSame('A', GradeCalculator::predicate(95.0, 75));
        $this->assertSame('B', GradeCalculator::predicate(85.0, 75));
        $this->assertSame('C', GradeCalculator::predicate(76.0, 75));
        $this->assertSame('D', GradeCalculator::predicate(74.99, 75));
        $this->assertNull(GradeCalculator::predicate(null, 75));
        $this->assertSame('D', GradeCalculator::predicate(85.0, 90));
        $this->assertSame('A', GradeCalculator::predicate(100.0, 100));
        $this->assertSame('A >= 91.67 | B >= 83.33 | C >= 75 | D < 75', GradeCalculator::legend(75));
    }

    public function test_kkm_bawaan_mapel_lama_adalah_75(): void
    {
        $this->assertSame(75, (int) Subject::where('code', 'MTK')->value('kkm'));
        $this->assertSame(75, Gradebook::forAssignment($this->ta()->id)['kkm']);
    }

    public function test_admin_mengatur_kkm_dengan_validasi(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $subject = Subject::where('code', 'MTK')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.subjects.index'))->assertOk()->assertSee('KKM');
        $this->actingAs($admin)->get(route('admin.subjects.edit', $subject))->assertOk()->assertSee('KKM (0 sampai 100)');

        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => 101])
            ->assertSessionHasErrors('kkm');
        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => ''])
            ->assertSessionHasErrors('kkm');

        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => 80])
            ->assertRedirect(route('admin.subjects.index'));
        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'kkm' => 80]);

        $this->actingAs($admin)->post(route('admin.subjects.store'), ['name' => 'Sejarah', 'code' => 'SEJ', 'kkm' => 70])
            ->assertRedirect(route('admin.subjects.index'));
        $this->assertDatabaseHas('subjects', ['code' => 'SEJ', 'kkm' => 70]);
    }

    public function test_nilai_di_bawah_kkm_ditandai(): void
    {
        $this->assertSame('B', $this->baris()['predicate']);
        $this->assertFalse($this->baris()['below_kkm']);

        $this->setKkm(90);

        $this->assertSame('D', $this->baris()['predicate']);
        $this->assertTrue($this->baris()['below_kkm']);
    }

    public function test_rekap_guru_dan_nilai_siswa_menampilkan_kkm_dan_predikat(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($guru)->get(route('teacher.recap.index', ['ta' => $this->ta()->id]))
            ->assertOk()->assertSee('KKM 75')->assertSee('Predikat')->assertSee('Ekspor CSV')->assertDontSee('Di bawah KKM');

        $this->actingAs($siswa)->get(route('student.grades.index'))
            ->assertOk()->assertSee('KKM 75')->assertSee('Predikat B')->assertDontSee('Di bawah KKM');

        $this->setKkm(90);

        $this->actingAs($guru)->get(route('teacher.recap.index', ['ta' => $this->ta()->id]))
            ->assertOk()->assertSee('Di bawah KKM')->assertSee('di bawah KKM (90)');

        $this->actingAs($siswa)->get(route('student.grades.index'))
            ->assertOk()->assertSee('Di bawah KKM')->assertSee('Predikat D');
    }

    public function test_ekspor_csv_rekap_nilai(): void
    {
        $guru = $this->user('guru@sekolah.test');

        $content = $this->actingAs($guru)->get(route('teacher.recap.export', $this->ta()->id))
            ->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Nilai akhir', $content);
        $this->assertStringContainsString('Siswa Contoh', $content);
        $this->assertStringContainsString('85,00;;;;85,00;B;75;Tuntas', $content);

        $this->setKkm(90);

        $content = $this->actingAs($guru)->get(route('teacher.recap.export', $this->ta()->id))->streamedContent();
        $this->assertStringContainsString(';D;90;', $content);
        $this->assertStringContainsString('Di bawah KKM', $content);
    }

    public function test_ekspor_mencegah_injeksi_rumus(): void
    {
        $this->user('budi@sekolah.test')->update(['name' => '=CMD()']);

        $content = $this->actingAs($this->user('guru@sekolah.test'))
            ->get(route('teacher.recap.export', $this->ta()->id))->streamedContent();

        $this->assertStringContainsString("'=CMD()", $content);
    }

    public function test_ekspor_dan_cetak_hanya_untuk_guru_pemilik(): void
    {
        $lain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);
        $id = $this->ta()->id;

        $this->actingAs($lain)->get(route('teacher.recap.export', $id))->assertForbidden();
        $this->actingAs($lain)->get(route('teacher.recap.print', $id))->assertForbidden();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('teacher.recap.export', $id))->assertForbidden();
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('teacher.recap.print', $id))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('teacher.recap.export', $id))->assertRedirect('/login');
    }

    public function test_halaman_cetak(): void
    {
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.recap.print', $this->ta()->id))
            ->assertOk()
            ->assertSee('Rekap Nilai Matematika - Kelas X-1')
            ->assertSee('Siswa Contoh')
            ->assertSee('KKM 75')
            ->assertSee('Predikat')
            ->assertSee('window.print', false)
            ->assertSee('Guru mata pelajaran');
    }
}
