<?php

namespace App\Filament\Resources\Partners\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PartnerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('Name (Arabic)'))
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true),
                TextInput::make('name_en')
                    ->label(__('Name (English)'))
                    ->maxLength(100),
                Select::make('partner_group_id')
                    ->label(__('Group'))
                    ->relationship('group', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label(__('Name (Arabic)'))
                            ->required()
                            ->maxLength(50),
                        TextInput::make('name_en')
                            ->label(__('Name (English)'))
                            ->maxLength(50),
                    ])
                    ->createOptionModalHeading(__('Add group')),
                FileUpload::make('logo_path')
                    ->label(__('Logo'))
                    ->image()
                    ->directory('partner-logos')
                    ->maxSize(2048),
                Toggle::make('is_active')
                    ->label(__('Active'))
                    ->default(true),
            ]);
    }
}
