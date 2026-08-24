<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\FileUpload;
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
                FileUpload::make('avatar_url')
                    ->label('الصورة')
                    ->avatar()
                    ->image()
                    ->imageEditor()
                    ->disk('public_uploads')
                    ->directory('avatars')
                    ->visibility('public')
                    ->fetchFileInformation(false)
                    ->maxSize(2048),
                TextInput::make('name')
                    ->label('الاسم')
                    ->required(),
                TextInput::make('email')
                    ->label('البريد الإلكتروني')
                    ->email()
                    ->required(),
                Select::make('status')
                    ->label('الحالة')
                    ->options([
                        'active' => 'فعّال',
                        'inactive' => 'غير فعّال',
                        'suspended' => 'موقوف',
                    ])
                    ->default('active')
                    ->required()
                    ->disabled(fn (?User $record): bool => $record?->isLastSuperAdmin() ?? false)
                    ->helperText(fn (?User $record): ?string => $record?->isLastSuperAdmin()
                        ? 'يجب أن يبقى آخر مدير عام مفعّلاً.'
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
                    // A super admin's role is excluded from the options (and re-applied on
                    // save), so don't force "required" on them — only on everyone else.
                    ->required(fn (?User $record): bool => ! ($record?->isSuperAdmin() ?? false))
                    ->label('الأدوار')
                    ->disabled(fn (?User $record): bool => $record?->isLastSuperAdmin() ?? false)
                    ->helperText(fn (?User $record): ?string => $record?->isLastSuperAdmin()
                        ? 'لا يمكن تغيير دور آخر مدير عام.'
                        : null),
                TextInput::make('password')
                    ->label(fn (string $operation): string => $operation === 'edit' ? 'كلمة مرور جديدة' : 'كلمة المرور')
                    ->password()
                    ->autocomplete('new-password')
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'اتركها فارغة للإبقاء على كلمة المرور الحالية.' : null)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (#[SensitiveParameter] $state): bool => filled($state))
                    ->dehydrateStateUsing(fn (#[SensitiveParameter] $state): string => Hash::make($state)),
            ]);
    }
}
