<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists the families linked to the owner record (a Parish or a Street).
 * Reused by both resources: both models expose a `families` hasMany relation.
 */
class FamiliesRelationManager extends RelationManager
{
    protected static string $relationship = 'families';

    protected static ?string $title = 'العائلات';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('memberships'))
            ->columns([
                TextColumn::make('code')
                    ->label('رمز العائلة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('family_number')
                    ->label('رقم دفتر العائلة')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('mobile')
                    ->label('موبايل')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('memberships_count')
                    ->label('عدد الأفراد')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                IconColumn::make('is_approved')
                    ->label('مدققة')
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('فتح العائلة')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Family $record): string => FamilyResource::getUrl('edit', ['record' => $record])),
            ])
            ->defaultSort('code');
    }
}
