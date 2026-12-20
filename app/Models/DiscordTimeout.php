<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DiscordTimeout extends Model
{
    protected $fillable = ['discord_id', 'until'];

    protected function casts(): array
    {
        return ['until' => 'datetime'];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('until', '>', now());
    }

    public function isActive(): bool
    {
        return $this->until->isFuture();
    }
}
