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
use Illuminate\Database\Eloquent\Model;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('filament.relation_managers.members.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('person_id')
                    ->label(__('Person'))
                    ->relationship('person', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn (Person $record): string => $record->full_name)
                    ->searchable(['first_name', 'father_name', 'last_name'])
                    ->preload()
                    ->required(),
                TextInput::make('relation_id')
                    ->label(__('Relation'))
                    ->numeric()
                    ->required(),
                Toggle::make('is_receiver')
                    ->label(__('Recipient'))
                    ->inline(false)
                    ->helperText(__('Only one recipient per family')),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('first_name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('person'))
            ->columns([
                TextColumn::make('person.first_name')
                    ->label(__('First name')),
                TextColumn::make('person.father_name')
                    ->label(__('Father name')),
                TextColumn::make('person.last_name')
                    ->label(__('Last name')),
                IconColumn::make('is_receiver')
                    ->label(__('Recipient'))
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray'),
            ])
            ->headerActions([
                CreateAction::make()->label(__('Add person')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
