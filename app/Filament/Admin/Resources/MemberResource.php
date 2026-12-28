<?php

namespace App\Filament\Admin\Resources;

use App\Enums\DiscordStatus;
use App\Enums\Position;
use App\Enums\Rank;
use App\Filament\Admin\Resources\MemberHasManyAwardsResource\RelationManagers\AwardsRelationManager;
use App\Filament\Admin\Resources\MemberResource\Pages\EditMember;
use App\Filament\Admin\Resources\MemberResource\Pages\ListMembers;
use App\Models\Division;
use App\Models\Member;
use App\Models\Unit;
use App\Services\BulkTransferService;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class MemberResource extends Resource
{
    protected static ?string $model = Member::class;

    protected static ?string $recordRouteKeyName = 'id';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'Members';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Section::make('Clan Data')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('clan_id')
                            ->required()
                            ->numeric(),
                        Select::make('rank')
                            ->options(Rank::class)
                            ->required(),
                        Select::make('position')
                            ->required()
                            ->options(Position::class),
                        Select::make('recruiter_member_id')
                            ->label('Recruiter')
                            ->relationship('recruiter', 'name')
                            ->searchable()
                            ->nullable(),
                        Select::make('division_id')
                            ->options(fn () => Division::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->label('Division')
                            ->disabledOn('edit')
                            ->helperText('Move members with a transfer in Operations')
                            ->required(),
                    ])->columns(),

                Section::make('Communications')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('discord')
                            ->maxLength(191)
                            ->default(null),
                        Select::make('last_voice_status')
                            ->options(DiscordStatus::class)
                            ->default(null),
                        TextInput::make('discord_id')
                            ->helperText('Discord snowflake ID — right-click a user in Discord → Copy User ID (requires Developer Mode).')
                            ->regex('/^\d{17,19}$/')
                            ->maxLength(19)
                            ->default(null),
                    ])->columns(),

                Section::make('Activity')
                    ->columnSpanFull()
                    ->schema([
                        DateTimePicker::make('last_voice_activity'),
                        DateTimePicker::make('last_activity'),
                    ])->columns(3),

                Section::make('Dates')
                    ->columnSpanFull()
                    ->schema([
                        DateTimePicker::make('join_date')->disabled()->helperText('Synced from the forums.'),
                        DateTimePicker::make('last_promoted_at'),
                        DateTimePicker::make('last_trained_at'),
                        Select::make('trainer_member_id')
                            ->label('Last Trained By')
                            ->searchable()
                            ->relationship('trainer', 'name'),
                        DateTimePicker::make('xo_at'),
                        DateTimePicker::make('co_at'),
                    ])->columns(3),

                Section::make('Forum Metadata')
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Flags')->schema([
                            Toggle::make('flagged_for_inactivity')->required(),
                            Toggle::make('privacy_flag')
                                ->required(),
                            Toggle::make('allow_pm')
                                ->required(),
                        ])->columns(3),

                        Section::make('Misc')->schema([
                            TextInput::make('posts')
                                ->required()
                                ->numeric()
                                ->default(0),
                            Textarea::make('groups')
                                ->formatStateUsing(fn (?array $state) => implode(', ', $state ?? []))
                                ->disabled(),
                        ])->columns(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('clan_id')
                    ->sortable(),
                TextColumn::make('rank')
                    ->sortable()
                    ->badge(),
                TextColumn::make('platoon.name')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('squad.name')
                    ->toggleable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('position')
                    ->toggleable()
                    ->sortable(),
                TextColumn::make('division.name')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('discord')
                    ->toggleable()
                    ->searchable(),
                TextColumn::make('last_voice_status')
                    ->toggleable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('discord_id')
                    ->toggleable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('flagged_for_inactivity')
                    ->boolean(),
                TextColumn::make('posts')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('privacy_flag')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('allow_pm')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('join_date')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_activity')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_voice_activity')
                    ->toggleable()
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_promoted_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_trained_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('trainer.name')
                    ->label('Last Trained By')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('xo_at')
                    ->label('Assigned XO')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('co_at')
                    ->label('Assigned CO')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('recruiter.name')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                SelectFilter::make('division')
                    ->relationship('division', 'name'),
                SelectFilter::make('platoon')
                    ->options(fn () => Unit::optionLabels(Unit::whereNull('parent_id')->orderBy('name')))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, $platoon) => $query
                        ->whereIn('unit_id', Unit::query()->where('id', $platoon)->orWhere('parent_id', $platoon)->select('id'))))
                    ->searchable(),
                SelectFilter::make('squad')
                    ->options(fn () => Unit::optionLabels(Unit::whereNotNull('parent_id')->orderBy('name')))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, $squad) => $query->where('unit_id', $squad)))
                    ->searchable(),
                Filter::make('Has Active Division')
                    ->query(function (Builder $query) {
                        $query->whereNotNull('division_id')
                            ->whereHas('division', function (Builder $subQuery) {
                                $subQuery->where('active', true);
                            });
                    })
                    ->label('Has Active Division')
                    ->default(),
                Filter::make('rank_id')
                    ->label('Rank')
                    ->indicator('Rank')
                    ->schema([
                        Select::make('rank')
                            ->options(Rank::class),
                    ])->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['rank'],
                                fn (Builder $query, $rank): Builder => $query->where('rank', $rank),
                            );
                    })->indicateUsing(function (array $data) {
                        return $data['rank'] ? 'Rank: ' . Rank::from($data['rank'])->getLabel() : null;
                    }),
                SelectFilter::make('position')
                    ->options(Position::class),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    BulkAction::make('bulk_transfer')
                        ->label('Move to Division')
                        ->icon('heroicon-o-arrow-right-circle')
                        ->color('primary')
                        ->deselectRecordsAfterCompletion()
                        ->form([
                            Select::make('division_id')
                                ->label('Target Division')
                                ->options(fn () => Division::active()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->required(),
                        ])
                        ->requiresConfirmation()
                        ->action(function (Collection $records, array $data, BulkTransferService $service): void {
                            $targetDivision = Division::findOrFail($data['division_id']);

                            $moved = $service->transfer($records, $targetDivision);

                            Notification::make()
                                ->title($moved === 1 ? '1 member moved' : "{$moved} members moved")
                                ->body("Moved to {$targetDivision->name}.")
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AwardsRelationManager::class,
        ];
    }

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        if (! ctype_digit((string) $key)) {
            return null;
        }

        return parent::resolveRecordRouteBinding($key, $modifyQuery);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'edit'  => EditMember::route('/{record:id}/edit'),
        ];
    }
}
