<?php

namespace App\Filament\Mod\Resources;

use App\Enums\Ability;
use App\Filament\Mod\Resources\DiscordTimeoutResource\Pages\ListDiscordTimeouts;
use App\Models\DiscordTimeout;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DiscordTimeoutResource extends Resource
{
    protected static ?string $model = DiscordTimeout::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Discord Timeouts';

    protected static ?string $modelLabel = 'Discord Timeout';

    protected static ?string $pluralModelLabel = 'Discord Timeouts';

    protected static string|\UnitEnum|null $navigationGroup = 'Division';

    protected static ?int $navigationSort = 110;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->can(Ability::AccessModPanel);
    }

    public static function getEloquentQuery(): Builder
    {
        $user  = auth()->user();
        $query = parent::getEloquentQuery()->with('member.division');

        if (! $user->can(Ability::ActAcrossDivisions)) {
            $query->whereHas('member', fn (Builder $member) => $member->where('division_id', $user->member?->division_id));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member.name')
                    ->label('Member')
                    ->default('Not a tracker member')
                    ->url(fn (DiscordTimeout $record) => $record->member ? route('member', $record->member->getUrlParams()) : null)
                    ->openUrlInNewTab(),
                TextColumn::make('member.division.name')
                    ->label('Division')
                    ->default('—'),
                TextColumn::make('discord_id')
                    ->label('Discord ID')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->getStateUsing(fn (DiscordTimeout $record) => $record->until->isFuture() ? 'Active' : 'Ended')
                    ->color(fn (string $state) => $state === 'Active' ? 'danger' : 'gray'),
                TextColumn::make('until')
                    ->label('Ends')
                    ->since()
                    ->dateTimeTooltip('M j, Y g:i A')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('First reported')
                    ->since()
                    ->dateTimeTooltip('M j, Y g:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('until', 'desc')
            ->filters([
                Filter::make('active')
                    ->label('Active only')
                    ->default()
                    ->query(fn (Builder $query) => $query->where('until', '>', now())),
            ])
            ->emptyStateHeading('No Discord timeouts')
            ->emptyStateDescription('Members timed out in Discord appear here while the timeout is active.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscordTimeouts::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
