<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\StudentWarning;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentWarningTest extends TestCase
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

    private function kelas(string $name = 'X-1'): Classroom
    {
        return Classroom::where('name', $name)->firstOrFail();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'class_id' => $this->kelas()->id,
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'category' => 'akademik',
            'level' => 2,
            'message' => 'Nilai menurun di tiga mapel.',
        ], $override);
    }

    private function buat(array $override = []): StudentWarning
    {
        return StudentWarning::create(array_merge([
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'class_id' => $this->kelas()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $this->user('admin@sekolah.test')->id,
            'category' => 'disiplin',
            'level' => 1,
            'message' => 'Sering terlambat masuk kelas.',
        ], $override));
    }

    public function test_admin_membuat_peringatan_dan_pemberitahuan_terkirim(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload())
            ->assertRedirect(route('admin.warnings.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('student_warnings', [
            'student_id' => $siswa->id,
            'class_id' => $this->kelas()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $admin->id,
            'category' => 'akademik',
            'level' => 2,
        ]);

        $notice = Notice::where('recipient_id', $siswa->id)->where('type', 'student_warning')->firstOrFail();
        $this->assertSame($admin->id, (int) $notice->sender_id);
        $this->assertSame('/student/warnings', $notice->safe_link);
        $this->assertStringContainsString('Nilai menurun', $notice->body);
    }

    public function test_validasi_dan_siswa_di_luar_kelas_ditolak(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['message' => '']))
            ->assertSessionHasErrors('message');
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['level' => 9]))
            ->assertSessionHasErrors('level');
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['category' => 'ngawur']))
            ->assertSessionHasErrors('category');

        // Siswa contoh ada di X-1, bukan di XI-1.
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['class_id' => $this->kelas('XI-1')->id]))
            ->assertSessionHas('error');

        $this->assertSame(0, StudentWarning::count());
    }

    public function test_siswa_nonaktif_tidak_bisa_diberi_peringatan(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['is_active' => false]);

        $this->actingAs($this->user('admin@sekolah.test'))
            ->post(route('admin.warnings.store'), $this->payload())
            ->assertSessionHas('error');

        $this->assertSame(0, StudentWarning::count());
    }

    public function test_hanya_admin_yang_boleh_mengelola(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $warning = $this->buat();

        $this->actingAs($guru)->get(route('admin.warnings.index'))->assertForbidden();
        $this->actingAs($guru)->post(route('admin.warnings.store'), $this->payload())->assertForbidden();
        $this->actingAs($siswa)->get(route('admin.warnings.create'))->assertForbidden();
        $this->actingAs($siswa)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($guru)->get(route('student.warnings.index'))->assertForbidden();

        $this->app['auth']->forgetGuards(); $this->get(route('admin.warnings.index'))->assertRedirect('/login');
    }

    public function test_siswa_melihat_di_dashboard_dan_mengonfirmasi(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload());
        $warning = StudentWarning::firstOrFail();

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertSee('Nilai menurun di tiga mapel.')->assertSee('Saya sudah membaca');

        $this->actingAs($siswa)->get(route('student.warnings.index'))
            ->assertOk()->assertSee('Nilai menurun di tiga mapel.');

        // Siswa lain tidak bisa mengonfirmasi peringatan orang lain.
        $this->actingAs($budi)->post(route('student.warnings.acknowledge', $warning))->assertNotFound();
        $this->assertNull($warning->fresh()->acknowledged_at);

        $this->actingAs($siswa)->post(route('student.warnings.acknowledge', $warning))
            ->assertSessionHas('success');

        $this->assertNotNull($warning->fresh()->acknowledged_at);
        $this->assertSame(0, Notice::where('recipient_id', $siswa->id)->where('type', 'student_warning')->whereNull('read_at')->count());

        $this->actingAs($budi)->get(route('siswa.dashboard'))
            ->assertOk()->assertDontSee('Nilai menurun di tiga mapel.');
    }

    public function test_pencabutan_wajib_alasan_dan_riwayat_tetap_ada(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $warning = $this->buat();

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), [])
            ->assertSessionHasErrors('reason');
        $this->assertNull($warning->fresh()->revoked_at);

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Sudah membaik.'])
            ->assertSessionHas('success');

        $fresh = $warning->fresh();
        $this->assertNotNull($fresh->revoked_at);
        $this->assertSame('Sudah membaik.', $fresh->revoke_reason);

        // Pencabutan kedua ditolak.
        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Lagi'])
            ->assertSessionHas('error');

        // Siswa dapat pemberitahuan pencabutan dan dashboard tidak lagi menampilkannya.
        $this->assertTrue(Notice::where('recipient_id', $siswa->id)->where('type', 'info')->where('title', 'Peringatan dicabut')->exists());
        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertDontSee('Sering terlambat masuk kelas.');
        $this->actingAs($siswa)->post(route('student.warnings.acknowledge', $warning))
            ->assertSessionHas('error');

        // Riwayat admin tetap menampilkannya, dan tidak ada route hapus.
        $this->actingAs($admin)->get(route('admin.warnings.student', $siswa))
            ->assertOk()->assertSee('Sering terlambat masuk kelas.')->assertSee('Dicabut')->assertSee('Sudah membaik.');
        $this->assertFalse(Route::has('admin.warnings.destroy'));
        $this->assertSame(1, StudentWarning::count());
    }

    public function test_filter_daftar_peringatan(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->buat(['category' => 'disiplin', 'level' => 1, 'message' => 'Pesan disiplin ringan']);
        $this->buat(['category' => 'akademik', 'level' => 3, 'message' => 'Pesan akademik berat']);

        $this->actingAs($admin)->get(route('admin.warnings.index'))
            ->assertOk()->assertSee('Pesan disiplin ringan')->assertSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['category' => 'disiplin']))
            ->assertOk()->assertSee('Pesan disiplin ringan')->assertDontSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['level' => 3]))
            ->assertOk()->assertSee('Pesan akademik berat')->assertDontSee('Pesan disiplin ringan');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['q' => 'Siswa Contoh', 'class_id' => $this->kelas()->id]))
            ->assertOk()->assertSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['q' => 'tidak-ada-nama-ini']))
            ->assertOk()->assertDontSee('Pesan akademik berat');
    }

    public function test_form_terisi_otomatis_dari_query_string(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->get(route('admin.warnings.create', [
            'student_id' => $siswa->id,
            'category' => 'absensi',
            'level' => 2,
            'message' => 'Kehadiran di bawah 75 persen.',
        ]))
            ->assertOk()
            ->assertSee('Kehadiran di bawah 75 persen.')
            ->assertSee($siswa->email)
            ->assertSee('Isi peringatan untuk kelas X-1');

        $this->actingAs($admin)->get(route('admin.warnings.create'))
            ->assertOk()->assertDontSee('Isi peringatan untuk kelas');
    }

    public function test_halaman_peringatan_terbuka_untuk_semua_role_terkait(): void
    {
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.warnings.index'))->assertOk();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('student.warnings.index'))
            ->assertOk()->assertSee('Tidak ada peringatan untukmu.');
    }
}
