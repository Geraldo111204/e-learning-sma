<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassMember;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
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

    /** Penugasan pertama: Matematika X-1 milik guru contoh (semester 1, periode berjalan). */
    private function ta(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function siswaIds(): array
    {
        return ClassMember::where('class_id', $this->ta()->class_id)->pluck('student_id')->map(fn ($v) => (int) $v)->all();
    }

    private function sesi(bool $tutup, array $status = [], int $nomor = 1): AttendanceSession
    {
        $guru = $this->user('guru@sekolah.test');

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => $nomor,
            'meeting_date' => now()->toDateString(),
            'topic' => 'Pengantar',
            'closed_at' => $tutup ? now() : null,
            'closed_by' => $tutup ? $guru->id : null,
        ]);

        foreach ($this->siswaIds() as $id) {
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $id,
                'status' => $status[$id] ?? 'H',
                'recorded_by' => $guru->id,
            ]);
        }

        return $session;
    }

    public function test_guru_membuat_sesi_menyimpan_dan_menutup(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($guru)->post(route('teacher.attendance.store'), [
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => 1,
            'meeting_date' => now()->toDateString(),
            'topic' => 'Bab 1',
        ])->assertSessionHasNoErrors();

        $session = AttendanceSession::firstOrFail();

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertSee('Semua hadir')->assertSee('Simpan Presensi');

        // Belum disimpan: belum boleh ditutup.
        $this->actingAs($guru)->post(route('teacher.attendance.close', $session))->assertSessionHas('error');
        $this->assertNull($session->fresh()->closed_at);

        $status = array_fill_keys($this->siswaIds(), 'H');
        $status[$budi->id] = 'A';

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'meeting_date' => now()->toDateString(),
            'topic' => 'Bab 1 revisi',
            'status' => $status,
            'note' => [$budi->id => 'Tanpa kabar'],
        ])->assertSessionHas('success');

        $this->assertSame(5, AttendanceRecord::count());
        $this->assertDatabaseHas('attendance_records', ['student_id' => $budi->id, 'status' => 'A', 'note' => 'Tanpa kabar']);
        $this->assertSame('Bab 1 revisi', $session->fresh()->topic);

        $this->actingAs($guru)->post(route('teacher.attendance.close', $session))->assertSessionHas('success');
        $this->assertNotNull($session->fresh()->closed_at);
        $this->assertSame($guru->id, (int) $session->fresh()->closed_by);
    }

    public function test_nomor_pertemuan_harus_unik(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $payload = ['teaching_assignment_id' => $this->ta()->id, 'meeting_number' => 1, 'meeting_date' => now()->toDateString()];

        $this->actingAs($guru)->post(route('teacher.attendance.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($guru)->post(route('teacher.attendance.store'), $payload)->assertSessionHasErrors('meeting_number');

        $this->assertSame(1, AttendanceSession::count());
    }

    public function test_guru_tidak_bisa_mengubah_setelah_ditutup(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $session = $this->sesi(true);

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'status' => array_fill_keys($this->siswaIds(), 'A'),
        ])->assertSessionHas('error');

        $this->assertSame(0, AttendanceRecord::where('status', 'A')->count());

        $this->actingAs($guru)->delete(route('teacher.attendance.destroy', $session))->assertSessionHas('error');
        $this->assertSame(1, AttendanceSession::count());

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertDontSee('Simpan Presensi');
    }

    public function test_guru_lain_tidak_bisa_membuka_sesi(): void
    {
        $session = $this->sesi(false);
        $lain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($lain)->get(route('teacher.attendance.show', $session))->assertForbidden();
        $this->actingAs($lain)->put(route('teacher.attendance.save', $session), [])->assertForbidden();
    }

    public function test_periode_arsip_hanya_baca(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $session = $this->sesi(false);
        AttendanceRecord::query()->delete();

        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'status' => array_fill_keys($this->siswaIds(), 'A'),
        ])->assertSessionHas('error');
        $this->assertSame(0, AttendanceRecord::count());

        $this->actingAs($guru)->post(route('teacher.attendance.store'), [
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => 2,
            'meeting_date' => now()->toDateString(),
        ])->assertSessionHasErrors('teaching_assignment_id');

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertDontSee('Simpan Presensi');
        $this->actingAs($guru)->get(route('teacher.attendance.index'))->assertOk();
    }

    public function test_rekap_guru_dan_persentase(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$budi->id => 'A'], 1);
        $this->sesi(true, [], 2);

        $this->actingAs($guru)->get(route('teacher.attendance.recap', ['ta' => $this->ta()->id]))
            ->assertOk()->assertSee('Budi Santoso')->assertSee('50.0%')->assertSee('Berisiko');
    }

    public function test_koreksi_admin_wajib_alasan_dan_persetujuan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $session = $this->sesi(true, [$budi->id => 'A']);

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S',
        ])->assertSessionHasErrors(['reason', 'approved_by_name', 'approval_reference']);

        $this->assertSame(0, AttendanceCorrection::count());

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id,
            'new_status' => 'S',
            'reason' => 'Surat dokter diterima belakangan.',
            'approved_by_name' => 'Kepala Sekolah',
            'approval_reference' => 'BA/012/2026',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('attendance_records', ['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'S']);

        $correction = AttendanceCorrection::firstOrFail();
        $this->assertSame('A', $correction->old_status);
        $this->assertSame('S', $correction->new_status);
        $this->assertSame('Kepala Sekolah', $correction->approved_by_name);
        $this->assertSame('BA/012/2026', $correction->approval_reference);
        $this->assertSame($admin->id, (int) $correction->corrected_by);

        $this->actingAs($admin)->get(route('admin.attendance.show', $session))
            ->assertOk()->assertSee('Dikoreksi admin')->assertSee('Surat dokter diterima belakangan.');
        $this->actingAs($admin)->get(route('admin.attendance.corrections'))
            ->assertOk()->assertSee('BA/012/2026');

        // Status yang sama ditolak.
        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S',
            'reason' => 'Ulang', 'approved_by_name' => 'X', 'approval_reference' => 'Y',
        ])->assertSessionHas('error');
        $this->assertSame(1, AttendanceCorrection::count());

        // Guru melihat badge pada sesi tertutup.
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertSee('Dikoreksi admin');
    }

    public function test_koreksi_hanya_untuk_sesi_tertutup_dan_admin(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $terbuka = $this->sesi(false);
        $payload = [
            'student_id' => $budi->id, 'new_status' => 'S',
            'reason' => 'Uji', 'approved_by_name' => 'KS', 'approval_reference' => 'BA/1',
        ];

        $this->actingAs($admin)->post(route('admin.attendance.correct', $terbuka), $payload)->assertSessionHas('error');
        $this->assertSame(0, AttendanceCorrection::count());

        $tertutup = $this->sesi(true, [], 2);
        $this->actingAs($guru)->post(route('admin.attendance.correct', $tertutup), $payload)->assertForbidden();
        $this->actingAs($guru)->get(route('admin.attendance.index'))->assertForbidden();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('admin.attendance.corrections'))->assertForbidden();
    }

    public function test_koreksi_untuk_siswa_yang_belum_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $eko = $this->user('eko@sekolah.test');
        $session = $this->sesi(true);
        AttendanceRecord::where('student_id', $eko->id)->delete();

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $eko->id, 'new_status' => 'H',
            'reason' => 'Terlewat dicatat guru.', 'approved_by_name' => 'Wakasek', 'approval_reference' => 'BA/7',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('attendance_records', ['student_id' => $eko->id, 'status' => 'H']);
        $this->assertNull(AttendanceCorrection::firstOrFail()->old_status);
    }

    public function test_siswa_melihat_rekap_dan_peringatan_visual(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$siswa->id => 'A']);

        $this->actingAs($siswa)->get(route('student.attendance.index'))
            ->assertOk()->assertSee('Matematika')->assertSee('0.0%')->assertSee('di bawah batas minimal');

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertSee('Kehadiran semester ini');

        $this->actingAs($budi)->get(route('student.attendance.index'))
            ->assertOk()->assertSee('100.0%')->assertDontSee('di bawah batas minimal');

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('student.attendance.index'))->assertForbidden();
    }

    public function test_panel_siswa_berisiko_dan_tautan_peringatan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->sesi(true, [$siswa->id => 'A']);

        $this->actingAs($admin)->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Siswa berisiko')
            ->assertSee('Siswa Contoh')
            ->assertSee('Beri peringatan')
            ->assertSee('category=absensi', false);

        $this->actingAs($admin)->get(route('admin.warnings.create', [
            'student_id' => $siswa->id, 'category' => 'absensi', 'level' => 1, 'message' => 'Kehadiran rendah.',
        ]))->assertOk()->assertSee('Kehadiran rendah.')->assertSee('Isi peringatan untuk kelas X-1');
    }

    public function test_filter_admin_dan_ekspor_csv(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$budi->id => 'A']);

        $this->actingAs($admin)->get(route('admin.attendance.index', ['q' => 'Budi']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');

        $this->actingAs($admin)->get(route('admin.attendance.index', ['from' => '2000-01-01', 'to' => '2000-12-31']))
            ->assertOk()->assertSee('Belum ada data');

        $response = $this->actingAs($admin)->get(route('admin.attendance.export'));
        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringContainsString('Alpa', $content);
        $this->assertStringContainsString('Tahun ajaran', $content);

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('admin.attendance.export'))->assertForbidden();
    }

    public function test_halaman_absensi_terbuka_untuk_semua_role(): void
    {
        $session = $this->sesi(true);

        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.attendance.index'))->assertOk();
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.attendance.show', $session))->assertOk();
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.index'))->assertOk();
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.recap', ['ta' => $this->ta()->id]))->assertOk();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('student.attendance.index'))->assertOk();
    }
}
