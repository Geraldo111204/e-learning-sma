<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\StudentWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClassroomController extends Controller
{
    public function index()
    {
        $classrooms = Classroom::with('academicYear')
            ->withCount(['members', 'teachingAssignments'])
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        return view('admin.classes.index', compact('classrooms'));
    }

    public function create()
    {
        $classroom = new Classroom([
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
        ]);

        return view('admin.classes.form', [
            'classroom' => $classroom,
            'years' => AcademicYear::orderByDesc('start_date')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Classroom::create($this->validated($request));

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function edit(Classroom $classroom)
    {
        return view('admin.classes.form', [
            'classroom' => $classroom,
            'years' => AcademicYear::orderByDesc('start_date')->get(),
        ]);
    }

    public function update(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $this->validated($request, $classroom);

        if ((int) $data['academic_year_id'] !== (int) $classroom->academic_year_id
            && ($classroom->members()->exists() || $classroom->teachingAssignments()->exists())) {
            return back()->withInput()->with('error', 'Kelas yang sudah punya siswa atau penugasan tidak bisa dipindah tahun ajaran. Gunakan Kenaikan Kelas.');
        }

        $classroom->update($data);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil diperbarui.');
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        if ($classroom->members()->exists() || $classroom->teachingAssignments()->exists()) {
            return back()->with('error', 'Kelas masih punya siswa atau penugasan guru, jadi tidak bisa dihapus.');
        }

        // Peringatan siswa menyimpan kelas sebagai riwayat dan tidak boleh kehilangan induknya.
        if (StudentWarning::where('class_id', $classroom->id)->exists()) {
            return back()->with('error', 'Kelas ini tercatat di riwayat peringatan siswa, jadi tidak bisa dihapus.');
        }

        $classroom->delete();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil dihapus.');
    }

    private function validated(Request $request, ?Classroom $classroom = null): array
    {
        return $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'grade_level' => ['required', Rule::in([10, 11, 12])],
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('classes', 'name')
                    ->where('academic_year_id', $request->input('academic_year_id'))
                    ->ignore($classroom?->id),
            ],
        ], [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'grade_level.required' => 'Tingkat wajib dipilih.',
            'grade_level.in' => 'Tingkat harus X, XI, atau XII.',
            'name.required' => 'Nama kelas wajib diisi.',
            'name.unique' => 'Nama kelas ini sudah ada di tahun ajaran tersebut.',
        ]);
    }
}
