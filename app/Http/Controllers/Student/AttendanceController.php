<?php

namespace App\Http\Controllers\Student;

use App\Support\AttendanceStats;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends StudentController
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

        $rows = AttendanceStats::rows($ids, null, null, [(int) $user->id]);
        $byTa = $rows->keyBy('ta_id');

        $meetings = $ids === [] ? collect() : DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('r.student_id', $user->id)
            ->whereIn('s.teaching_assignment_id', $ids)
            ->whereNotNull('s.closed_at')
            ->orderBy('s.meeting_number')
            ->selectRaw('s.teaching_assignment_id as ta_id, s.meeting_number, s.meeting_date, s.topic, r.status, r.note,
                (EXISTS (SELECT 1 FROM attendance_corrections ac WHERE ac.attendance_record_id = r.id)) as corrected')
            ->get()
            ->groupBy('ta_id');

        $subjects = [];
        foreach ($labels as $id => $label) {
            $row = $byTa->get($id);

            $subjects[] = [
                'label' => $label,
                'sum' => AttendanceStats::sum($row ? collect([$row]) : collect()),
                'meetings' => $meetings->get($id, collect()),
            ];
        }

        return view('student.attendance.index', [
            'periods' => $periods,
            'period' => $period,
            'running' => $running,
            'subjects' => $subjects,
            'overall' => AttendanceStats::sum($rows, (int) $user->id),
            'minPercent' => AttendanceStats::minPercent(),
            'maxAlpha' => AttendanceStats::maxAlpha(),
        ]);
    }
}
