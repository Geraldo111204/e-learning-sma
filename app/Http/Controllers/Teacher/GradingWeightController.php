<?php

namespace App\Http\Controllers\Teacher;

use App\Models\GradingWeight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class GradingWeightController extends TeacherController
{
    private const KEYS = ['assignment_weight', 'quiz_weight', 'uts_weight', 'uas_weight'];

    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.weights.index', [
            'labels' => $this->assignmentLabels($ids),
            'weights' => GradingWeight::whereIn('teaching_assignment_id', $ids)->get()->keyBy('teaching_assignment_id'),
        ]);
    }

    public function update(Request $request, int $assignment): RedirectResponse
    {
        // Harus milik guru ini (semua periode), tetapi hanya periode berjalan yang boleh diubah.
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request, false), true), 403);

        if (! in_array($assignment, $this->teachingAssignmentIds($request), true)) {
            return back()->with('error', 'Bobot nilai periode arsip tidak bisa diubah.');
        }

        $rule = ['required', 'integer', 'between:0,100'];
        $data = $request->validate([
            'assignment_weight' => $rule,
            'quiz_weight' => $rule,
            'uts_weight' => $rule,
            'uas_weight' => $rule,
            'count_missing_as_zero' => ['nullable', 'boolean'],
        ]);

        $weights = array_map('intval', Arr::only($data, self::KEYS));

        if (array_sum($weights) !== 100) {
            return back()->withInput()->withErrors(['weight' => 'Total bobot harus tepat 100%.']);
        }

        GradingWeight::updateOrCreate(
            ['teaching_assignment_id' => $assignment],
            $weights + ['count_missing_as_zero' => $request->boolean('count_missing_as_zero')]
        );

        return back()->with('status', 'Bobot nilai disimpan.');
    }
}
