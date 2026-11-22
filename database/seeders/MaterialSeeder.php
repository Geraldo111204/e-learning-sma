<?php

namespace Database\Seeders;

use App\Models\Material;
use Illuminate\Database\Seeder;

class MaterialSeeder extends Seeder
{
    // GANTI ID INI kalau video tidak muncul / mau pakai video lain (ID 11 karakter dari link YouTube)
    private const VIDEO = [
        1 => 'QnQe0xW_JY4',
        2 => 'QnQe0xW_JY4',
        3 => 'QnQe0xW_JY4',
        4 => 'QnQe0xW_JY4',
        5 => 'QnQe0xW_JY4',
        6 => 'QnQe0xW_JY4',
    ];

    private function f(int $ta, int $m, string $title, string $desc, string $name, int $kb): array
    {
        return [
            'teaching_assignment_id' => $ta, 'meeting_number' => $m, 'title' => $title,
            'description' => $desc, 'material_type' => 'file',
            'file_path' => 'materials/' . $name, 'file_name' => $name, 'file_size' => $kb,
        ];
    }

    private function v(int $ta, int $m, string $title, string $desc): array
    {
        return [
            'teaching_assignment_id' => $ta, 'meeting_number' => $m, 'title' => $title,
            'description' => $desc, 'material_type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=' . self::VIDEO[$ta],
        ];
    }

    public function run(): void
    {
        Material::truncate();

        $rows = [
            // 1 - English
            $this->f(1, 1, 'Present Tense Summary', 'Simple present and present continuous with examples.', 'present-tense-summary.pdf', 640),
            $this->v(1, 1, 'Video: Understanding Tenses', 'A short video explaining the basic tenses.'),
            $this->f(1, 2, 'Reading Passage: My Daily Routine', 'Read the text and answer the questions.', 'reading-daily-routine.docx', 220),
            $this->f(1, 3, 'Vocabulary List: School Life', '50 new words with their meanings.', 'vocab-school-life.pdf', 310),
            $this->v(1, 3, 'Video: Pronunciation Practice', 'Practice common English sounds.'),

            // 2 - Mathematics
            $this->f(2, 1, 'Linear Equations Slides', 'Introduction to linear equations in one variable.', 'linear-equations.pptx', 2100),
            $this->f(2, 2, 'Practice Set: Linear Equations', '20 practice problems with answer key.', 'practice-linear.pdf', 480),
            $this->v(2, 2, 'Video: Solving Linear Equations', 'Step-by-step worked examples.'),
            $this->f(2, 3, 'Functions and Graphs', 'Domain, range, and plotting basic functions.', 'functions-graphs.pdf', 1250),

            // 3 - Biology
            $this->f(3, 1, 'Introduction to Biology', 'What is life? Characteristics of living things.', 'intro-biology.pdf', 980),
            $this->v(3, 1, 'Video: Introduction to Biology', 'An overview of what biologists study.'),
            $this->f(3, 2, 'Cell Structure Slides', 'Organelles and their functions.', 'cell-structure.pptx', 3400),
            $this->v(3, 2, 'Video: Inside the Animal Cell', 'A visual tour of the cell.'),
            $this->f(3, 3, 'Photosynthesis Worksheet', 'Label the diagram and answer the questions.', 'photosynthesis-worksheet.pdf', 540),

            // 4 - Physics
            $this->f(4, 1, 'Motion in a Straight Line', 'Distance, displacement, speed, and velocity.', 'motion-straight-line.pdf', 870),
            $this->v(4, 1, 'Video: Speed vs Velocity', 'Clear differences with everyday examples.'),
            $this->f(4, 2, "Newton's Laws Summary", 'The three laws with real-life applications.', 'newton-laws.pptx', 2750),

            // 5 - Chemistry
            $this->f(5, 1, 'The Periodic Table', 'Groups, periods, and element properties.', 'periodic-table.pdf', 1500),
            $this->v(5, 1, 'Video: How the Periodic Table Works', 'Patterns in the periodic table.'),
            $this->f(5, 2, 'Chemical Bonding', 'Ionic, covalent, and metallic bonds.', 'chemical-bonding.pdf', 1100),

            // 6 - History
            $this->f(6, 1, 'Early Civilizations', 'Mesopotamia, Egypt, and the Indus Valley.', 'early-civilizations.pdf', 1900),
            $this->v(6, 1, 'Video: Ancient Civilizations', 'A quick overview of early societies.'),
            $this->f(6, 2, 'Timeline: Indonesian Independence', 'Key events from 1900 to 1945.', 'timeline-independence.docx', 380),
        ];

        foreach ($rows as $row) {
            Material::create($row);
        }
    }
}