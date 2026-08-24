<?php

namespace App\Filament\Resources\Families\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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
                    ->label('رمز العائلة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('parish.name')
                    ->label('الطائفة')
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
                TextColumn::make('street.name')
                    ->label('المنطقة')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_approved')
                    ->label('مدققة')
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray')
                    ->sortable(),
                IconColumn::make('is_in_evaluation')
                    ->label('قيد التقييم')
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('أُنشئت في')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('parish_id')
                    ->label('الطائفة')
                    ->relationship('parish', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_approved')
                    ->label('مدققة بالكامل'),
                TernaryFilter::make('is_in_evaluation')
                    ->label('قيد التقييم'),
                TernaryFilter::make('living_with_family')
                    ->label('تسكن مع عائلة أخرى'),
            ])
            ->recordActions([
                ViewAction::make(),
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
