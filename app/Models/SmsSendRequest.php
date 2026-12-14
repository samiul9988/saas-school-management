<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsSendRequest extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'idempotency_key', 'recipients', 'message', 'context',
        'segments', 'credits_required', 'status', 'provider_reference', 'error', 'created_by',
    ];

    protected $casts = [
        'recipients' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
