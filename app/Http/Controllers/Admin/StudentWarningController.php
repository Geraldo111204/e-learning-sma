<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\StudentWarning;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin membuat, memantau, dan mencabut peringatan siswa. */
class StudentWarningController extends Controller
{
    public function index(Request $request): View
    {
        $classId = (int) $request->query('class_id');
        $category = $request->string('category')->toString();
        $category = array_key_exists($category, StudentWarning::CATEGORIES) ? $category : null;
        $level = (int) $request->query('level');
        $level = in_array($level, [1, 2, 3], true) ? $level : null;
        $status = $request->string('status')->toString();
        $status = in_array($status, ['aktif', 'dicabut'], true) ? $status : null;
        $q = trim($request->string('q')->toString());

        $warnings = StudentWarning::with(['student:id,name,email', 'classroom:id,name', 'issuer:id,name'])
            ->when($classId > 0, fn ($w) => $w->where('class_id', $classId))
            ->when($category, fn ($w) => $w->where('category', $category))
            ->when($level, fn ($w) => $w->where('level', $level))
            ->when($status === 'aktif', fn ($w) => $w->whereNull('revoked_at'))
            ->when($status === 'dicabut', fn ($w) => $w->whereNotNull('revoked_at'))
            ->when($q !== '', fn ($w) => $w->whereHas('student', fn ($s) => $s
                ->where('name', 'like', '%' . $q . '%')
                ->orWhere('email', 'like', '%' . $q . '%')))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.warnings.index', [
            'warnings' => $warnings,
            'classes' => Classroom::with('academicYear')
                ->orderByDesc('academic_year_id')->orderBy('grade_level')->orderBy('name')->get(),
            'filters' => ['q' => $q, 'class_id' => $classId ?: null, 'category' => $category, 'level' => $level, 'status' => $status],
            'stats' => [
                'active' => StudentWarning::whereNull('revoked_at')->count(),
                'pending' => StudentWarning::whereNull('revoked_at')->whereNull('acknowledged_at')->count(),
                'total' => StudentWarning::count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $year = Period::active();

        $classes = $year
            ? Classroom::where('academic_year_id', $year->id)->orderBy('grade_level')->orderBy('name')->get()
            : collect();

        $classId = (int) $request->query('class_id');

        // Bila hanya siswa yang diberikan (mis. dari panel absensi), kelasnya dicari otomatis.
        if (! $classId && $request->filled('student_id')) {
            $classId = (int) ClassMember::where('student_id', (int) $request->query('student_id'))
                ->whereIn('class_id', $classes->pluck('id'))
                ->value('class_id');
        }

        $class = $classes->firstWhere('id', $classId);

        $students = $class
            ? $class->students()->where('users.is_active', true)->orderBy('name')->get()
            : collect();

        $category = (string) old('category', $request->query('category', 'akademik'));
        $level = (int) old('level', $request->query('level', 1));

        return view('admin.warnings.create', [
            'year' => $year,
            'classes' => $classes,
            'class' => $class,
            'students' => $students,
            'prefill' => [
                'student_id' => (int) old('student_id', $request->query('student_id')),
                'category' => array_key_exists($category, StudentWarning::CATEGORIES) ? $category : 'akademik',
                'level' => in_array($level, [1, 2, 3], true) ? $level : 1,
                'message' => (string) old('message', $request->query('message', '')),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $year = Period::active();

        if (! $year) {
            return back()->with('error', 'Belum ada tahun ajaran aktif.');
        }

        $data = $request->validate([
            'class_id' => ['required', Rule::exists('classes', 'id')->where('academic_year_id', $year->id)],
            'student_id' => ['required', Rule::exists('users', 'id')->where('role', 'siswa')],
            'category' => ['required', Rule::in(array_keys(StudentWarning::CATEGORIES))],
            'level' => ['required', Rule::in([1, 2, 3])],
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'class_id.required' => 'Pilih kelas dulu.',
            'class_id.exists' => 'Kelas harus dari tahun ajaran aktif.',
            'student_id.required' => 'Pilih siswa.',
            'student_id.exists' => 'Siswa yang dipilih tidak valid.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.in' => 'Kategori tidak valid.',
            'level.required' => 'Tingkat peringatan wajib dipilih.',
            'level.in' => 'Tingkat peringatan harus 1, 2, atau 3.',
            'message.required' => 'Isi peringatan wajib diisi.',
            'message.max' => 'Isi peringatan maksimal 2000 karakter.',
        ]);

        $student = User::findOrFail($data['student_id']);

        if (! $student->is_active) {
            return back()->withInput()->with('error', 'Siswa nonaktif tidak bisa diberi peringatan.');
        }

        $member = ClassMember::where('class_id', $data['class_id'])->where('student_id', $student->id)->exists();

        if (! $member) {
            return back()->withInput()->with('error', $student->name . ' bukan anggota kelas yang dipilih.');
        }

        $adminId = (int) $request->user()->id;

        DB::transaction(function () use ($data, $student, $year, $adminId) {
            $warning = StudentWarning::create([
                'student_id' => $student->id,
                'class_id' => (int) $data['class_id'],
                'academic_year_id' => $year->id,
                'issued_by' => $adminId,
                'category' => $data['category'],
                'level' => (int) $data['level'],
                'message' => $data['message'],
            ]);

            Notice::send(
                $student,
                'student_warning',
                'Peringatan ' . strtolower($warning->level_label) . ': ' . $warning->category_label,
                $warning->message . "\n\nBuka halaman Peringatan Saya untuk menandai sudah dibaca.",
                route('student.warnings.index', [], false),
                $adminId,
                ['warning_id' => $warning->id]
            );
        });

        return redirect()->route('admin.warnings.index')
            ->with('success', 'Peringatan untuk ' . $student->name . ' dibuat dan pemberitahuan dikirim.');
    }

    /** Riwayat semua peringatan satu siswa. */
    public function student(User $student): View
    {
        abort_unless($student->role === 'siswa', 404);

        return view('admin.warnings.student', [
            'student' => $student,
            'classes' => $student->classrooms()->with('academicYear')->orderByDesc('academic_year_id')->get(),
            'warnings' => StudentWarning::where('student_id', $student->id)
                ->with(['classroom:id,name', 'issuer:id,name', 'academicYear:id,name'])
                ->latest()->latest('id')->get(),
        ]);
    }

    public function revoke(Request $request, StudentWarning $warning): RedirectResponse
    {
        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Alasan pencabutan wajib diisi.', 'reason.max' => 'Alasan maksimal 500 karakter.']
        );

        if ($warning->is_revoked) {
            return back()->with('error', 'Peringatan ini sudah dicabut sebelumnya.');
        }

        DB::transaction(function () use ($warning, $data, $request) {
            $warning->update(['revoked_at' => now(), 'revoke_reason' => $data['reason']]);

            Notice::send(
                $warning->student_id,
                'info',
                'Peringatan dicabut',
                'Peringatan ' . strtolower($warning->category_label) . ' (' . strtolower($warning->level_label) . ") sudah dicabut.\nAlasan: " . $data['reason'],
                route('student.warnings.index', [], false),
                (int) $request->user()->id,
                ['warning_id' => $warning->id]
            );
        });

        return back()->with('success', 'Peringatan dicabut. Riwayatnya tetap tersimpan.');
    }
}
