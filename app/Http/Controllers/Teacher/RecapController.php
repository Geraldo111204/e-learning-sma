<?php

namespace App\Http\Controllers\Teacher;

use App\Models\ExamScore;
use App\Support\Gradebook;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RecapController extends TeacherController
{
    public function index(Request $request): View
    {
        [$periods, $period, $ids, $running] = Period::choose(
            $this->teachingAssignmentIds($request, false),
            $request->query('period')
        );

        $labels = $this->assignmentLabels($ids);
        $selected = (int) $request->query('ta');
        $selected = isset($labels[$selected]) ? $selected : array_key_first($labels);

        return view('assessment.recap.index', [
            'periods' => $periods,
            'period' => $period,
            'running' => $running,
            'labels' => $labels,
            'selected' => $selected,
            'book' => $selected ? Gradebook::forAssignment($selected) : null,
        ]);
    }

    /** Simpan nilai UTS dan UAS. Hanya untuk periode yang sedang berjalan. */
    public function storeExams(Request $request, int $assignment): RedirectResponse
    {
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request)), 403);

        $rule = ['nullable', 'numeric', 'between:0,100'];
        $data = $request->validate(
            ['uts' => ['array'], 'uas' => ['array'], 'uts.*' => $rule, 'uas.*' => $rule],
            ['uts.*.between' => 'Nilai UTS harus 0 sampai 100.', 'uas.*.between' => 'Nilai UAS harus 0 sampai 100.']
        );

        $studentIds = DB::table('class_members as cm')
            ->join('teaching_assignments as ta', 'ta.class_id', '=', 'cm.class_id')
            ->where('ta.id', $assignment)
            ->pluck('cm.student_id');

        DB::transaction(function () use ($studentIds, $assignment, $data) {
            foreach ($studentIds as $studentId) {
                $uts = $data['uts'][$studentId] ?? null;
                $uas = $data['uas'][$studentId] ?? null;
                $key = ['teaching_assignment_id' => $assignment, 'student_id' => $studentId];

                if ($uts === null && $uas === null) {
                    ExamScore::where($key)->delete();
                } else {
                    ExamScore::updateOrCreate($key, ['uts' => $uts, 'uas' => $uas]);
                }
            }
        });

        return back()->with('status', 'Nilai UTS dan UAS disimpan.');
    }
}
