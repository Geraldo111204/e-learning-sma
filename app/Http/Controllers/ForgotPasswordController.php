<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Lupa password tanpa email: pengguna meminta, semua admin aktif mendapat pemberitahuan.
 * Jawaban ke pengguna selalu sama supaya alamat email yang terdaftar tidak bisa ditebak.
 */
class ForgotPasswordController extends Controller
{
    /** Jeda minimal antar permintaan untuk akun yang sama (jam). */
    private const COOLDOWN_HOURS = 6;

    public function show(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $email = strtolower(trim($data['email']));

        $user = User::whereIn('role', ['guru', 'siswa'])
            ->where('is_active', true)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        // Cache::add hanya berhasil bila belum ada: mencegah admin dibanjiri permintaan berulang.
        if ($user && Cache::add('password-request:' . $user->id, true, now()->addHours(self::COOLDOWN_HOURS))) {
            $link = route('admin.users.index', ['q' => $user->email], false);

            foreach (User::where('role', 'admin')->where('is_active', true)->get() as $admin) {
                Notice::send(
                    $admin,
                    'password_request',
                    'Permintaan reset password',
                    $user->name . ' (' . $user->email . ', ' . $user->role . ") meminta reset password lewat halaman Lupa password.\n"
                        . 'Pastikan peminta benar pemilik akun, lalu tekan Reset password di menu Pengguna dan sampaikan password sementaranya.',
                    $link,
                    null,
                    ['user_id' => $user->id]
                );
            }
        }

        return redirect()->route('password.request')
            ->with('status', 'Jika email terdaftar, permintaan sudah diteruskan ke admin sekolah. Admin akan menghubungimu dan memberikan password sementara.');
    }
}
