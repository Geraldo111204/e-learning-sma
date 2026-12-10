<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sekolah.test')->firstOrFail();
    }

    public function test_import_guru_berhasil_dengan_berbagai_pemisah(): void
    {
        $rows = "Pak Andi, andi@sekolah.test\nBu Sari;sari@sekolah.test\nPak Budi\tbudi.guru@sekolah.test\n";

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'guru'), ['rows' => $rows, 'password' => 'rahasia123'])
            ->assertRedirect(route('admin.users.index', ['role' => 'guru']));

        foreach (['andi@sekolah.test', 'sari@sekolah.test', 'budi.guru@sekolah.test'] as $email) {
            $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'guru', 'is_active' => true]);
        }
    }

    public function test_import_gagal_total_bila_ada_baris_salah(): void
    {
        $rows = "Valid Satu, valid1@sekolah.test\nSalah Format\nBentrok, guru@sekolah.test\n";

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'guru'), ['rows' => $rows, 'password' => 'rahasia123'])
            ->assertSessionHasErrors('rows');

        $this->assertDatabaseMissing('users', ['email' => 'valid1@sekolah.test']);
    }

    public function test_import_siswa_langsung_ditempatkan_di_kelas(): void
    {
        $class = Classroom::where('name', 'X-1')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'siswa'), [
                'rows' => "Siswa Baru, baru@sekolah.test\n",
                'class_id' => $class->id,
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('admin.users.index', ['role' => 'siswa']));

        $this->assertDatabaseHas('users', ['email' => 'baru@sekolah.test', 'role' => 'siswa']);
        $this->assertTrue($class->students()->where('email', 'baru@sekolah.test')->exists());
    }

    public function test_email_dobel_dalam_daftar_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'siswa'), [
                'rows' => "A, sama@sekolah.test\nB, sama@sekolah.test\n",
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('rows');

        $this->assertDatabaseMissing('users', ['email' => 'sama@sekolah.test']);
    }

    public function test_halaman_import_dan_tombol_mengikuti_tab(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.import', 'guru'))
            ->assertOk()->assertDontSee('Langsung tempatkan di kelas');

        $this->actingAs($this->admin)->get(route('admin.users.import', 'siswa'))
            ->assertOk()->assertSee('Langsung tempatkan di kelas');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'guru']))
            ->assertOk()->assertSee('Import guru')->assertDontSee('Import siswa');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'siswa']))
            ->assertOk()->assertSee('Import siswa')->assertDontSee('Import guru');

        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()->assertSee('Import guru')->assertSee('Import siswa');
    }

    public function test_role_selain_guru_siswa_dan_non_admin_ditolak(): void
    {
        $this->actingAs($this->admin)->get('/admin/users/import/admin')->assertNotFound();

        $guru = User::where('email', 'guru@sekolah.test')->firstOrFail();
        $this->actingAs($guru)->get(route('admin.users.import', 'guru'))->assertForbidden();
    }
}
