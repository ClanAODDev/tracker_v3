<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\HandleResource\Pages\CreateHandle;
use App\Filament\Admin\Resources\HandleResource\Pages\EditHandle;
use App\Filament\Admin\Resources\HandleResource\Pages\ListHandles;
use App\Models\Handle;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class HandleResource extends Resource
{
    protected static ?string $model = Handle::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|\UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Handle type')
                    ->description('The game or platform this handle belongs to.')
                    ->schema([
                        TextInput::make('label')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, Get $get, Set $set, ?string $old, ?string $state): void {
                                if ($operation !== 'create') {
                                    return;
                                }

                                if (filled($get('type')) && $get('type') !== Str::slug((string) $old, '_')) {
                                    return;
                                }

                                $set('type', Str::slug((string) $state, '_'));
                            }),
                        TextInput::make('type')
                            ->required()
                            ->maxLength(255),
                        Toggle::make('enabled')
                            ->default(true)
                            ->helperText('Disabled types are hidden from the self-service and member-edit handle pickers, but any values already saved against them are unaffected.')
                            ->columnSpanFull(),
                        TextInput::make('url')
                            ->label('Profile URL prefix')
                            ->afterStateHydrated(fn (TextInput $component, $state) => $component->state(self::trimUrl($state)))
                            ->mutateStateForValidationUsing(fn ($state) => self::trimUrl($state))
                            ->dehydrateStateUsing(fn ($state) => self::trimUrl($state))
                            ->url()
                            ->prefixIcon('heroicon-o-link')
                            ->placeholder('https://steamcommunity.com/profiles/')
                            ->columnSpanFull(),
                        Textarea::make('comments')
                            ->maxLength(255)
                            ->rows(2)
                            ->columnSpanFull()
                            ->default(null),
                    ])
                    ->columns(2),

                Section::make('Validation')
                    ->description('Optionally enforce a format for values members enter for this handle type.')
                    ->schema([
                        Select::make('regex_preset')
                            ->label('Quick pattern')
                            ->placeholder('Choose a common format to fill in below...')
                            ->options(collect(self::regexPresets())->map(fn (array $preset) => $preset['label'])->all())
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                $preset = self::regexPresets()[$state] ?? null;

                                if (! $preset) {
                                    return;
                                }

                                $set('regex', $preset['regex']);
                                $set('regex_hint', $preset['hint']);
                            })
                            ->columnSpanFull(),
                        TextInput::make('regex')
                            ->label('Validation regex')
                            ->helperText('Optional PCRE pattern a handle value must match, e.g. /^[0-9]+$/ for a numeric-only ID. Leave blank to allow any format.')
                            ->rule(static fn (): Closure => static function (string $attribute, $value, Closure $fail): void {
                                if ($value !== null && $value !== '' && @preg_match($value, '') === false) {
                                    $fail('Enter a valid PCRE pattern, e.g. /^[0-9]+$/.');
                                }
                            })
                            ->maxLength(255),
                        TextInput::make('regex_hint')
                            ->label('Format hint')
                            ->helperText('Shown to members when their value does not match the pattern above, e.g. "Steam ID must be numeric".')
                            ->maxLength(255),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * @return array<string, array{label: string, regex: string, hint: string}>
     */
    private static function regexPresets(): array
    {
        return [
            'steam' => [
                'label' => 'SteamID64',
                'regex' => '/^7656119[0-9]{10}$/',
                'hint'  => 'Enter your 17-digit SteamID64 or steamcommunity.com/profiles link. Use Tools → Steam Vanity URL → ID to look up a custom URL.',
            ],
            'discord' => [
                'label' => 'Discord username',
                'regex' => '/^[a-z0-9_.]{2,32}$/',
                'hint'  => 'Discord usernames are lowercase letters, numbers, underscores, and periods (2-32 characters).',
            ],
            'xbox' => [
                'label' => 'Xbox Gamertag',
                'regex' => '/^[A-Za-z0-9 ]{1,15}$/',
                'hint'  => 'Xbox Gamertags are 1-15 characters (letters, numbers, spaces).',
            ],
            'psn' => [
                'label' => 'PlayStation Network ID',
                'regex' => '/^[A-Za-z][A-Za-z0-9_-]{2,15}$/',
                'hint'  => 'PSN IDs start with a letter and are 3-16 characters (letters, numbers, hyphens, underscores).',
            ],
            'epic' => [
                'label' => 'Epic Games display name',
                'regex' => '/^[A-Za-z0-9]{3,16}$/',
                'hint'  => 'Epic display names are 3-16 alphanumeric characters.',
            ],
            'riot' => [
                'label' => 'Riot ID (Name#TAG)',
                'regex' => '/^.{3,16}#[A-Za-z0-9]{3,5}$/',
                'hint'  => 'Riot ID must be in the form Name#TAG.',
            ],
            'battlenet' => [
                'label' => 'Battle.net BattleTag',
                'regex' => '/^\p{L}[\p{L}\p{N}]{2,11}#[0-9]{4,8}$/u',
                'hint'  => 'BattleTag must be in the form Name#1234.',
            ],
            'numeric' => [
                'label' => 'Numeric only',
                'regex' => '/^[0-9]+$/',
                'hint'  => 'Must be numeric only.',
            ],
            'alnum' => [
                'label' => 'Letters and numbers only',
                'regex' => '/^[A-Za-z0-9]+$/',
                'hint'  => 'Must be letters and numbers only, no spaces or symbols.',
            ],
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->searchable(),
                ToggleColumn::make('enabled')
                    ->sortable(),
                TextColumn::make('regex')
                    ->label('Validation regex')
                    ->placeholder('None')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('comments')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('enabled'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListHandles::route('/'),
            'create' => CreateHandle::route('/create'),
            'edit'   => EditHandle::route('/{record}/edit'),
        ];
    }

    private static function trimUrl(mixed $state): mixed
    {
        if (! is_string($state)) {
            return $state;
        }

        $trimmed = preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', $state);

        return $trimmed === '' ? null : $trimmed;
    }
}
