<?php

namespace App\Http\Controllers\Student;

use App\Support\Gradebook;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GradeController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);

        [$periods, $period, $ids, $running] = Period::choose(
            $this->myAssignmentIds($user->id, false),
            $request->query('period')
        );

        $labels = $this->assignmentLabels($ids);
        asort($labels);

        $subjects = [];
        foreach ($labels as $id => $label) {
            $book = Gradebook::forAssignment($id);
            $subjects[] = [
                'label' => $label,
                'weights' => $book['weights'],
                'kkm' => $book['kkm'],
                'row' => $book['rows']->firstWhere('id', $user->id),
            ];
        }

        return view('assessment.student.grades', compact('periods', 'period', 'running', 'subjects'));
    }
}
