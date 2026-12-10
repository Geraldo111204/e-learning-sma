<?php

namespace App\Http\Controllers\Student;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Support\AttendanceStats;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Siswa melakukan presensi sendiri saat guru membuka sesi. Rekap ada di modul terpisah. */
class PresenceController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);

        $ids = $this->myAssignmentIds($user->id);
        $labels = $this->assignmentLabels($ids);
        asort($labels);

        // Sesi hari ini per mapel; bila ada beberapa, yang nomor pertemuannya terbesar.
        $sessions = AttendanceSession::whereIn('teaching_assignment_id', $ids)
            ->whereDate('meeting_date', today())
            ->orderBy('meeting_number')
            ->get()
            ->keyBy('teaching_assignment_id');

        $records = AttendanceRecord::where('student_id', $user->id)
            ->whereIn('attendance_session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('attendance_session_id');

        return view('student.presence.index', [
            'labels' => $labels,
            'sessions' => $sessions,
            'records' => $records,
            'simulate' => (bool) config('attendance.simulate_location'),
            'radius' => (int) config('attendance.radius_m'),
            'statuses' => AttendanceStats::STATUSES,
        ]);
    }

    public function store(Request $request, AttendanceSession $session): RedirectResponse
    {
        $user = $this->student($request);

        abort_unless(in_array((int) $session->teaching_assignment_id, $this->myAssignmentIds($user->id), true), 403);

        if (! $session->is_open_for_students || ! $session->meeting_date->isToday()) {
            return back()->with('error', 'Presensi belum dibuka.');
        }

        $existing = AttendanceRecord::where('attendance_session_id', $session->id)->where('student_id', $user->id)->first();
        if ($existing) {
            return back()->with('error', $existing->source === 'siswa'
                ? 'Kamu sudah presensi di pertemuan ini.'
                : 'Kehadiranmu sudah dicatat guru: ' . (AttendanceStats::STATUSES[$existing->status] ?? $existing->status) . '.');
        }

        $distance = null;

        if ($session->mode === 'offline') {
            $request->validate([
                'sim' => ['nullable', 'in:sekolah,luar,gps'],
                'lat' => ['nullable', 'numeric', 'between:-90,90'],
                'lng' => ['nullable', 'numeric', 'between:-180,180'],
            ]);

            $school = [(float) config('attendance.school_lat'), (float) config('attendance.school_lng')];
            $sim = config('attendance.simulate_location') ? $request->input('sim', 'gps') : 'gps';

            if ($sim === 'sekolah') {
                [$lat, $lng] = [$school[0] + 0.0003, $school[1]]; // sekitar 33 m dari titik sekolah
            } elseif ($sim === 'luar') {
                [$lat, $lng] = [$school[0] + 0.045, $school[1]]; // sekitar 5 km dari sekolah
            } elseif ($request->filled(['lat', 'lng'])) {
                [$lat, $lng] = [(float) $request->input('lat'), (float) $request->input('lng')];
            } else {
                return back()->with('error', 'Lokasimu belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.');
            }

            $distance = Geo::distanceMeters($lat, $lng, $school[0], $school[1]);
            $radius = (int) config('attendance.radius_m');

            if ($distance > $radius) {
                return back()->with('error', "Presensi tatap muka hanya bisa dalam radius {$radius} m dari sekolah. Kamu sekitar " . number_format($distance, 0, ',', '.') . ' m dari sekolah.');
            }
        }

        $record = AttendanceRecord::firstOrCreate(
            ['attendance_session_id' => $session->id, 'student_id' => $user->id],
            ['status' => 'H', 'recorded_by' => $user->id, 'source' => 'siswa', 'checked_at' => now(), 'distance_m' => $distance]
        );

        if (! $record->wasRecentlyCreated) {
            return back()->with('error', 'Kamu sudah presensi di pertemuan ini.');
        }

        return back()->with('success', 'Presensi berhasil.');
    }
}
