<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialPrivateTest extends TestCase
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

    public function test_materi_seeder_tersimpan_di_disk_privat(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        Storage::disk('local')->assertExists($material->file_path);
        Storage::disk('public')->assertMissing($material->file_path);
        $this->assertTrue($material->file_exists);
    }

    public function test_guru_mengunggah_materi_ke_disk_privat(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $ta = TeachingAssignment::where('teacher_id', $guru->id)->current()->firstOrFail();

        $this->actingAs($guru)->post(route('teacher.materials.store'), [
            'teaching_assignment_id' => $ta->id,
            'material_type' => 'file',
            'title' => 'Ringkasan Baru',
            'meeting_number' => 3,
            'file' => UploadedFile::fake()->create('ringkasan.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $material = Material::where('title', 'Ringkasan Baru')->firstOrFail();

        Storage::disk('local')->assertExists($material->file_path);
        Storage::disk('public')->assertMissing($material->file_path);
    }

    public function test_siswa_sekelas_dan_guru_pemilik_bisa_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $this->actingAs($this->user('siswa@sekolah.test'))
            ->get(route('materials.download', $material))->assertOk();

        $this->actingAs($this->user('guru@sekolah.test'))
            ->get(route('teacher.materials.download', $material))->assertOk();
    }

    public function test_orang_luar_tidak_bisa_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $luar = User::create(['name' => 'Siswa Luar', 'email' => 'luar@sekolah.test', 'role' => 'siswa', 'is_active' => true, 'password' => 'rahasia123']);
        $guruLain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($luar)->get(route('materials.download', $material))->assertForbidden();
        $this->actingAs($guruLain)->get(route('teacher.materials.download', $material))->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login_saat_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $this->get(route('materials.download', $material))->assertRedirect('/login');
        $this->get(route('teacher.materials.download', $material))->assertRedirect('/login');
    }

    public function test_command_memindahkan_berkas_lama_dan_aman_diulang(): void
    {
        $ta = TeachingAssignment::firstOrFail();
        $path = 'materials/' . $ta->id . '/lama.txt';
        Storage::disk('public')->put($path, 'isi lama');

        Material::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Materi Lama',
            'meeting_number' => 9,
            'material_type' => 'file',
            'file_path' => $path,
            'file_name' => 'lama.txt',
            'file_size' => 1,
        ]);

        $this->artisan('materials:move-to-private')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('isi lama', Storage::disk('local')->get($path));

        $this->artisan('materials:move-to-private')->assertSuccessful();
        Storage::disk('local')->assertExists($path);
    }
}
