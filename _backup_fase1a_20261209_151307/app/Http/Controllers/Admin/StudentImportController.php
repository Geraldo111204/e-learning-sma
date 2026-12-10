<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StudentImportController extends Controller
{
    public function create()
    {
        return view('admin.users.import', [
            'classes' => Classroom::whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                ->orderBy('grade_level')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'string'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'rows.required' => 'Tempel daftar siswa dulu.',
            'password.required' => 'Password awal wajib diisi.',
            'password.min' => 'Password awal minimal 8 karakter.',
        ]);

        $students = [];
        $errors = [];

        foreach (preg_split('/\R/', trim($data['rows'])) as $number => $line) {
            if (trim($line) === '') {
                continue;
            }

            // Mendukung pemisah koma, titik koma, atau tab (salinan langsung dari Excel).
            $parts = array_map('trim', preg_split('/[,;\t]/', $line));
            $row = ['name' => $parts[0] ?? '', 'email' => strtolower($parts[1] ?? '')];

            $check = Validator::make($row, [
                'name' => ['required', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            ]);

            if ($check->fails() || isset($students[$row['email']])) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): format harus "Nama, email" dan email belum terpakai.';
                continue;
            }

            $students[$row['email']] = $row;
        }

        // Semua atau tidak sama sekali, supaya admin tidak bingung mana yang sudah masuk.
        if ($errors) {
            throw ValidationException::withMessages(['rows' => $errors]);
        }

        DB::transaction(function () use ($students, $data) {
            $ids = [];
            foreach ($students as $student) {
                $ids[] = User::create($student + ['role' => 'siswa', 'is_active' => true, 'password' => $data['password']])->id;
            }

            if (! empty($data['class_id'])) {
                Classroom::findOrFail($data['class_id'])->students()->attach($ids);
            }
        });

        return redirect()->route('admin.users.index', ['role' => 'siswa'])
            ->with('success', count($students) . ' siswa berhasil diimpor.');
    }
}
