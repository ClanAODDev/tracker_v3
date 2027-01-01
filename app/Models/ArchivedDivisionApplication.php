<?php

namespace App\Models;

use App\Enums\ApplicationOutcome;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class ArchivedDivisionApplication extends Model
{
    public $timestamps = false;

    protected $casts = [
        'responses'    => 'array',
        'outcome'      => ApplicationOutcome::class,
        'submitted_at' => 'datetime',
        'closed_at'    => 'datetime',
    ];

    public function daysOpen(): float
    {
        return $this->submitted_at->diffInDays($this->closed_at);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
