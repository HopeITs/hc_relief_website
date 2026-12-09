<?php

namespace App\Services\People;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Support\Facades\DB;

/**
 * Who may read or change a person. Capabilities are checked per center on every call (Livewire requests included); a person or family
 * that is missing, archived or in a center the account cannot use answers 404, so an id never reveals another center's record.
 */
final class PeopleAccess
{
    public function __construct(private AccountAccess $access) {}

    public function allowed(Account $actor, int $center, string $capability): bool
    {
        return $this->access->check($actor, $center, $capability);
    }

    public function authorize(Account $actor, int $center, string $capability): void
    {
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    /** National numbers follow the same rule as phones: contacts.view in the person's center. */
    public function canSeeContacts(Account $actor, int $center): bool
    {
        return $this->access->check($actor, $center, 'contacts.view');
    }

    public function person(Account $actor, int $center, int $id, string $capability = 'people.view', bool $lock = false): object
    {
        // A center the account has no grant in at all answers 404, like a missing id; a missing capability in its own center is 403.
        abort_unless($this->access->anyCenters($actor)->contains('id', $center), 404);
        $this->authorize($actor, $center, $capability);
        $query = DB::table('people')->where('center_id', $center)->where('id', $id)->whereNull('deleted_at');
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($row === null, 404);

        return $row;
    }

    public function family(int $center, int $id, bool $lock = false): object
    {
        $query = DB::table('families')->where('center_id', $center)->where('id', $id)->whereNull('deleted_at');
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['id', 'center_id', 'code']);
        abort_if($row === null, 404);

        return $row;
    }

    /** The center of a person the account may open with the capability, or 404 (used by screens that only know the id). */
    public function centerOf(Account $actor, int $id, string $capability = 'people.view'): int
    {
        $center = DB::table('people')->where('id', $id)->whereNull('deleted_at')->value('center_id');
        abort_if($center === null || ! $this->access->check($actor, (int) $center, $capability), 404);

        return (int) $center;
    }

    /** The center of a family the account may add people to, or 404. */
    public function centerOfFamily(Account $actor, int $id, string $capability = 'people.manage'): int
    {
        $center = DB::table('families')->where('id', $id)->whereNull('deleted_at')->value('center_id');
        abort_if($center === null || ! $this->access->check($actor, (int) $center, $capability), 404);

        return (int) $center;
    }
}
