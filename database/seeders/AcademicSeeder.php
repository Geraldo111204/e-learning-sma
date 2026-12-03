<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AcademicSeeder extends Seeder
{
    public function run(): void
    {
        $teacher = User::where('email', 'guru@sekolah.test')->first();

        if (! $teacher) {
            $this->command?->warn('Akun guru belum ada. Jalankan UserSeeder dulu.');

            return;
        }

        $year = AcademicYear::firstOrCreate(
            ['name' => '2026/2027'],
            ['start_date' => '2026-07-13', 'end_date' => '2027-06-26', 'is_active' => true]
        );

        $subjects = [];
        foreach ([
            'MTK' => 'Matematika',
            'BIN' => 'Bahasa Indonesia',
            'BIG' => 'Bahasa Inggris',
            'FIS' => 'Fisika',
            'KIM' => 'Kimia',
        ] as $code => $name) {
            $subjects[$code] = Subject::firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $classes = [];
        foreach ([10 => 'X-1', 11 => 'XI-1', 12 => 'XII-1'] as $grade => $name) {
            $classes[$name] = Classroom::firstOrCreate(
                ['academic_year_id' => $year->id, 'name' => $name],
                ['grade_level' => $grade]
            );
        }

        $students = array_filter([User::where('email', 'siswa@sekolah.test')->first()]);

        foreach ([
            ['Budi Santoso', 'budi@sekolah.test'],
            ['Citra Lestari', 'citra@sekolah.test'],
            ['Dewi Anggraini', 'dewi@sekolah.test'],
            ['Eko Prasetyo', 'eko@sekolah.test'],
        ] as [$name, $email]) {
            $students[] = User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'role' => 'siswa', 'is_active' => true, 'password' => Hash::make('password')]
            );
        }

        foreach ($students as $student) {
            ClassMember::firstOrCreate([
                'class_id' => $classes['X-1']->id,
                'student_id' => $student->id,
            ]);
        }

        foreach ([['MTK', 'X-1'], ['BIN', 'X-1'], ['MTK', 'XI-1']] as [$code, $className]) {
            TeachingAssignment::firstOrCreate([
                'teacher_id' => $teacher->id,
                'class_id' => $classes[$className]->id,
                'subject_id' => $subjects[$code]->id,
            ]);
        }
    }
}