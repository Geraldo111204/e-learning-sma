<?php

namespace App\Http\Controllers\Teacher;

use App\Models\ExamScore;
use App\Support\Gradebook;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /** Unduh rekap nilai satu kelas-mapel sebagai CSV (boleh untuk semua periode milik guru ini). */
    public function export(Request $request, int $assignment): StreamedResponse
    {
        $this->authorizeOwned($request, $assignment);

        $info = $this->info($assignment);
        $book = Gradebook::forAssignment($assignment);
        $kkm = (int) $book['kkm'];

        $num = fn ($v) => $v === null ? '' : number_format((float) $v, 2, ',', '');
        $name = 'nilai-' . Str::slug($info['subject'] . ' ' . $info['class'] . ' ' . $info['year'] . ' ' . Period::label($info['semester'])) . '.csv';

        $headers = ['No', 'Nama siswa', 'Tugas', 'Quiz', 'UTS', 'UAS', 'Nilai akhir', 'Predikat', 'KKM', 'Status KKM', 'Kelengkapan'];

        return response()->streamDownload(function () use ($book, $kkm, $num, $headers) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';', '"', '\\');

            foreach ($book['rows'] as $i => $row) {
                $s = $row['scores'];

                $line = [
                    $i + 1,
                    $row['name'],
                    $num($s['assignment']),
                    $num($s['quiz']),
                    $num($s['uts']),
                    $num($s['uas']),
                    $num($row['final']),
                    $row['predicate'] ?? '',
                    $kkm,
                    $row['final'] === null ? '-' : ($row['below_kkm'] ? 'Di bawah KKM' : 'Tuntas'),
                    $row['complete'] ? 'Lengkap' : 'Belum lengkap',
                ];

                fputcsv($out, array_map(fn ($v) => $this->cell($v), $line), ';', '"', '\\');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Halaman cetak rekap nilai (gaya khusus cetak, dibuka di tab baru). */
    public function print(Request $request, int $assignment): View
    {
        $this->authorizeOwned($request, $assignment);

        return view('assessment.recap.print', [
            'assignment' => $assignment,
            'info' => $this->info($assignment),
            'book' => Gradebook::forAssignment($assignment),
            'teacher' => $request->user()->name,
            'printedAt' => now(),
        ]);
    }

    /** Penugasan harus milik guru yang login (semua periode). */
    private function authorizeOwned(Request $request, int $assignment): void
    {
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request, false), true), 403);
    }

    private function info(int $id): array
    {
        $row = DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
            ->where('ta.id', $id)
            ->first(['s.name as subject', 'c.name as class', 'ay.name as year', 'ta.semester']);

        abort_unless($row, 404);

        return [
            'subject' => $row->subject,
            'class' => $row->class,
            'year' => $row->year,
            'semester' => (int) $row->semester,
        ];
    }

    /** Cegah rumus Excel (CSV injection) pada sel yang diawali karakter berbahaya. */
    private function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
