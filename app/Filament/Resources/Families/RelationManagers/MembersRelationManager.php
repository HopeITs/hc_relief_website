<?php

namespace App\Filament\Resources\Families\RelationManagers;

use App\Models\Person;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'أفراد العائلة';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('person_id')
                    ->label('الشخص')
                    ->relationship('person', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn (Person $record): string => $record->full_name)
                    ->searchable(['first_name', 'father_name', 'last_name'])
                    ->preload()
                    ->required(),
                TextInput::make('relation_id')
                    ->label('صلة القرابة')
                    ->numeric()
                    ->required(),
                Toggle::make('is_receiver')
                    ->label('المستلم')
                    ->inline(false)
                    ->helperText('مستلم واحد فقط لكل عائلة'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('first_name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('person'))
            ->columns([
                TextColumn::make('person.first_name')
                    ->label('الاسم'),
                TextColumn::make('person.father_name')
                    ->label('اسم الأب'),
                TextColumn::make('person.last_name')
                    ->label('الكنية'),
                IconColumn::make('is_receiver')
                    ->label('المستلم')
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray'),
            ])
            ->headerActions([
                CreateAction::make()->label('إضافة شخص'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
