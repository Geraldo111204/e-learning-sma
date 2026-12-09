<?php

namespace App\Http\Controllers\Teacher;

use App\Models\GradingWeight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GradingWeightController extends TeacherController
{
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
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request)), 403);

        $rule = ['required', 'integer', 'between:0,100'];
        $data = $request->validate([
            'assignment_weight' => $rule,
            'quiz_weight' => $rule,
            'uts_weight' => $rule,
            'uas_weight' => $rule,
        ]);

        if (array_sum($data) !== 100 && array_sum(array_map('intval', $data)) !== 100) {
            return back()->withInput()->withErrors(['weight' => 'Total bobot harus tepat 100%.']);
        }

        GradingWeight::updateOrCreate(['teaching_assignment_id' => $assignment], $data);

        return back()->with('status', 'Bobot nilai disimpan.');
    }
}
