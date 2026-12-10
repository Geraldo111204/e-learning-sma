<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingWeight extends Model
{
    protected $table = 'grading_weights';

    protected $fillable = [
        'teaching_assignment_id', 'assignment_weight', 'quiz_weight',
        'uts_weight', 'uas_weight', 'count_missing_as_zero',
    ];

    protected function casts(): array
    {
        return ['count_missing_as_zero' => 'boolean'];
    }

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }
}
