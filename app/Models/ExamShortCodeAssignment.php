<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamShortCodeAssignment extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id', 'school_class_id', 'exam_short_code_id', 'title', 'total_marks', 'pass_mark', 'acceptance',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function examShortCode(): BelongsTo
    {
        return $this->belongsTo(ExamShortCode::class);
    }
}
