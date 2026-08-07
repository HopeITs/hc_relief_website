<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                Select::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'suspended' => 'Suspended',
                    ])
                    ->default('active')
                    ->required()
                    ->disabled(fn (?User $record): bool => $record?->isLastSuperAdmin() ?? false)
                    ->helperText(fn (?User $record): ?string => $record?->isLastSuperAdmin()
                        ? 'The last super admin must stay active.'
                        : null),
                Select::make('roles')
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->where('name', '!=', config('filament-shield.super_admin.name', 'super_admin')),
                    )
                    ->saveRelationshipsUsing(function (Select $component): void {
                        $record = $component->getRecord();

                        if ($record instanceof User && $record->isLastSuperAdmin()) {
                            return;
                        }

                        $wasSuperAdmin = $record instanceof User && $record->isSuperAdmin();

                        $component->saveStateToRelationship();

                        if ($wasSuperAdmin && ! $record->hasRole(config('filament-shield.super_admin.name', 'super_admin'))) {
                            $record->assignRole(config('filament-shield.super_admin.name', 'super_admin'));
                        }
                    })
                    ->preload()
                    ->searchable()
                    ->required()
                    ->disabled(fn (?User $record): bool => $record?->isLastSuperAdmin() ?? false)
                    ->helperText(fn (?User $record): ?string => $record?->isLastSuperAdmin()
                        ? 'The last super admin role cannot be changed.'
                        : null),
                TextInput::make('password')
                    ->label(fn (string $operation): string => $operation === 'edit' ? 'New password' : 'Password')
                    ->password()
                    ->autocomplete('new-password')
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave blank to keep the current password.' : null)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (#[SensitiveParameter] $state): bool => filled($state))
                    ->dehydrateStateUsing(fn (#[SensitiveParameter] $state): string => Hash::make($state)),
            ]);
    }
}
