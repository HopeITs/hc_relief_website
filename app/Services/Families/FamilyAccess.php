<?php

namespace App\Services\Families;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FamilyAccess
{
    public function __construct(private AccountAccess $access) {}

    public function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function canSeeContacts(Account $actor, int $center): bool
    {
        return $this->access->check($actor, $center, 'contacts.view');
    }

    public function can(Account $actor, int $center, string $capability): bool
    {
        return $this->access->check($actor, $center, $capability);
    }

    private function query(int $center): Builder
    {
        return DB::table('families')->where('center_id', $center)->whereNull('deleted_at');
    }

    public function find(Account $actor, int $center, int $id, string $capability = 'families.view', bool $lock = false): object
    {
        $this->authorize($actor, $center, $capability);
        $query = $this->query($center)->where('id', $id);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($row === null, 404);

        return $row;
    }
}
