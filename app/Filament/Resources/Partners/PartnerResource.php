<?php

namespace App\Filament\Resources\Partners;

use App\Filament\Resources\Partners\Pages\CreatePartner;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Partners\Pages\ListPartners;
use App\Models\Partner;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PartnerResource extends Resource
{
    protected static ?string $model = Partner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'البيانات المرجعية';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return 'شريك';
    }

    public static function getPluralModelLabel(): string
    {
        return 'الشركاء';
    }

    public static function getNavigationLabel(): string
    {
        return 'الشركاء';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('الاسم (بالعربية)')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true),
                TextInput::make('name_en')
                    ->label('الاسم (بالإنجليزية)')
                    ->maxLength(100),
                Select::make('partner_group_id')
                    ->label('المجموعة')
                    ->relationship('group', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    // Add a partner group inline via the + button.
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('الاسم (بالعربية)')
                            ->required()
                            ->maxLength(50),
                        TextInput::make('name_en')
                            ->label('الاسم (بالإنجليزية)')
                            ->maxLength(50),
                    ])
                    ->createOptionModalHeading('إضافة مجموعة'),
                FileUpload::make('logo_path')
                    ->label('الشعار')
                    ->image()
                    ->directory('partner-logos')
                    ->maxSize(2048),
                Toggle::make('is_active')
                    ->label('فعّال')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('group'))
            ->columns([
                ImageColumn::make('logo_path')
                    ->label('الشعار')
                    ->circular()
                    ->toggleable(),
                TextColumn::make('name')
                    ->label('الاسم (بالعربية)')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name_en')
                    ->label('الاسم (بالإنجليزية)')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('group.name')
                    ->label('المجموعة')
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label('فعّال')
                    ->boolean()
                    ->trueColor('primary')
                    ->falseColor('gray'),
            ])
            ->filters([
                SelectFilter::make('partner_group_id')
                    ->label('المجموعة')
                    ->relationship('group', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('فعّال'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartners::route('/'),
            'create' => CreatePartner::route('/create'),
            'edit' => EditPartner::route('/{record}/edit'),
        ];
    }
}
