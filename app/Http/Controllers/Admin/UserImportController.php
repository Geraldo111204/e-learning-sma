<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Import banyak akun sekaligus untuk role guru atau siswa. */
class UserImportController extends Controller
{
    private const ROLES = ['guru', 'siswa'];

    public function create(string $role)
    {
        $this->ensureRole($role);

        return view('admin.users.import', [
            'role' => $role,
            'classes' => $role === 'siswa'
                ? Classroom::whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                    ->orderBy('grade_level')->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function store(Request $request, string $role): RedirectResponse
    {
        $this->ensureRole($role);

        $rules = [
            'rows' => ['required', 'string', 'max:200000'],
            'password' => ['required', 'string', 'min:8'],
        ];

        // Penempatan kelas hanya berlaku untuk siswa.
        if ($role === 'siswa') {
            $rules['class_id'] = ['nullable', 'exists:classes,id'];
        }

        $data = $request->validate($rules, [
            'rows.required' => 'Tempel daftar ' . $role . ' dulu.',
            'password.required' => 'Password awal wajib diisi.',
            'password.min' => 'Password awal minimal 8 karakter.',
        ]);

        $users = [];
        $seenIdentity = [];
        $errors = [];

        foreach (preg_split('/\R/', trim($data['rows'])) as $number => $line) {
            if (trim($line) === '') {
                continue;
            }

            // Mendukung pemisah koma, titik koma, atau tab (salinan langsung dari Excel).
            $parts = array_map('trim', preg_split('/[,;\t]/', $line));
            $identity = $parts[2] ?? '';
            $row = [
                'name' => $parts[0] ?? '',
                'email' => strtolower($parts[1] ?? ''),
                'identity_number' => $identity === '' ? null : $identity,
            ];

            $check = Validator::make($row, [
                'name' => ['required', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'identity_number' => ['nullable', 'max:30', 'unique:users,identity_number'],
            ], [
                'name.required' => 'nama kosong',
                'name.max' => 'nama terlalu panjang',
                'email.required' => 'email kosong',
                'email.email' => 'format email tidak valid',
                'email.max' => 'email terlalu panjang',
                'email.unique' => 'email sudah terpakai',
                'identity_number.max' => 'NIS/NIP terlalu panjang',
                'identity_number.unique' => 'NIS/NIP sudah terpakai',
            ]);

            if ($check->fails()) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): ' . $check->errors()->first() . '. Format: "Nama, email, NIS/NIP (opsional)".';
                continue;
            }

            if (isset($users[$row['email']])) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): email dobel di daftar ini.';
                continue;
            }

            if ($row['identity_number'] !== null) {
                if (isset($seenIdentity[$row['identity_number']])) {
                    $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): NIS/NIP dobel di daftar ini.';
                    continue;
                }
                $seenIdentity[$row['identity_number']] = true;
            }

            $users[$row['email']] = $row;
        }

        // Semua atau tidak sama sekali, supaya admin tidak bingung mana yang sudah masuk.
        if ($errors) {
            throw ValidationException::withMessages(['rows' => $errors]);
        }

        DB::transaction(function () use ($users, $data, $role) {
            $ids = [];
            foreach ($users as $user) {
                $ids[] = User::create($user + [
                    'role' => $role,
                    'is_active' => true,
                    'must_change_password' => true,
                    'password' => $data['password'],
                ])->id;
            }

            if ($role === 'siswa' && ! empty($data['class_id'])) {
                Classroom::findOrFail($data['class_id'])->students()->attach($ids);
            }
        });

        AuditLog::record('user.import', 'Mengimpor ' . count($users) . ' akun ' . $role . '.', null, ['role' => $role, 'jumlah' => count($users)]);

        return redirect()->route('admin.users.index', ['role' => $role])
            ->with('success', count($users) . ' ' . $role . ' berhasil diimpor. Semuanya wajib mengganti password saat masuk pertama kali.');
    }

    private function ensureRole(string $role): void
    {
        abort_unless(in_array($role, self::ROLES, true), 404);
    }
}
