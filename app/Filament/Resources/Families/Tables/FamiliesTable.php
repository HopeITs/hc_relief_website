<?php

namespace App\Filament\Resources\Families\Tables;

use App\Filament\Resources\Families\FamilyResource;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FamiliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['parish', 'street'])
                ->withCount('memberships'))
            ->columns([
                TextColumn::make('code')
                    ->label(__('Family code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('parish.name')
                    ->label(__('Parish'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('family_number')
                    ->label(__('Family book number'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('mobile')
                    ->label(__('Mobile'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('memberships_count')
                    ->label(__('Members'))
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('street.name')
                    ->label(__('Region'))
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_approved')
                    ->label(__('Verified'))
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray')
                    ->sortable(),
                IconColumn::make('is_in_evaluation')
                    ->label(__('In evaluation'))
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('Created at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('parish_id')
                    ->label(__('Parish'))
                    ->relationship('parish', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_approved')
                    ->label(__('Fully verified')),
                TernaryFilter::make('is_in_evaluation')
                    ->label(__('In evaluation')),
                TernaryFilter::make('living_with_family')
                    ->label(__('Lives with another family')),
            ])
            ->recordUrl(fn ($record): string => FamilyResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('code');
    }
}
