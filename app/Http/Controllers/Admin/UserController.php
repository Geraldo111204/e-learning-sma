<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES = ['guru', 'siswa'];

    public function index(Request $request)
    {
        $role = $request->query('role');

        $users = User::whereIn('role', self::ROLES)
            ->when(in_array($role, self::ROLES, true), fn ($q) => $q->where('role', $role))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'role' => in_array($role, self::ROLES, true) ? $role : null,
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
            'role' => $data['role'],
            'password' => $data['password'],
            'is_active' => true,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil ditambahkan.');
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

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function toggle(User $user): RedirectResponse
    {
        $this->ensureManageable($user);

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active
            ? 'Akun ' . $user->name . ' diaktifkan.'
            : 'Akun ' . $user->name . ' dinonaktifkan.');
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
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Role harus guru atau siswa.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);
    }
}