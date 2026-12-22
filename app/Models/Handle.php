<?php

namespace App\Models;

use App\Models\Handle\HasCustomAttributes;
use App\Support\Steam\SteamIdParser;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

#[Unguarded]
class Handle extends Model
{
    use HasCustomAttributes;
    use HasFactory;

    public const STEAM_PROFILE = 'steam_profile';

    protected $casts = [
        'visible' => 'boolean',
        'enabled' => 'boolean',
    ];

    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Whether a handle value satisfies this type's format, if one is set.
     * A blank value or a type without a regex is always considered valid —
     * required-ness is a separate concern handled by the caller's rules.
     */
    #[Scope]
    protected function selectable(Builder $query, iterable $includeIds = []): void
    {
        $query->where(fn (Builder $q) => $q->where('enabled', true)->orWhereIn('id', collect($includeIds)))
            ->orderBy('label');
    }

    public function messageTag(): string
    {
        return Str::slug((string) $this->type, '_');
    }

    public function selectLabel(): string
    {
        return $this->enabled ? $this->label : "{$this->label} (disabled)";
    }

    public function matches(?string $value): bool
    {
        if (! $this->regex || $value === null || $value === '') {
            return true;
        }

        return @preg_match($this->regex, $value) === 1;
    }

    /**
     * @return array{source: string, flags: string}|null
     */
    public function clientPattern(): ?array
    {
        if (! $this->regex || $this->type === self::STEAM_PROFILE) {
            return null;
        }

        if (! preg_match('/^([^a-zA-Z0-9\\\\\s])(.*)\1([a-zA-Z]*)$/s', $this->regex, $parts)) {
            return null;
        }

        [, , $source, $flags] = $parts;

        if (array_diff(str_split($flags), ['i', 'u'])) {
            return null;
        }

        if (preg_match('/\(\?[^:]|\\\\[GKRXhHvVQEBN]|[*+?}]\+/', $source)) {
            return null;
        }

        return [
            'source' => str_replace(['\\z', '\\Z', '\\A'], ['$', '$', '^'], $source),
            'flags'  => $flags,
        ];
    }

    public function normalize(?string $value): ?string
    {
        if ($value === null || $this->type !== self::STEAM_PROFILE) {
            return $value;
        }

        return SteamIdParser::parse($value)->steamId ?? trim($value);
    }
}
