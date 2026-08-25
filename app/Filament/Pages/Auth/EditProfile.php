<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Profile page: users may edit only their name, photo and password.
 * The email field is intentionally omitted so it cannot be changed here.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('avatar_url')
                    ->label(__('Photo'))
                    ->avatar()
                    ->image()
                    ->imageEditor()
                    ->disk('public_uploads')
                    ->directory('avatars')
                    ->visibility('public')
                    ->fetchFileInformation(false)
                    ->maxSize(2048),
                $this->getNameFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        // Email can't change here, so the current password is only needed
        // when the user is actually setting a new password.
        return parent::getCurrentPasswordFormComponent()
            ->visible(fn (Get $get): bool => filled($get('password')));
    }
}
