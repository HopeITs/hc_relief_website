<?php

namespace App\Filament\Resources\Families\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VisitsRelationManager extends RelationManager
{
    protected static string $relationship = 'visits';

    protected static ?string $title = 'الزيارات (مراقبة وتقييم)';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('visit_definition_id')
                    ->label('الزيارة')
                    ->relationship('definition', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('visit_state_id')
                    ->label('حالة الزيارة')
                    ->relationship('state', 'name')
                    ->searchable()
                    ->preload(),
                DatePicker::make('scheduled_visit_date')
                    ->label('تاريخ جدولة الزيارة')
                    ->native(false),
                DatePicker::make('visit_date')
                    ->label('تاريخ الزيارة')
                    ->native(false),
                TextInput::make('canceled_reason')
                    ->label('السبب')
                    ->maxLength(100),
                Textarea::make('story')
                    ->label('تفاصيل الزيارة')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['definition', 'state']))
            ->columns([
                TextColumn::make('definition.name')
                    ->label('الزيارة'),
                TextColumn::make('scheduled_visit_date')
                    ->label('تاريخ جدولة الزيارة')
                    ->date(),
                TextColumn::make('visit_date')
                    ->label('تاريخ الزيارة')
                    ->date()
                    ->placeholder('—'),
                TextColumn::make('state.name')
                    ->label('حالة الزيارة')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('canceled_reason')
                    ->label('السبب')
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('إضافة زيارة'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
