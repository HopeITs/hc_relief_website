<?php

namespace App\Filament\Resources\Parishes;

use App\Filament\RelationManagers\FamiliesRelationManager;
use App\Filament\Resources\Parishes\Pages\CreateParish;
use App\Filament\Resources\Parishes\Pages\EditParish;
use App\Filament\Resources\Parishes\Pages\ListParishes;
use App\Filament\Resources\Parishes\Pages\ViewParish;
use App\Models\Parish;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ParishResource extends Resource
{
    protected static ?string $model = Parish::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'البيانات المرجعية';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return 'طائفة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'الطوائف';
    }

    public static function getNavigationLabel(): string
    {
        return 'الطوائف';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('الاسم (بالعربية)')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name_en')
                    ->label('الاسم (بالإنجليزية)')
                    ->maxLength(255),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('families'))
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم (بالعربية)')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name_en')
                    ->label('الاسم (بالإنجليزية)')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('families_count')
                    ->label('عدد العائلات')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
            ])
            // Clicking a row opens the parish view, which lists its families.
            ->recordUrl(fn (Model $record): string => ParishResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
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
