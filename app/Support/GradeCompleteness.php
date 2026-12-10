<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Notice;
use App\Models\QuizAttempt;
use App\Models\TeachingAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber kebenaran "nilai lengkap" per penugasan mengajar.
 * Lengkap bila: bobot tersimpan (total 100), semua siswa aktif punya UTS dan UAS,
 * tidak ada tugas terpublikasi yang belum dinilai, tidak ada essay belum dinilai,
 * dan tidak ada percobaan quiz kedaluwarsa yang belum ditutup.
 */
class GradeCompleteness
{
    /** Jeda minimal antar pengingat ke guru yang sama (jam). */
    public const REMIND_HOURS = 12;

    /** Jumlah kriteria yang dinilai (untuk persentase). */
    private const CRITERIA = 5;

    /** Laporan untuk tahun ajaran aktif pada semester yang sedang berjalan. */
    public static function forActive(): Collection
    {
        $year = Period::active();

        return $year ? self::forPeriod($year, (int) $year->active_semester) : collect();
    }

    /**
     * Laporan per penugasan mengajar pada satu semester di satu tahun ajaran.
     * Setiap item: ta_id, teacher_id, teacher_name, class_id, class_name, subject_name,
     * students, issues [key, label, count, url], issue_total, complete, percent.
     */
    public static function forPeriod(AcademicYear $year, int $semester, ?int $teacherId = null): Collection
    {
        $tas = TeachingAssignment::query()
            ->where('semester', $semester)
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
            ->with(['teacher:id,name', 'classroom:id,name,grade_level', 'subject:id,name,code'])
            ->get();

        if ($tas->isEmpty()) {
            return collect();
        }

        $ids = $tas->pluck('id')->all();
        $classIds = $tas->pluck('class_id')->unique()->all();

        // Siswa aktif per kelas.
        $students = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->whereIn('cm.class_id', $classIds)
            ->where('u.is_active', true)
            ->get(['cm.class_id', 'cm.student_id'])
            ->groupBy('class_id')
            ->map(fn ($rows) => $rows->pluck('student_id')->map(fn ($v) => (int) $v)->all());

        $weights = GradingWeight::whereIn('teaching_assignment_id', $ids)->get()->keyBy('teaching_assignment_id');

        $exams = ExamScore::whereIn('teaching_assignment_id', $ids)->get()
            ->groupBy('teaching_assignment_id')
            ->map(fn ($rows) => $rows->keyBy('student_id'));

        $ungraded = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->whereIn('a.teaching_assignment_id', $ids)
            ->where('a.is_published', true)
            ->whereNull('s.graded_at')
            ->get(['a.teaching_assignment_id as ta', 's.student_id'])
            ->groupBy('ta');

        $essays = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->whereIn('q.teaching_assignment_id', $ids)
            ->whereNotNull('qa.submitted_at')
            ->whereNull('qa.score')
            ->get(['q.teaching_assignment_id as ta', 'qa.student_id'])
            ->groupBy('ta');

        $expired = QuizAttempt::whereNull('submitted_at')
            ->whereHas('quiz', fn ($q) => $q->whereIn('teaching_assignment_id', $ids))
            ->with('quiz')
            ->get()
            ->filter(fn ($attempt) => $attempt->quiz && QuizFinalizer::isExpired($attempt, $attempt->quiz))
            ->groupBy(fn ($attempt) => $attempt->quiz->teaching_assignment_id);

        $countActive = fn ($rows, array $active) => $rows === null
            ? 0
            : $rows->filter(fn ($row) => isset($active[(int) $row->student_id]))->count();

        $reports = $tas->map(function (TeachingAssignment $ta) use ($students, $weights, $exams, $ungraded, $essays, $expired, $countActive) {
            $active = array_flip($students->get($ta->class_id, []));

            $weight = $weights->get($ta->id);
            $weightOk = $weight && ((int) $weight->assignment_weight + (int) $weight->quiz_weight
                + (int) $weight->uts_weight + (int) $weight->uas_weight) === 100;

            $examRows = $exams->get($ta->id, collect());
            $missingExams = 0;
            foreach (array_keys($active) as $studentId) {
                $row = $examRows->get($studentId);
                if (! $row || $row->uts === null || $row->uas === null) {
                    $missingExams++;
                }
            }

            $ungradedCount = $countActive($ungraded->get($ta->id), $active);
            $essayCount = $countActive($essays->get($ta->id), $active);
            $expiredCount = $countActive($expired->get($ta->id), $active);

            $issues = [];

            if (! $weightOk) {
                $issues[] = [
                    'key' => 'weights', 'count' => 1,
                    'label' => 'Bobot nilai belum disimpan (total harus 100%)',
                    'url' => route('teacher.weights.index', [], false),
                ];
            }
            if ($missingExams > 0) {
                $issues[] = [
                    'key' => 'exams', 'count' => $missingExams,
                    'label' => $missingExams . ' siswa belum punya nilai UTS atau UAS',
                    'url' => route('teacher.recap.index', ['ta' => $ta->id], false),
                ];
            }
            if ($ungradedCount > 0) {
                $issues[] = [
                    'key' => 'submissions', 'count' => $ungradedCount,
                    'label' => $ungradedCount . ' pengumpulan tugas belum dinilai',
                    'url' => route('teacher.assignments.index', [], false),
                ];
            }
            if ($essayCount > 0) {
                $issues[] = [
                    'key' => 'essays', 'count' => $essayCount,
                    'label' => $essayCount . ' jawaban quiz essay belum dinilai',
                    'url' => route('teacher.quizzes.index', [], false),
                ];
            }
            if ($expiredCount > 0) {
                $issues[] = [
                    'key' => 'expired', 'count' => $expiredCount,
                    'label' => $expiredCount . ' percobaan quiz kedaluwarsa belum ditutup',
                    'url' => route('teacher.quizzes.index', [], false),
                ];
            }

            return [
                'ta_id' => (int) $ta->id,
                'teacher_id' => (int) $ta->teacher_id,
                'teacher_name' => $ta->teacher->name,
                'class_id' => (int) $ta->class_id,
                'class_name' => $ta->classroom->name,
                'subject_name' => $ta->subject->name,
                'students' => count($active),
                'issues' => $issues,
                'issue_total' => (int) array_sum(array_column($issues, 'count')),
                'complete' => $issues === [],
                'percent' => (int) round(((self::CRITERIA - count($issues)) / self::CRITERIA) * 100),
            ];
        });

        return $reports
            ->sortBy(fn ($r) => sprintf('%s|%s|%s', $r['teacher_name'], $r['class_name'], $r['subject_name']))
            ->values();
    }

    /** Ringkasan: total, lengkap, belum lengkap, ok (semua lengkap), persentase rata-rata. */
    public static function summary(Collection $reports): array
    {
        $total = $reports->count();
        $complete = $reports->where('complete', true)->count();

        return [
            'total' => $total,
            'complete' => $complete,
            'incomplete' => $total - $complete,
            'ok' => $total === $complete,
            'percent' => $total > 0 ? (int) round($reports->avg('percent')) : 100,
        ];
    }

    /** Kelompokkan laporan per guru. */
    public static function byTeacher(Collection $reports): Collection
    {
        return $reports->groupBy('teacher_id')->map(function ($items, $teacherId) {
            $incomplete = $items->where('complete', false);

            return [
                'teacher_id' => (int) $teacherId,
                'teacher_name' => $items->first()['teacher_name'],
                'items' => $items->values(),
                'total' => $items->count(),
                'incomplete' => $incomplete->count(),
                'issue_total' => (int) $incomplete->sum('issue_total'),
                'complete' => $incomplete->isEmpty(),
            ];
        })->sortBy('teacher_name')->values();
    }

    /** Waktu pengingat terakhir per guru: [teacher_id => Carbon]. */
    public static function lastReminders(array $teacherIds): Collection
    {
        if ($teacherIds === []) {
            return collect();
        }

        return Notice::where('type', 'grade_reminder')
            ->whereIn('recipient_id', $teacherIds)
            ->selectRaw('recipient_id, MAX(created_at) as last_at')
            ->groupBy('recipient_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->recipient_id => Carbon::parse($row->last_at)]);
    }

    /** Benar bila pengingat terakhir masih dalam jeda 12 jam. */
    public static function remindedRecently(?Carbon $lastAt): bool
    {
        return $lastAt !== null && $lastAt->gt(now()->subHours(self::REMIND_HOURS));
    }

    /** Paket data siap pakai untuk panel admin (tahun ajaran dan semester aktif). */
    public static function panel(): array
    {
        $reports = self::forActive();
        $groups = self::byTeacher($reports);

        return [
            'reports' => $reports,
            'summary' => self::summary($reports),
            'groups' => $groups,
            'last' => self::lastReminders($groups->pluck('teacher_id')->all()),
        ];
    }

    /** Judul dan isi pemberitahuan untuk satu kelompok guru. */
    public static function reminder(array $group): array
    {
        $lines = [];

        foreach ($group['items'] as $item) {
            if ($item['complete']) {
                continue;
            }

            $lines[] = $item['subject_name'] . ' ' . $item['class_name'] . ':';
            foreach ($item['issues'] as $issue) {
                $lines[] = '- ' . $issue['label'];
            }
        }

        return [
            'title' => 'Lengkapi nilai sebelum akhir semester',
            'body' => "Nilai berikut perlu dilengkapi:\n" . implode("\n", $lines),
        ];
    }

    /** Pesan penolakan kenaikan kelas yang menyebut guru dan mapel yang belum lengkap. */
    public static function blockMessage(Collection $groups): string
    {
        $incomplete = $groups->where('complete', false);

        $parts = $incomplete->take(6)->map(function ($group) {
            $list = collect($group['items'])->where('complete', false)
                ->map(fn ($item) => $item['subject_name'] . ' ' . $item['class_name'])
                ->implode(', ');

            return $group['teacher_name'] . ' (' . $list . ')';
        })->implode('; ');

        $more = $incomplete->count() - 6;

        return 'Kenaikan kelas ditolak, nilai belum lengkap: ' . $parts
            . ($more > 0 ? ' dan ' . $more . ' guru lainnya' : '') . '.';
    }
}
