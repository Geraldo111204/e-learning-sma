<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClassStudentController extends Controller
{
    public function index(Classroom $classroom)
    {
        $classroom->load('academicYear');

        $members = $classroom->students()->orderBy('name')->get();

        $available = User::where('role', 'siswa')
            ->where('is_active', true)
            ->whereDoesntHave('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->orderBy('name')
            ->get();

        return view('admin.classes.students', compact('classroom', 'members', 'available'));
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('users', 'id')->where('role', 'siswa')],
        ], [
            'student_ids.required' => 'Pilih minimal satu siswa.',
            'student_ids.min' => 'Pilih minimal satu siswa.',
            'student_ids.*.exists' => 'Ada siswa yang dipilih tidak valid.',
        ]);

        $ids = array_unique($data['student_ids']);

        $inactive = User::whereIn('id', $ids)->where('is_active', false)->pluck('name');
        if ($inactive->isNotEmpty()) {
            return back()->with('error', 'Siswa nonaktif tidak bisa ditempatkan: ' . $inactive->implode(', ') . '.');
        }

        $alreadyPlaced = User::whereIn('id', $ids)
            ->whereHas('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->pluck('name');
        if ($alreadyPlaced->isNotEmpty()) {
            return back()->with('error', 'Sudah punya kelas di tahun ajaran ini: ' . $alreadyPlaced->implode(', ') . '.');
        }

        $classroom->students()->attach($ids);

        return back()->with('success', count($ids) . ' siswa berhasil ditempatkan di ' . $classroom->name . '.');
    }

    public function destroy(Classroom $classroom, User $student): RedirectResponse
    {
        $classroom->students()->detach($student->id);

        return back()->with('success', $student->name . ' dikeluarkan dari ' . $classroom->name . '.');
    }
}