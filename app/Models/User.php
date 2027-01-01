<?php

namespace App\Models;

use App\Authorization\RoleSource;
use App\Authorization\UnitHierarchy;
use App\Enums\Ability;
use App\Enums\Accent;
use App\Enums\ActivityType;
use App\Enums\ApplicationOutcome;
use App\Enums\Position;
use App\Enums\Rank;
use App\Enums\Role;
use App\Enums\UnitLevel;
use App\Settings\UserSettings;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Kirschbaum\Commentions\Contracts\Commenter;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'settings',
    'developer',
    'member_id',
    'pending_division_id',
    'discord_id',
    'discord_username',
    'discord_avatar',
    'date_of_birth',
    'forum_password',
])]
#[Hidden([
    'password',
    'remember_token',
    'forum_password',
])]
class User extends Authenticatable implements Commenter, FilamentUser, HasAvatar
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    public array $defaultSettings = [
        'ticket_notifications' => true,
        'disable_animations'   => false,
        'mobile_nav_side'      => 'left',
        'theme'                => 'dark',
        'accent'               => 'crimson',
    ];

    protected $casts = [
        'developer'      => 'boolean',
        'settings'       => 'json',
        'last_login_at'  => 'datetime',
        'date_of_birth'  => 'date',
        'forum_password' => 'encrypted',
        'role'           => Role::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $user) {
            $user->settings = $user->defaultSettings;
        });

        static::deleting(function (self $user) {
            DivisionApplication::where('user_id', $user->id)->get()->each->close(ApplicationOutcome::Removed);
        });
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function accent(): Accent
    {
        return Accent::tryFrom((string) $this->settings()->get('accent')) ?? Accent::CRIMSON;
    }

    public function getSettingsAttribute($value): array
    {
        $stored = is_string($value) ? json_decode($value, true) : ($value ?? []);

        return array_merge($this->defaultSettings, $stored);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function pendingDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'pending_division_id');
    }

    public function divisionApplication(): HasOne
    {
        return $this->hasOne(DivisionApplication::class);
    }

    public function division(): HasOneThrough
    {
        return $this->hasOneThrough(Division::class, Member::class, 'id', 'id', 'member_id', 'division_id');
    }

    public function activity(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function grantedAbilities(): HasMany
    {
        return $this->hasMany(UserAbility::class);
    }

    #[Scope]
    protected function admins($query): void
    {
        $query->whereRole(Role::ADMIN)->orderBy('name', 'ASC');
    }

    #[Scope]
    protected function pendingDiscord($query): void
    {
        $query->whereNotNull('discord_id')->whereNull('member_id');
    }

    public function hasMember(): bool
    {
        return $this->member_id !== null;
    }

    public function isPendingRegistration(): bool
    {
        return $this->discord_id !== null && $this->member_id === null;
    }

    public function isRole(string|array|Role $role): bool
    {
        $userRole = app(RoleSource::class)->effectiveRole($this);

        if (! $userRole) {
            return false;
        }

        if ($role instanceof Role) {
            return $userRole === $role;
        }

        $items = is_array($role) ? $role : [$role];
        $slugs = array_map(fn ($r) => $r instanceof Role ? $r->slug() : $r, $items);

        return in_array($userRole->slug(), $slugs, true);
    }

    public function getRole(): ?Role
    {
        return Role::tryFrom($this->role->value);
    }

    public function getEffectiveRole(): ?Role
    {
        if ($this->isImpersonatingRole()) {
            return Role::tryFrom(session('impersonatingRole'));
        }

        return $this->getRole();
    }

    public function isImpersonatingRole(): bool
    {
        return session('impersonatingRole') !== null && $this->is(auth()->user());
    }

    public function isMember(): bool
    {
        return $this->member?->position === Position::MEMBER;
    }

    public function isDivisionLeader(): bool
    {
        return in_array($this->member?->position, [
            Position::COMMANDING_OFFICER,
            Position::EXECUTIVE_OFFICER,
        ], true);
    }

    public function isDeveloper(): bool
    {
        return (bool) $this->developer && ! $this->isImpersonatingRole();
    }

    public function assignRole(Role|string|int $role): void
    {
        $roleEnum = match (true) {
            $role instanceof Role => $role,
            is_string($role)      => Role::fromSlug($role),
            is_int($role)         => Role::tryFrom($role),
        };

        if ($roleEnum) {
            $this->role = $roleEnum;
            $this->save();
        }
    }

    public function settings(): UserSettings
    {
        return new UserSettings($this->settings, $this);
    }

    public function getNameAttribute($value): string
    {
        return ucfirst($value);
    }

    public function getCommenterName(): string
    {
        return $this->member?->present()->rankName() ?? $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->member?->getDiscordAvatarUrl();
    }

    public function getDiscordAvatarUrl(): ?string
    {
        if (! $this->discord_id) {
            return null;
        }

        if ($this->discord_avatar) {
            return sprintf('https://cdn.discordapp.com/avatars/%s/%s.png?size=64', $this->discord_id, $this->discord_avatar);
        }

        if ($url = $this->divisionApplication?->discordAvatarUrl()) {
            return $url;
        }

        return sprintf('https://cdn.discordapp.com/embed/avatars/%d.png', abs((int) $this->discord_id >> 22) % 6);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        $panelId = $panel->getId();

        $panelToAbility = [
            'mod'   => Ability::AccessModPanel,
            'admin' => Ability::AccessAdminPanel,
        ];

        if (isset($panelToAbility[$panelId])) {
            return $this->can($panelToAbility[$panelId]);
        }

        return false;
    }

    public function recordActivity(ActivityType $type, mixed $related, array $properties = []): mixed
    {
        if (! method_exists($related, 'recordActivity')) {
            throw new InvalidArgumentException($related::class . ' does not support activity recording.');
        }

        return $related->recordActivity($type, $properties);
    }

    public static function autoApprovedTimestampForRank(
        string $targetRank,
        Member $member,
        bool $asBoolean = false
    ): bool|null|Carbon {
        $user       = auth()->user();
        $targetRank = Rank::from($targetRank);

        // CmdSgt+ authority on Sergeant+ approvals
        if ($user->member->rank->value >= Rank::COMMAND_SERGEANT->value
            && $targetRank->value >= Rank::SERGEANT->value) {
            return $asBoolean ? true : now();
        }

        // Admins can auto-approve for ranks up to Corporal
        if ($user->can(Ability::AutoApproveJuniorPromotions) && $targetRank->value <= Rank::CORPORAL->value) {
            return $asBoolean ? true : now();
        }

        // Platoon Leaders may auto-approve within their own platoon, if the target rank is within their limit
        if (app(UnitHierarchy::class)->sharesLedUnit($user->member, $member, UnitLevel::Platoon)
            && $user->isWithinPlatoonLimit($targetRank, $user->division)) {
            return $asBoolean ? true : now();
        }

        // Division Leaders can auto-approve for ranks up to Corporal
        if ($user->isDivisionLeader() && $targetRank->value <= Rank::CORPORAL->value) {
            return $asBoolean ? true : now();
        }

        return $asBoolean ? false : null;
    }

    public static function findOrCreateForMember(Member $member, ?string $email = null): self
    {
        $user = self::where('member_id', $member->id)->first();

        if ($user) {
            if ($email && $user->email !== $email && ! self::where('email', $email)->exists()) {
                $user->update(['email' => $email]);
            }

            return $user;
        }

        $name = strtolower($member->name);
        if (self::where('name', $name)->exists()) {
            $name = $name . '_' . $member->clan_id;
        }

        try {
            return self::create([
                'name'      => $name,
                'email'     => self::resolveUniqueEmail($email, $member),
                'member_id' => $member->id,
                'role'      => Role::MEMBER,
            ]);
        } catch (UniqueConstraintViolationException) {
            return self::where('member_id', $member->id)->firstOrFail();
        }
    }

    public static function resolveUniqueEmail(?string $email, Member $member): string
    {
        if (! $email || self::where('email', $email)->exists()) {
            return $member->id . '@placeholder.local';
        }

        return $email;
    }

    public function isWithinPlatoonLimit(Rank $targetRank, $division): bool
    {
        return app(UnitHierarchy::class)->leadershipLevel($this) === UnitLevel::Platoon
            && $targetRank->value <= $division->maxPlatoonLeaderRank()->value;
    }
}
