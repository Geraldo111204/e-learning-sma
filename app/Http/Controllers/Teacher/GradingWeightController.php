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
            'weights' => GradingWeight::whereIn('teaching_assignment_id', $ids)
                ->get()
                ->keyBy('teaching_assignment_id'),
        ]);
    }

    public function update(Request $request, int $assignment): RedirectResponse
    {
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request)), 403);

        $data = $request->validate([
            'assignment_weight' => ['required', 'integer', 'between:0,100'],
        ]);

        // Bobot ujian dihitung dari sisanya, jadi totalnya selalu tepat 100.
        GradingWeight::updateOrCreate(
            ['teaching_assignment_id' => $assignment],
            [
                'assignment_weight' => $data['assignment_weight'],
                'quiz_weight' => 100 - (int) $data['assignment_weight'],
            ]
        );

        return back()->with('status', 'Bobot nilai disimpan.');
    }
}