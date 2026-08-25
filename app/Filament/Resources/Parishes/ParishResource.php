<?php

namespace App\Filament\Resources\Parishes;

use App\Filament\RelationManagers\FamiliesRelationManager;
use App\Filament\Resources\Parishes\Pages\CreateParish;
use App\Filament\Resources\Parishes\Pages\EditParish;
use App\Filament\Resources\Parishes\Pages\ListParishes;
use App\Filament\Resources\Parishes\Pages\ViewParish;
use App\Filament\Resources\Parishes\Schemas\ParishForm;
use App\Filament\Resources\Parishes\Tables\ParishesTable;
use App\Models\Parish;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ParishResource extends Resource
{
    protected static ?string $model = Parish::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingLibrary;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('filament.navigation.reference_data');
    }

    public static function getModelLabel(): string
    {
        return __('filament.resources.parish.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament.resources.parish.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament.resources.parish.navigation_label');
    }

    public static function form(Schema $schema): Schema
    {
        return ParishForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ParishesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            FamiliesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParishes::route('/'),
            'create' => CreateParish::route('/create'),
            'view' => ViewParish::route('/{record}'),
            'edit' => EditParish::route('/{record}/edit'),
        ];
    }
}
