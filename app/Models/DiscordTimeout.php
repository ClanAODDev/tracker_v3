<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscordTimeout extends Model
{
    protected $fillable = ['discord_id', 'until'];

    protected $casts = ['until' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'discord_id', 'discord_id');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('until', '>', now());
    }
}
