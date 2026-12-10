<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\GradingWeight;
use App\Models\TeachingAssignment;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $genap = $year && $year->active_semester === 2;
        $panel = $genap ? GradeCompleteness::panel() : null;

        return view('admin.promotion.show', compact('year', 'classes', 'suggest', 'nextName') + [
            'groups' => $panel['groups'] ?? collect(),
            'summary' => $panel['summary'] ?? ['total' => 0, 'complete' => 0, 'incomplete' => 0, 'ok' => true, 'percent' => 100],
            'last' => $panel['last'] ?? collect(),
            'copyPreview' => $genap ? $this->copyPreview($classes) : ['total' => 0, 'skipped' => 0, 'byClass' => []],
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
            'repeat.*' => ['integer', Rule::exists('users', 'id')->where('role', 'siswa')],
            'copy_assignments' => ['nullable', 'boolean'],
            'confirm' => ['accepted'],
        ], [
            'name.unique' => 'Tahun ajaran ini sudah ada.',
            'start_date.after' => 'Tanggal mulai harus setelah tahun ajaran yang sekarang.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'target.*.required' => 'Nama kelas tujuan wajib diisi.',
            'repeat.*.exists' => 'Ada siswa tinggal kelas yang tidak valid.',
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);

        // Pemeriksaan kelas tujuan: lengkap, dikenal, dan tidak bentrok dengan kelas tingkat lain.
        $currentClasses = $year->classrooms()->get(['id', 'name', 'grade_level']);
        $target = $data['target'] ?? [];
        $errors = [];

        if (array_diff(array_map('intval', array_keys($target)), $currentClasses->pluck('id')->map(fn ($v) => (int) $v)->all())) {
            $errors[] = 'Ada kelas tujuan yang tidak dikenal.';
        }

        $gradeByName = $currentClasses->mapWithKeys(fn ($c) => [(string) $c->name => (int) $c->grade_level]);

        foreach ($currentClasses as $class) {
            if ((int) $class->grade_level >= 12) {
                continue;
            }

            $name = trim((string) ($target[$class->id] ?? ''));

            if ($name === '') {
                $errors[] = 'Kelas tujuan untuk ' . $class->name . ' wajib diisi.';
                continue;
            }

            if ($gradeByName->has($name) && $gradeByName[$name] !== (int) $class->grade_level + 1) {
                $errors[] = 'Kelas tujuan "' . $name . '" untuk ' . $class->name . ' bentrok dengan kelas bernama sama di tingkat lain. Ganti namanya.';
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors(['target' => $errors]);
        }

        $repeat = array_map('intval', $data['repeat'] ?? []);
        $copy = $request->boolean('copy_assignments');

        $result = DB::transaction(function () use ($year, $data, $repeat, $copy) {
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
            $sameName = [];
            foreach ($classes as $class) {
                $sameName[$class->id] = $make($class->name, (int) $class->grade_level);
            }

            $count = ['up' => 0, 'stay' => 0, 'graduate' => 0];

            foreach ($classes as $class) {
                foreach ($class->students->where('is_active', true) as $student) {
                    if (in_array($student->id, $repeat, true)) {
                        $make($class->name, (int) $class->grade_level)->students()->attach($student->id);
                        $count['stay']++;
                    } elseif ($class->grade_level < 12) {
                        $make($data['target'][$class->id], $class->grade_level + 1)
                            ->students()->attach($student->id);
                        $count['up']++;
                    } else {
                        $count['graduate']++;
                    }
                }
            }

            // Opsional: penugasan guru semester genap disalin ke kelas bernama sama (hanya guru aktif).
            $copied = 0;

            if ($copy) {
                $sources = TeachingAssignment::where('semester', 2)
                    ->whereIn('class_id', $classes->pluck('id'))
                    ->whereHas('teacher', fn ($q) => $q->where('is_active', true))
                    ->with('gradingWeight')
                    ->get();

                foreach ($sources as $source) {
                    $targetClass = $sameName[$source->class_id] ?? null;

                    if (! $targetClass) {
                        continue;
                    }

                    $new = TeachingAssignment::firstOrCreate(
                        ['class_id' => $targetClass->id, 'subject_id' => $source->subject_id, 'semester' => 1],
                        ['teacher_id' => $source->teacher_id]
                    );

                    if (! $new->wasRecentlyCreated) {
                        continue;
                    }

                    $copied++;

                    if ($source->gradingWeight) {
                        GradingWeight::updateOrCreate(
                            ['teaching_assignment_id' => $new->id],
                            [
                                'assignment_weight' => $source->gradingWeight->assignment_weight,
                                'quiz_weight' => $source->gradingWeight->quiz_weight,
                                'uts_weight' => $source->gradingWeight->uts_weight,
                                'uas_weight' => $source->gradingWeight->uas_weight,
                                'count_missing_as_zero' => $source->gradingWeight->count_missing_as_zero,
                            ]
                        );
                    }
                }
            }

            return ['count' => $count, 'copied' => $copied, 'next' => $next];
        });

        $c = $result['count'];

        AuditLog::record(
            'promotion.run',
            "Kenaikan kelas: tahun ajaran {$year->name} ditutup, {$data['name']} dibuka ({$c['up']} naik, {$c['stay']} mengulang, {$c['graduate']} lulus"
                . ($copy ? ", {$result['copied']} penugasan guru disalin" : '') . ').',
            $result['next'],
            $c + ['copy_assignments' => $copy, 'assignments_copied' => $result['copied']]
        );

        $tail = $copy
            ? " {$result['copied']} penugasan guru disalin, periksa kembali di menu Penugasan Guru."
            : ' Lanjutkan dengan menugaskan guru.';

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Tahun ajaran {$data['name']} dibuka: {$c['up']} siswa naik, {$c['stay']} mengulang, {$c['graduate']} lulus." . $tail
        );
    }

    /** Pratinjau: penugasan semester genap yang akan disalin (hanya guru aktif). */
    private function copyPreview(Collection $classes): array
    {
        if ($classes->isEmpty()) {
            return ['total' => 0, 'skipped' => 0, 'byClass' => []];
        }

        $rows = TeachingAssignment::where('semester', 2)
            ->whereIn('class_id', $classes->pluck('id'))
            ->with('teacher:id,is_active')
            ->get();

        $usable = $rows->filter(fn ($ta) => $ta->teacher && $ta->teacher->is_active);

        return [
            'total' => $usable->count(),
            'skipped' => $rows->count() - $usable->count(),
            'byClass' => $usable->countBy('class_id')->all(),
        ];
    }
}
