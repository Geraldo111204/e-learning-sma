<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\GradingWeight;
use App\Models\TeachingAssignment;
use App\Support\GradeCompleteness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SemesterController extends Controller
{
    public function show()
    {
        $year = AcademicYear::where('is_active', true)->first();

        if (! $year) {
            return view('admin.semester.show', ['year' => null, 'stats' => []]);
        }

        $assignmentIds = TeachingAssignment::query()
            ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('semester', $year->active_semester)
            ->pluck('id');

        // Peringatan kelengkapan nilai semester ganjil (tidak memblokir penutupan).
        $panel = $year->active_semester === 1 ? GradeCompleteness::panel() : null;

        return view('admin.semester.show', [
            'year' => $year,
            'stats' => [
                'classes' => $year->classrooms()->count(),
                'assignments' => $assignmentIds->count(),
                'quizzes' => DB::table('quizzes')->whereIn('teaching_assignment_id', $assignmentIds)->count(),
                'tasks' => DB::table('assignments')->whereIn('teaching_assignment_id', $assignmentIds)->count(),
                'ungraded' => DB::table('submissions as s')
                    ->join('assignments as a', 'a.id', '=', 's.assignment_id')
                    ->whereIn('a.teaching_assignment_id', $assignmentIds)
                    ->whereNull('s.graded_at')
                    ->count(),
            ],
        ] + ($panel ? [
            'groups' => $panel['groups'],
            'summary' => $panel['summary'],
            'last' => $panel['last'],
        ] : []));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->validate(
            ['confirm' => ['accepted']],
            ['confirm.accepted' => 'Centang konfirmasi dulu sebelum menutup semester.']
        );

        $result = DB::transaction(function () {
            $year = AcademicYear::where('is_active', true)->lockForUpdate()->first();

            if (! $year) {
                return ['error', 'Belum ada tahun ajaran aktif.'];
            }

            if ($year->active_semester >= 2) {
                return ['error', 'Semester genap sudah berjalan. Akhiri tahun ajaran lewat menu Kenaikan Kelas.'];
            }

            $sources = TeachingAssignment::query()
                ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
                ->where('semester', 1)
                ->with('gradingWeight')
                ->get();

            $copied = 0;

            foreach ($sources as $source) {
                $new = TeachingAssignment::firstOrCreate(
                    ['class_id' => $source->class_id, 'subject_id' => $source->subject_id, 'semester' => 2],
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

            $year->update(['active_semester' => 2]);

            AuditLog::record(
                'semester.close',
                "Menutup semester ganjil tahun ajaran {$year->name}; semester genap dimulai dengan {$copied} penugasan.",
                $year,
                ['copied' => $copied]
            );

            return ['success', "Semester ganjil ditutup. Semester genap dimulai dengan {$copied} penugasan. Nilai semester ganjil tetap tersimpan."];
        });

        return redirect()->route('admin.semester.show')->with($result[0], $result[1]);
    }
}
