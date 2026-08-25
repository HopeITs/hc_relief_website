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
use Illuminate\Database\Eloquent\Model;

class VisitsRelationManager extends RelationManager
{
    protected static string $relationship = 'visits';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('filament.relation_managers.visits.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('visit_definition_id')
                    ->label(__('Visit'))
                    ->relationship('definition', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('visit_state_id')
                    ->label(__('Visit status'))
                    ->relationship('state', 'name')
                    ->searchable()
                    ->preload(),
                DatePicker::make('scheduled_visit_date')
                    ->label(__('Scheduled visit date'))
                    ->native(false),
                DatePicker::make('visit_date')
                    ->label(__('Visit date'))
                    ->native(false),
                TextInput::make('canceled_reason')
                    ->label(__('Reason'))
                    ->maxLength(100),
                Textarea::make('story')
                    ->label(__('Visit details'))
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
                    ->label(__('Visit')),
                TextColumn::make('scheduled_visit_date')
                    ->label(__('Scheduled visit date'))
                    ->date(),
                TextColumn::make('visit_date')
                    ->label(__('Visit date'))
                    ->date()
                    ->placeholder('—'),
                TextColumn::make('state.name')
                    ->label(__('Visit status'))
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('canceled_reason')
                    ->label(__('Reason'))
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label(__('Add visit')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
