<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingWeight extends Model
{
    protected $table = 'grading_weights';

    protected $fillable = ['teaching_assignment_id', 'assignment_weight', 'quiz_weight', 'uts_weight', 'uas_weight'];

    // Model TeachingAssignment dibuat Aldo; relasi ini baru dipakai setelah modelnya ada.
    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }
}