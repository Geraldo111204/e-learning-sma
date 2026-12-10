<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES = ['guru', 'siswa'];

    public function index(Request $request)
    {
        $role = $request->query('role');
        $role = in_array($role, self::ROLES, true) ? $role : null;

        $status = $request->query('status');
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : null;

        $q = trim((string) $request->query('q', ''));

        $users = User::whereIn('role', self::ROLES)
            ->when($role, fn ($w) => $w->where('role', $role))
            ->when($status === 'aktif', fn ($w) => $w->where('is_active', true))
            ->when($status === 'nonaktif', fn ($w) => $w->where('is_active', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('name', 'like', '%' . $q . '%')
                ->orWhere('email', 'like', '%' . $q . '%')
                ->orWhere('identity_number', 'like', '%' . $q . '%')))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'role' => $role,
            'status' => $status,
            'q' => $q,
        ]);
    }

    public function create()
    {
        return view('admin.users.form', ['user' => new User(['role' => 'siswa'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'identity_number' => $data['identity_number'] ?? null,
            'role' => $data['role'],
            'password' => $data['password'],
            'is_active' => true,
            'must_change_password' => true,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil ditambahkan. Ia wajib mengganti password saat masuk pertama kali.');
    }

    public function edit(User $user)
    {
        $this->ensureManageable($user);

        return view('admin.users.form', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureManageable($user);
        $data = $this->validated($request, $user);

        if ($data['role'] !== $user->role
            && ($user->classrooms()->exists() || $user->teachingAssignments()->exists())) {
            return back()->withInput()
                ->with('error', 'Role tidak bisa diubah karena pengguna ini sudah punya kelas atau penugasan.');
        }

        $passwordSet = ! empty($data['password']);

        if (! $passwordSet) {
            unset($data['password']);
        } else {
            // Password yang diatur admin dianggap sementara.
            $data['must_change_password'] = true;
        }

        $user->update($data);

        if ($passwordSet) {
            AuditLog::record(
                'user.reset_password',
                'Admin mengatur password baru lewat form edit untuk akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
                $user
            );
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function toggle(User $user): RedirectResponse
    {
        $this->ensureManageable($user);

        $user->update(['is_active' => ! $user->is_active]);

        AuditLog::record(
            'user.toggle',
            ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
            $user,
            ['is_active' => (bool) $user->is_active]
        );

        return back()->with('success', $user->is_active
            ? 'Akun ' . $user->name . ' diaktifkan.'
            : 'Akun ' . $user->name . ' dinonaktifkan.');
    }

    /** Membuat password acak. Ditampilkan sekali lewat flash, tidak disimpan di Log Aktivitas. */
    public function resetPassword(User $user): RedirectResponse
    {
        $this->ensureManageable($user);

        $plain = Str::password(10, true, true, false, false);

        $user->update(['password' => $plain, 'must_change_password' => true]);

        AuditLog::record(
            'user.reset_password',
            'Mereset password akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
            $user
        );

        return back()
            ->with('success', 'Password ' . $user->name . ' direset.')
            ->with('reset_password', ['name' => $user->name, 'email' => $user->email, 'password' => $plain]);
    }

    private function ensureManageable(User $user): void
    {
        abort_unless(in_array($user->role, self::ROLES, true), 404);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'identity_number' => ['nullable', 'string', 'max:30', Rule::unique('users', 'identity_number')->ignore($user?->id)],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai.',
            'identity_number.max' => 'NIS/NIP maksimal 30 karakter.',
            'identity_number.unique' => 'NIS/NIP ini sudah dipakai.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Role harus guru atau siswa.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);
    }
}
