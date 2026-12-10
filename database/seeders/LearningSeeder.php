<?php

namespace Database\Seeders;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\GradingWeight;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Data contoh untuk materi, tugas, ujian, dan bobot nilai (memakai data akademik asli). */
class LearningSeeder extends Seeder
{
    private const VIDEO = 'QnQe0xW_JY4';

    public function run(): void
    {
        $teacher = User::where('email', 'guru@sekolah.test')->first();
        $class = Classroom::where('name', 'X-1')->orderByDesc('academic_year_id')->first();

        if (! $teacher || ! $class) {
            $this->command?->warn('Jalankan UserSeeder dan AcademicSeeder dulu.');

            return;
        }

        // Tambah beberapa penugasan agar contoh data lebih lengkap.
        foreach (['BIG', 'FIS', 'KIM'] as $code) {
            $subject = Subject::where('code', $code)->first();
            if ($subject) {
                TeachingAssignment::firstOrCreate([
                    'teacher_id' => $teacher->id,
                    'class_id' => $class->id,
                    'subject_id' => $subject->id,
                ]);
            }
        }

        $student = User::where('email', 'siswa@sekolah.test')->first();

        $assignments = TeachingAssignment::with('subject')
            ->where('teacher_id', $teacher->id)
            ->orderBy('id')
            ->get();

        foreach ($assignments as $index => $ta) {
            $this->seedMaterials($ta);
            $task = $this->seedTasks($ta);

            if ($index === 0) {
                $this->seedQuiz($ta);

                GradingWeight::firstOrCreate(
                    ['teaching_assignment_id' => $ta->id],
                    ['assignment_weight' => 40, 'quiz_weight' => 60]
                );

                if ($student && $task) {
                    $this->seedSubmission($task, $student);
                }
            }
        }
    }

    private function seedMaterials(TeachingAssignment $ta): void
    {
        if (Material::where('teaching_assignment_id', $ta->id)->exists()) {
            return;
        }

        $name = $ta->subject->name;

        $rows = [
            [1, 'Pengantar ' . $name, 'Ringkasan pertemuan pertama.', 'file'],
            [1, 'Video: Pengantar ' . $name, 'Video penjelasan singkat.', 'video'],
            [2, 'Latihan ' . $name, 'Soal latihan pertemuan kedua.', 'file'],
        ];

        foreach ($rows as $n => [$meeting, $title, $description, $type]) {
            $data = [
                'teaching_assignment_id' => $ta->id,
                'meeting_number' => $meeting,
                'title' => $title,
                'description' => $description,
                'material_type' => $type,
            ];

            if ($type === 'video') {
                $data['video_url'] = 'https://www.youtube.com/watch?v=' . self::VIDEO;
            } else {
                $path = 'materials/' . $ta->id . '/mat' . $n . '-pertemuan-' . $meeting . '.txt';
                Storage::disk(Material::DISK)->put($path, "Materi contoh: {$title}\n\nBerkas ini dibuat oleh seeder.");

                $data['file_path'] = $path;
                $data['file_name'] = 'pertemuan-' . $meeting . '-' . Str::slug($name) . '.txt';
                $data['file_size'] = 1;
            }

            Material::create($data);
        }
    }

    private function seedTasks(TeachingAssignment $ta): ?Assignment
    {
        $existing = Assignment::where('teaching_assignment_id', $ta->id)->orderBy('id')->first();
        if ($existing) {
            return $existing;
        }

        $name = $ta->subject->name;

        $task = Assignment::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Tugas 1: Latihan ' . $name,
            'instructions' => "Kerjakan latihan {$name}, lalu unggah jawabanmu.",
            'deadline_at' => now()->addDays(7),
            'is_published' => true,
        ]);

        Assignment::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Tugas 2: Proyek ' . $name,
            'instructions' => 'Draf tugas, belum dipublikasikan.',
            'deadline_at' => now()->addDays(21),
            'is_published' => false,
        ]);

        return $task;
    }

    private function seedQuiz(TeachingAssignment $ta): void
    {
        if (Quiz::where('teaching_assignment_id', $ta->id)->exists()) {
            return;
        }

        $quiz = Quiz::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Kuis 1: ' . $ta->subject->name,
            'description' => 'Kuis contoh dari seeder.',
            'start_at' => now()->subDay(),
            'end_at' => now()->addDays(30),
            'duration_minutes' => 30,
            'is_published' => true,
        ]);

        $bank = [
            ['2 + 3 = ...', ['4', '5', '6', '7'], 1],
            ['Hasil dari 10 x 3 adalah ...', ['20', '30', '40', '50'], 1],
            ['Campuran warna biru dan kuning menghasilkan ...', ['Hijau', 'Ungu', 'Oranye', 'Merah'], 0],
        ];

        foreach ($bank as $order => [$text, $options, $correct]) {
            $question = $quiz->questions()->create([
                'question_text' => $text,
                'sort_order' => $order + 1,
            ]);

            foreach ($options as $index => $option) {
                $question->options()->create([
                    'option_text' => $option,
                    'is_correct' => $index === $correct,
                ]);
            }
        }
    }

    private function seedSubmission(Assignment $task, User $student): void
    {
        if (Submission::where('assignment_id', $task->id)->where('student_id', $student->id)->exists()) {
            return;
        }

        $path = 'submissions/' . $task->id . '/seed01_jawaban-siswa.txt';
        Storage::disk('local')->put($path, 'Jawaban contoh siswa (dibuat oleh seeder).');

        Submission::create([
            'assignment_id' => $task->id,
            'student_id' => $student->id,
            'file_path' => $path,
            'note' => 'Contoh pengumpulan dari seeder.',
            'submitted_at' => now()->subHour(),
            'score' => 85,
            'feedback' => 'Bagus, pertahankan.',
            'graded_at' => now(),
        ]);
    }
}
