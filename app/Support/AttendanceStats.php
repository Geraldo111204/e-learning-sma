<?php

namespace App\Support;

use App\Models\ClassMember;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hitungan kehadiran. Hanya sesi yang sudah DITUTUP yang dihitung,
 * penyebutnya adalah jumlah catatan siswa itu pada sesi tertutup.
 */
class AttendanceStats
{
    public const STATUSES = ['H' => 'Hadir', 'S' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpa'];

    public const BADGES = ['H' => 'badge-success', 'S' => 'badge-primary', 'I' => 'badge-warning', 'A' => 'badge-danger'];

    public static function minPercent(): int
    {
        return (int) config('attendance.min_percent', 75);
    }

    public static function maxAlpha(): int
    {
        return (int) config('attendance.max_alpha', 3);
    }

    public static function percent(int $hadir, int $total): ?float
    {
        return $total > 0 ? round($hadir / $total * 100, 1) : null;
    }

    public static function isRisk(?float $percent, int $alpha): bool
    {
        return ($percent !== null && $percent < self::minPercent()) || $alpha > self::maxAlpha();
    }

    /** Daftar anggota kelas (semua status akun), urut nama. */
    public static function members(int $classId): Collection
    {
        return User::whereIn('id', ClassMember::where('class_id', $classId)->select('student_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active']);
    }

    /**
     * Baris per (siswa, penugasan): student_id, ta_id, h, s, i, a, total.
     * $studentIds null = semua siswa; array kosong = tidak ada siswa.
     */
    public static function rows(array $taIds, ?string $from = null, ?string $to = null, ?array $studentIds = null): Collection
    {
        if ($taIds === [] || $studentIds === []) {
            return collect();
        }

        return DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->whereNotNull('s.closed_at')
            ->whereIn('s.teaching_assignment_id', $taIds)
            ->when($from, fn ($q) => $q->whereDate('s.meeting_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('s.meeting_date', '<=', $to))
            ->when($studentIds !== null, fn ($q) => $q->whereIn('r.student_id', $studentIds))
            ->groupBy('r.student_id', 's.teaching_assignment_id')
            ->selectRaw("r.student_id, s.teaching_assignment_id as ta_id,
                SUM(CASE WHEN r.status = 'H' THEN 1 ELSE 0 END) as h_n,
                SUM(CASE WHEN r.status = 'S' THEN 1 ELSE 0 END) as s_n,
                SUM(CASE WHEN r.status = 'I' THEN 1 ELSE 0 END) as i_n,
                SUM(CASE WHEN r.status = 'A' THEN 1 ELSE 0 END) as a_n,
                COUNT(*) as total")
            ->get()
            ->map(fn ($r) => (object) [
                'student_id' => (int) $r->student_id,
                'ta_id' => (int) $r->ta_id,
                'h' => (int) $r->h_n,
                's' => (int) $r->s_n,
                'i' => (int) $r->i_n,
                'a' => (int) $r->a_n,
                'total' => (int) $r->total,
            ]);
    }

    /** Jumlahkan sekumpulan baris menjadi satu ringkasan. */
    public static function sum(Collection $rows, int $studentId = 0): array
    {
        $h = (int) $rows->sum('h');
        $s = (int) $rows->sum('s');
        $i = (int) $rows->sum('i');
        $a = (int) $rows->sum('a');
        $total = (int) $rows->sum('total');
        $percent = self::percent($h, $total);

        return [
            'student_id' => $studentId,
            'h' => $h, 's' => $s, 'i' => $i, 'a' => $a,
            'total' => $total,
            'percent' => $percent,
            'risk' => self::isRisk($percent, $a),
        ];
    }

    /** Ringkasan per siswa (kunci: student_id). */
    public static function byStudent(Collection $rows): Collection
    {
        return $rows->groupBy('student_id')->map(fn ($group, $id) => self::sum($group, (int) $id));
    }

    public static function forStudent(int $studentId, array $taIds): array
    {
        return self::sum(self::rows($taIds, null, null, [$studentId]), $studentId);
    }
}
