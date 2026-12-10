<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\StudentWarning;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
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

    // P2.1 paksa ganti password

    public function test_akun_wajib_ganti_password_diarahkan_dan_bisa_logout(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa)->get(route('siswa.dashboard'))->assertRedirect(route('password.force'));
        $this->actingAs($siswa)->get(route('student.quizzes.index'))->assertRedirect(route('password.force'));
        $this->actingAs($siswa)->get(route('password.force'))->assertOk()->assertSee('Ganti password');

        $this->actingAs($siswa)->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_ganti_password_wajib_validasi_dan_membuka_akses(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'salah', 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'password', 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('siswa.dashboard'));

        $fresh = $siswa->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('baru12345', $fresh->password));

        $this->actingAs($fresh)->get(route('siswa.dashboard'))->assertOk();
        $this->actingAs($fresh)->get(route('password.force'))->assertRedirect(route('siswa.dashboard'));
    }

    public function test_akun_biasa_tidak_terpengaruh(): void
    {
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('guru.dashboard'))->assertOk();
    }

    public function test_pengguna_buatan_admin_dan_import_wajib_ganti_password(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Guru Baru', 'email' => 'baru@sekolah.test', 'role' => 'guru',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($this->user('baru@sekolah.test')->must_change_password);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'siswa'), [
            'rows' => "Siswa Impor, impor@sekolah.test\n", 'password' => 'rahasia123',
        ])->assertRedirect();

        $this->assertTrue($this->user('impor@sekolah.test')->must_change_password);
        $this->assertTrue(AuditLog::where('action', 'user.import')->exists());
    }

    // P2.2 pencarian, reset password, NIS/NIP

    public function test_reset_password_menampilkan_sekali_dan_tidak_masuk_log(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->post(route('admin.users.reset-password', $siswa))
            ->assertSessionHas('reset_password');

        $plain = session('reset_password')['password'];
        $this->assertSame(10, strlen($plain));

        $fresh = $siswa->fresh();
        $this->assertTrue(Hash::check($plain, $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertTrue($fresh->must_change_password);

        $log = AuditLog::where('action', 'user.reset_password')->firstOrFail();
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertStringNotContainsString($plain, json_encode($log->toArray()));

        $this->actingAs($fresh)->get(route('siswa.dashboard'))->assertRedirect(route('password.force'));
    }

    public function test_hanya_admin_yang_bisa_reset_password_dan_admin_tidak_bisa_direset(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($guru)->post(route('admin.users.reset-password', $siswa))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.reset-password', $admin))->assertNotFound();
    }

    public function test_pencarian_dan_filter_status_pengguna(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $this->user('budi@sekolah.test')->update(['identity_number' => '2026777']);
        $this->user('citra@sekolah.test')->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'budi']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => '2026777']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Dewi Anggraini');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'nonaktif']))
            ->assertOk()->assertSee('Citra Lestari')->assertDontSee('Budi Santoso');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'aktif']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');
    }

    public function test_nis_nip_unik_di_form_dan_import(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $this->user('budi@sekolah.test')->update(['identity_number' => 'NIS-1']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Ganda', 'email' => 'ganda@sekolah.test', 'role' => 'siswa', 'identity_number' => 'NIS-1',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('identity_number');

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Satu, satu@sekolah.test, 1980\nBu Dua, dua@sekolah.test; 1980\n", 'password' => 'rahasia123',
        ])->assertSessionHasErrors('rows');
        $this->assertDatabaseMissing('users', ['email' => 'satu@sekolah.test']);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Satu, satu@sekolah.test, 1980\nBu Dua, dua@sekolah.test\n", 'password' => 'rahasia123',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'satu@sekolah.test', 'identity_number' => '1980', 'role' => 'guru']);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Tiga, tiga@sekolah.test, NIS-1\n", 'password' => 'rahasia123',
        ])->assertSessionHasErrors('rows');
    }

    // P2.5 audit

    public function test_aktif_nonaktif_dan_tutup_semester_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->patch(route('admin.users.toggle', $budi))->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'user.toggle')->where('subject_id', $budi->id)->exists());

        $this->actingAs($admin)->post(route('admin.semester.close'), ['confirm' => 1])->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'semester.close')->exists());
    }

    public function test_pencabutan_peringatan_dan_koreksi_absensi_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        $warning = StudentWarning::create([
            'student_id' => $siswa->id, 'class_id' => $ta->class_id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $admin->id, 'category' => 'disiplin', 'level' => 1, 'message' => 'Terlambat.',
        ]);

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Sudah membaik.'])
            ->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'warning.revoke')->where('description', 'like', '%Sudah membaik.%')->exists());

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $ta->id, 'meeting_number' => 1, 'meeting_date' => now()->toDateString(),
            'closed_at' => now(), 'closed_by' => $guru->id,
        ]);
        AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'A', 'recorded_by' => $guru->id]);

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S', 'reason' => 'Surat dokter.',
            'approved_by_name' => 'Kepala Sekolah', 'approval_reference' => 'BA/1',
        ])->assertSessionHas('success');

        $this->assertTrue(AuditLog::where('action', 'attendance.correct')->where('description', 'like', '%BA/1%')->exists());
    }

    public function test_halaman_log_aktivitas_dan_filter(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('Belum ada catatan aktivitas');

        $this->actingAs($admin)->patch(route('admin.users.toggle', $budi));
        $this->actingAs($admin)->post(route('admin.users.reset-password', $budi));

        $this->actingAs($admin)->get(route('admin.audit.index'))
            ->assertOk()->assertSee('Aktif/nonaktif akun')->assertSee('Reset password')->assertSee('Admin Sekolah');

        $this->actingAs($admin)->get(route('admin.audit.index', ['action' => 'user.toggle']))
            ->assertOk()->assertSee('Menonaktifkan')->assertDontSee('Mereset password');

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('admin.audit.index'))->assertForbidden();
    }
}
