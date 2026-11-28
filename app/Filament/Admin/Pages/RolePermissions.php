<?php

namespace App\Filament\Admin\Pages;

use App\Authorization\PermissionManager;
use App\Enums\Ability;
use App\Enums\Role;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use UnitEnum;

class RolePermissions extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'Role permissions';

    protected static ?string $title = 'Role permissions';

    protected string $view = 'filament.admin.pages.role-permissions';

    protected Width|string|null $maxContentWidth = Width::Full;

    /** @var array<int, array<string, bool>> */
    public array $grants = [];

    /** @var array<int, array<string, bool>> */
    public array $saved = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ManagePermissions) ?? false;
    }

    /**
     * @return list<Role>
     */
    public static function roles(): array
    {
        return [Role::ADMIN, Role::SENIOR_LEADER, Role::OFFICER, Role::MEMBER];
    }

    public static function isLocked(Role $role, Ability $ability): bool
    {
        return $role === Role::ADMIN && $ability === Ability::ManagePermissions;
    }

    public function mount(): void
    {
        $this->load();
    }

    public function resetCell(int $role, string $ability): void
    {
        $roleEnum    = Role::from($role);
        $abilityEnum = Ability::from($ability);

        if (self::isLocked($roleEnum, $abilityEnum)) {
            return;
        }

        $this->grants[$role][$ability] = in_array($abilityEnum, app(PermissionManager::class)->defaultsFor($roleEnum), true);
    }

    public function discardChanges(): void
    {
        $this->grants = $this->saved;
    }

    public function unsavedChanges(): int
    {
        $count = 0;

        foreach ($this->grants as $role => $abilities) {
            foreach ($abilities as $ability => $granted) {
                if ((bool) $granted !== (bool) ($this->saved[$role][$ability] ?? false)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * @return array<string, array{granted: list<string>, removed: list<string>}>
     */
    public function changeSummary(): array
    {
        $summary = [];

        foreach (self::roles() as $role) {
            $granted = [];
            $removed = [];

            foreach (Ability::groups() as $abilities) {
                foreach ($abilities as $ability) {
                    $now    = (bool) ($this->grants[$role->value][$ability->value] ?? false);
                    $before = (bool) ($this->saved[$role->value][$ability->value] ?? false);

                    if ($now && ! $before) {
                        $granted[] = $ability->label();
                    } elseif ($before && ! $now) {
                        $removed[] = $ability->label();
                    }
                }
            }

            if ($granted !== [] || $removed !== []) {
                $summary[$role->getLabel()] = ['granted' => $granted, 'removed' => $removed];
            }
        }

        return $summary;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discard')
                ->label('Discard changes')
                ->color('gray')
                ->disabled(fn () => $this->unsavedChanges() === 0)
                ->action(fn () => $this->discardChanges()),
            Action::make('resetRole')
                ->label('Reset a role to defaults')
                ->color('gray')
                ->modalDescription('Restores every permission for the chosen role to its default. Unsaved changes for that role are discarded.')
                ->schema([
                    Select::make('role')
                        ->options(collect(self::roles())->mapWithKeys(fn (Role $role) => [$role->value => $role->getLabel()]))
                        ->required(),
                    Textarea::make('reason')->required()->maxLength(255),
                ])
                ->action(function (array $data) {
                    $role    = Role::from((int) $data['role']);
                    $changes = app(PermissionManager::class)->resetRole($role, auth()->user(), $data['reason']);
                    $this->load();

                    Notification::make()->success()->title("{$role->getLabel()} reset to defaults ({$changes} " . Str::plural('change', $changes) . ')')->send();
                }),
            Action::make('save')
                ->label(fn () => 'Save changes' . ($this->unsavedChanges() > 0 ? " ({$this->unsavedChanges()})" : ''))
                ->disabled(fn () => $this->unsavedChanges() === 0)
                ->modalHeading('Save permission changes')
                ->modalDescription('Review the changes below. Every change is recorded in the permissions audit log.')
                ->modalContent(fn () => view('filament.admin.pages.role-permissions-summary', ['summary' => $this->changeSummary()]))
                ->modalSubmitActionLabel('Save these changes')
                ->schema([Textarea::make('reason')->required()->maxLength(255)])
                ->action(function (array $data) {
                    $manager = app(PermissionManager::class);
                    $changes = 0;

                    foreach (self::roles() as $role) {
                        $abilities = collect($this->grants[$role->value] ?? [])
                            ->filter()
                            ->keys()
                            ->map(fn (string $value) => Ability::tryFrom($value))
                            ->filter()
                            ->values()
                            ->all();

                        $changes += $manager->setRoleAbilities($role, $abilities, auth()->user(), $data['reason']);
                    }

                    $this->load();

                    Notification::make()->success()->title("Saved {$changes} " . Str::plural('change', $changes))->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $manager  = app(PermissionManager::class);
        $defaults = collect(self::roles())->mapWithKeys(fn (Role $role) => [
            $role->value => collect($manager->defaultsFor($role))->map->value->all(),
        ])->all();

        return [
            'roles'    => self::roles(),
            'groups'   => Ability::groups(),
            'defaults' => $defaults,
        ];
    }

    private function load(): void
    {
        $manager = app(PermissionManager::class);

        $this->grants = collect(self::roles())->mapWithKeys(function (Role $role) use ($manager) {
            $current = collect($manager->abilitiesFor($role))->map->value->all();

            return [$role->value => collect(Ability::cases())->mapWithKeys(fn (Ability $ability) => [
                $ability->value => in_array($ability->value, $current, true) || self::isLocked($role, $ability),
            ])->all()];
        })->all();

        $this->saved = $this->grants;
    }
}
