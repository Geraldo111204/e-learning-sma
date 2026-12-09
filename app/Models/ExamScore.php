<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamScore extends Model
{
    protected $fillable = ['teaching_assignment_id', 'student_id', 'uts', 'uas'];
}
