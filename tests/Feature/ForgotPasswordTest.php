<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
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

    private function permintaan()
    {
        return Notice::where('type', 'password_request');
    }

    public function test_halaman_lupa_password_dan_tautan_di_login(): void
    {
        $this->get('/login')->assertOk()->assertSee('Lupa password?');
        $this->get(route('password.request'))->assertOk()->assertSee('Lupa password')->assertSee('Kirim Permintaan');
    }

    public function test_permintaan_diteruskan_ke_admin(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        $notice = $this->permintaan()->where('recipient_id', $admin->id)->firstOrFail();
        $this->assertStringContainsString('Siswa Contoh', $notice->body);
        $this->assertStringContainsString('siswa@sekolah.test', $notice->body);
        $this->assertSame($siswa->id, (int) $notice->meta['user_id']);
        $this->assertStringStartsWith('/admin/users?q=', (string) $notice->safe_link);

        $this->actingAs($admin)->get(route('notices.index'))
            ->assertOk()->assertSee('Permintaan reset password');

        // Tautan di pemberitahuan membuka daftar pengguna yang sudah terfilter.
        $this->actingAs($admin)->post(route('notices.read', $notice), ['open' => 1])
            ->assertRedirect($notice->safe_link);
        $this->actingAs($admin)->get($notice->safe_link)
            ->assertOk()->assertSee('Siswa Contoh')->assertSee('Reset password')->assertDontSee('Budi Santoso');
    }

    public function test_email_huruf_besar_tetap_dikenali(): void
    {
        $this->post(route('password.request.send'), ['email' => 'GURU@Sekolah.Test'])->assertSessionHas('status');

        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_permintaan_berulang_dibatasi(): void
    {
        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test']);
        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test'])->assertSessionHas('status');

        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_email_tidak_terdaftar_atau_nonaktif_tidak_membocorkan_apa_pun(): void
    {
        $respons = $this->post(route('password.request.send'), ['email' => 'tidakada@sekolah.test']);
        $respons->assertRedirect(route('password.request'));
        $pesanTakAda = session('status');

        $this->user('budi@sekolah.test')->update(['is_active' => false]);
        $this->post(route('password.request.send'), ['email' => 'budi@sekolah.test'])->assertSessionHas('status');
        $pesanNonaktif = session('status');

        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test']);
        $pesanAda = session('status');

        $this->assertSame($pesanTakAda, $pesanNonaktif);
        $this->assertSame($pesanTakAda, $pesanAda);
        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_admin_tidak_bisa_meminta_lewat_halaman_ini(): void
    {
        $this->post(route('password.request.send'), ['email' => 'admin@sekolah.test'])->assertSessionHas('status');

        $this->assertSame(0, $this->permintaan()->count());
    }

    public function test_validasi_email(): void
    {
        $this->post(route('password.request.send'), [])->assertSessionHasErrors('email');
        $this->post(route('password.request.send'), ['email' => 'bukan-email'])->assertSessionHasErrors('email');
    }

    public function test_pengguna_yang_sudah_masuk_tidak_perlu_halaman_ini(): void
    {
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('password.request'))->assertRedirect();
    }
}
