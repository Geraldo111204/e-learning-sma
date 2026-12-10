<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Akhir tahun ajaran: siswa naik tingkat, kelas XII lulus, tahun ajaran baru dibuka. */
class PromotionController extends Controller
{
    private const ROMAN = [10 => 'X', 11 => 'XI', 12 => 'XII'];

    public function show()
    {
        $year = Period::active();
        $classes = $year
            ? $year->classrooms()->with(['students' => fn ($q) => $q->orderBy('name')])->orderBy('grade_level')->orderBy('name')->get()
            : collect();

        $suggest = $classes->mapWithKeys(fn ($c) => [$c->id => $c->grade_level < 12
            ? preg_replace('/^' . self::ROMAN[$c->grade_level] . '\b/', self::ROMAN[$c->grade_level + 1], $c->name)
            : null]);

        $nextName = $year && preg_match('~^(\d{4})/(\d{4})$~', $year->name, $m) ? ($m[1] + 1) . '/' . ($m[2] + 1) : '';

        // Kelengkapan nilai hanya relevan saat semester genap berjalan.
        $panel = $year && $year->active_semester === 2 ? GradeCompleteness::panel() : null;

        return view('admin.promotion.show', compact('year', 'classes', 'suggest', 'nextName') + [
            'groups' => $panel['groups'] ?? collect(),
            'summary' => $panel['summary'] ?? ['total' => 0, 'complete' => 0, 'incomplete' => 0, 'ok' => true, 'percent' => 100],
            'last' => $panel['last'] ?? collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $year = Period::active();

        if (! $year || $year->active_semester !== 2) {
            return back()->with('error', 'Kenaikan kelas hanya bisa dijalankan saat semester genap.');
        }

        // Gerbang kelengkapan nilai: diperiksa ulang di server, bukan hanya di tampilan.
        $panel = GradeCompleteness::panel();

        if (! $panel['summary']['ok']) {
            return back()->with('error', GradeCompleteness::blockMessage($panel['groups']));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:academic_years,name'],
            'start_date' => ['required', 'date', 'after:' . $year->start_date->toDateString()],
            'end_date' => ['required', 'date', 'after:start_date'],
            'target' => ['array'],
            'target.*' => ['required', 'string', 'max:50'],
            'repeat' => ['array'],
            'repeat.*' => ['integer'],
            'confirm' => ['accepted'],
        ], [
            'name.unique' => 'Tahun ajaran ini sudah ada.',
            'start_date.after' => 'Tanggal mulai harus setelah tahun ajaran yang sekarang.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'target.*.required' => 'Nama kelas tujuan wajib diisi.',
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);

        $repeat = array_map('intval', $data['repeat'] ?? []);

        $result = DB::transaction(function () use ($year, $data, $repeat) {
            $classes = $year->classrooms()->with('students')->get();

            $year->update(['is_active' => false]);
            $next = AcademicYear::create([
                'name' => $data['name'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_active' => true,
                'active_semester' => 1,
            ]);

            $make = fn (string $name, int $grade) => Classroom::firstOrCreate(
                ['academic_year_id' => $next->id, 'name' => $name],
                ['grade_level' => $grade]
            );

            // Struktur kelas yang sama disiapkan lagi, termasuk kelas X untuk siswa baru.
            foreach ($classes as $class) {
                $make($class->name, (int) $class->grade_level);
            }

            $count = ['up' => 0, 'stay' => 0, 'graduate' => 0];

            foreach ($classes as $class) {
                foreach ($class->students->where('is_active', true) as $student) {
                    if (in_array($student->id, $repeat, true)) {
                        $make($class->name, (int) $class->grade_level)->students()->attach($student->id);
                        $count['stay']++;
                    } elseif ($class->grade_level < 12) {
                        $make($data['target'][$class->id] ?? $class->name . ' (naik)', $class->grade_level + 1)
                            ->students()->attach($student->id);
                        $count['up']++;
                    } else {
                        $count['graduate']++;
                    }
                }
            }

            return $count;
        });

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Tahun ajaran {$data['name']} dibuka: {$result['up']} siswa naik, {$result['stay']} mengulang, {$result['graduate']} lulus. Lanjutkan dengan menugaskan guru."
        );
    }
}
