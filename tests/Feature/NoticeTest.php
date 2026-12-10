<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NoticeTest extends TestCase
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('notices.index'))->assertRedirect('/login');
        $this->post(route('notices.read-all'))->assertRedirect('/login');
    }

    public function test_setiap_role_hanya_melihat_pemberitahuannya_sendiri(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($guru, 'info', 'Pesan khusus guru');
        Notice::send($siswa, 'info', 'Pesan khusus siswa');

        $this->actingAs($guru)->get(route('notices.index'))
            ->assertOk()->assertSee('Pesan khusus guru')->assertDontSee('Pesan khusus siswa');

        $this->actingAs($siswa)->get(route('notices.index'))
            ->assertOk()->assertSee('Pesan khusus siswa')->assertDontSee('Pesan khusus guru');

        // Admin juga punya halaman dan menu Pemberitahuan.
        $this->actingAs($admin)->get(route('notices.index'))
            ->assertOk()->assertSee('Belum ada pemberitahuan');
    }

    public function test_menu_pemberitahuan_ada_di_ketiga_role(): void
    {
        foreach (['admin@sekolah.test', 'guru@sekolah.test', 'siswa@sekolah.test'] as $email) {
            $this->actingAs($this->user($email))->get(route('notices.index'))
                ->assertOk()->assertSee('Pemberitahuan');
        }
    }

    public function test_lonceng_menampilkan_jumlah_belum_dibaca(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'Satu');
        Notice::send($siswa, 'info', 'Dua');
        Notice::send($siswa, 'info', 'Sudah dibaca')->update(['read_at' => now()]);

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Pemberitahuan, 2 belum dibaca"', false);

        $guru = $this->user('guru@sekolah.test');
        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Pemberitahuan"', false);
    }

    public function test_tandai_dibaca_dan_buka_tautan_internal(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $notice = Notice::send($siswa, 'info', 'Ada tugas', null, '/siswa');

        $this->actingAs($siswa)->post(route('notices.read', $notice), ['open' => 1])
            ->assertRedirect('/siswa');

        $this->assertNotNull($notice->fresh()->read_at);
    }

    public function test_tautan_luar_diabaikan(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        foreach (['https://jahat.example.com/x', '//jahat.example.com', 'javascript:alert(1)'] as $link) {
            $notice = Notice::send($siswa, 'info', 'Mencurigakan', null, $link);
            $this->assertNull($notice->safe_link);

            $response = $this->actingAs($siswa)->post(route('notices.read', $notice), ['open' => 1]);
            $response->assertRedirect();
            $this->assertStringNotContainsString('jahat', (string) $response->headers->get('Location'));
            $this->assertNotNull($notice->fresh()->read_at);
        }
    }

    public function test_tidak_bisa_membaca_pemberitahuan_orang_lain(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $milikSiswa = Notice::send($siswa, 'info', 'Rahasia siswa');

        $this->actingAs($guru)->post(route('notices.read', $milikSiswa))->assertNotFound();

        $this->assertNull($milikSiswa->fresh()->read_at);
    }

    public function test_tandai_semua_hanya_mengubah_milik_sendiri(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'S1');
        Notice::send($siswa, 'info', 'S2');
        Notice::send($siswa, 'info', 'S3');
        Notice::send($guru, 'info', 'G1');

        $this->actingAs($siswa)->post(route('notices.read-all'))->assertSessionHas('success');

        $this->assertSame(0, Notice::where('recipient_id', $siswa->id)->whereNull('read_at')->count());
        $this->assertSame(1, Notice::where('recipient_id', $guru->id)->whereNull('read_at')->count());
    }

    public function test_filter_belum_dibaca(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'Sudah lewat')->update(['read_at' => now()]);
        Notice::send($siswa, 'info', 'Masih baru');

        $this->actingAs($siswa)->get(route('notices.index', ['filter' => 'unread']))
            ->assertOk()->assertSee('Masih baru')->assertDontSee('Sudah lewat');

        $this->actingAs($siswa)->get(route('notices.index'))
            ->assertOk()->assertSee('Masih baru')->assertSee('Sudah lewat');
    }

    public function test_pengirim_dan_meta_tersimpan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $notice = Notice::send($guru, 'grade_reminder', 'Lengkapi nilai', 'Mohon segera.', '/teacher/recap', $admin->id, ['ta' => [1, 2]]);

        $fresh = $notice->fresh();
        $this->assertSame($admin->id, (int) $fresh->sender_id);
        $this->assertSame(['ta' => [1, 2]], $fresh->meta);
        $this->assertSame('Pengingat nilai', $fresh->type_label);

        $this->actingAs($guru)->get(route('notices.index'))
            ->assertOk()->assertSee('Lengkapi nilai')->assertSee('Admin Sekolah')->assertSee('Pengingat nilai');
    }
}
