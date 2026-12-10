<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\StudentWarning;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HardeningTest extends TestCase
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

    public function test_header_keamanan_terpasang(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_akun_nonaktif_dikeluarkan_di_halaman_tanpa_role(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['is_active' => false]);

        $this->actingAs($siswa)->get(route('notices.index'))->assertRedirect(route('login'));
        $this->actingAs($siswa)->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_sesi_dengan_password_lama_diputus(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        // actingAs dulu (membersihkan sesi), baru isi hash lama.
        $this->actingAs($siswa)
            ->withSession(['password_hash_web' => 'hash-lama'])
            ->get(route('siswa.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_ganti_password_wajib_tidak_memutus_sesi_sendiri(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa);

        $this->put(route('password.force.update'), [
            'current_password' => 'password',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('siswa.dashboard'));

        $this->get(route('siswa.dashboard'))->assertOk();
    }

    public function test_login_dibatasi_per_email(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.attempt'), ['email' => 'siswa@sekolah.test', 'password' => 'salah'])
                ->assertStatus(302);
        }

        $this->post(route('login.attempt'), ['email' => 'siswa@sekolah.test', 'password' => 'salah'])
            ->assertStatus(429);
    }

    public function test_admin_mengatur_password_lewat_form_edit_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->put(route('admin.users.update', $budi), [
            'name' => $budi->name,
            'email' => $budi->email,
            'role' => 'siswa',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue(AuditLog::where('action', 'user.reset_password')->where('subject_id', $budi->id)->exists());
        $this->assertTrue($budi->fresh()->must_change_password);
    }

    public function test_kelas_dengan_riwayat_peringatan_tidak_bisa_dihapus(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $yearId = AcademicYear::where('is_active', true)->value('id');

        $kelas = Classroom::create(['academic_year_id' => $yearId, 'grade_level' => 10, 'name' => 'X-9']);

        StudentWarning::create([
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'class_id' => $kelas->id,
            'academic_year_id' => $yearId,
            'issued_by' => $admin->id,
            'category' => 'disiplin',
            'level' => 1,
            'message' => 'Uji.',
        ]);

        $this->actingAs($admin)->delete(route('admin.classes.destroy', $kelas))->assertSessionHas('error');
        $this->assertDatabaseHas('classes', ['id' => $kelas->id]);
    }

    public function test_mengeluarkan_siswa_bukan_anggota_ditolak(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();
        $luar = User::create(['name' => 'Siswa Luar', 'email' => 'luar@sekolah.test', 'role' => 'siswa', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $luar->id]))
            ->assertSessionHas('error');
    }

    public function test_siswa_dengan_riwayat_absensi_tidak_bisa_dikeluarkan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $ta->id,
            'meeting_number' => 1,
            'meeting_date' => now()->toDateString(),
        ]);
        AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'H']);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $budi->id]))
            ->assertSessionHas('error');

        $this->assertTrue(ClassMember::where('class_id', $ta->class_id)->where('student_id', $budi->id)->exists());
    }

    public function test_kelas_arsip_tidak_bisa_diubah_anggotanya(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        AcademicYear::where('is_active', true)->update(['is_active' => false]);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $budi->id]))
            ->assertSessionHas('error');

        $this->assertTrue(ClassMember::where('class_id', $ta->class_id)->where('student_id', $budi->id)->exists());
    }

    public function test_backup_membuat_zip_berisi_berkas_privat_dan_merotasi(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi zip tidak aktif.');
        }

        $dir = storage_path('framework/testing/backup_' . uniqid());
        config(['backup.path' => $dir, 'backup.keep' => 2]);
        config(['filesystems.disks.local.root' => Storage::disk('local')->path('')]);

        Storage::disk('local')->put('materials/uji/halo.txt', 'isi');

        mkdir($dir, 0775, true);
        foreach (['20200101_000000', '20200102_000000', '20200103_000000'] as $stamp) {
            file_put_contents($dir . '/backup_' . $stamp . '.zip', 'x');
        }

        $this->artisan('backup:run')->assertSuccessful();

        $zips = glob($dir . '/backup_*.zip');
        $this->assertCount(2, $zips);

        sort($zips);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open(end($zips)) === true);
        $this->assertNotFalse($zip->locateName('files/materials/uji/halo.txt'));
        $this->assertNotFalse($zip->locateName('manifest.txt'));
        $zip->close();

        foreach (glob($dir . '/*') as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    public function test_backup_terdaftar_di_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('backup:run')
            ->assertSuccessful();
    }
}
