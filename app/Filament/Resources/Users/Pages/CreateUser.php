<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $roles = $this->record
            ->roles()
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        if ($roles === []) {
            return;
        }

        activity()
            ->causedBy(auth()->user())
            ->performedOn($this->record)
            ->event('roles_assigned')
            ->withProperties([
                'attributes' => ['roles' => $roles],
            ])
            ->log('User roles assigned');
    }
}
