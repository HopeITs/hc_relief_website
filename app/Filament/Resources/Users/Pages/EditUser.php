<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use STS\FilamentImpersonate\Actions\Impersonate;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @var array<int, string>
     */
    protected array $rolesBeforeSave = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (User $record): bool => $record->isLastSuperAdmin()),
            Impersonate::make()->record($this->getRecord())->redirectTo('/admin'),

        ];
    }

    protected function beforeSave(): void
    {
        $this->rolesBeforeSave = $this->record
            ->roles()
            ->pluck('name')
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->isLastSuperAdmin()) {
            $data['status'] = 'active';
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $rolesAfterSave = $this->record
            ->refresh()
            ->roles()
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        if ($this->rolesBeforeSave === $rolesAfterSave) {
            return;
        }

        \activity()
            ->causedBy(Auth::user())
            ->performedOn($this->record)
            ->event('roles_updated')
            ->withProperties([
                'old' => ['roles' => $this->rolesBeforeSave],
                'attributes' => ['roles' => $rolesAfterSave],
            ])
            ->log('User roles changed');
    }
}
