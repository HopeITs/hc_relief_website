<?php

namespace Tests\Feature;

use App\Services\Budgets\PartnerBalances;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T31: while one session is writing to a payout list, every other write that depends on it waits. A second connection holds the
 * list's row; each operation must stop on that lock (here: a one second timeout) instead of working from what it read before.
 * Real commits are needed for two connections, so this class migrates instead of using a transaction.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_approval_receipt_and_year_closing_wait_for_a_list_that_is_being_written(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('locks', 'administrator', $center);
        $add = fn (string $table, array $data) => (int) DB::table($table)->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'updated_at' => now()]);
        $program = (int) DB::table('programs')->value('id');
        $partner = $add('partners', ['name_ar' => 'جهة', 'partner_group_id' => DB::table('partner_groups')->value('id')]);
        $link = $add('partner_programs', ['partner_id' => $partner, 'program_id' => $program]);
        $distribution = $add('distributions', ['name' => 'D', 'kind' => 'cash', 'program_id' => $program, 'distributed_on' => now()->toDateString()]);
        $list = $add('distribution_partners', ['distribution_id' => $distribution, 'partner_program_id' => $link, 'list_approved' => true]);
        $family = $add('families', ['code' => 'C1']);
        $add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $family, 'members_count' => 1, 'amount' => '10.00']);

        config(['database.connections.holder' => config('database.connections.'.config('database.default'))]);
        $holder = DB::connection('holder');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $operations = [
            'receive' => fn () => app(PayoutReceipts::class)->receive($admin, $center, $list, $family, ['method' => 'manual', 'reason' => 'test']),
            'approve receipt' => fn () => app(PayoutReceipts::class)->approveReceipt($admin, $center, $list),
            'approve list' => fn () => app(PayoutLists::class)->approve($admin, $center, $list),
            'close year' => fn () => app(PartnerBalances::class)->closeYear($admin, $center, $partner, (int) now()->year),
        ];

        $holder->beginTransaction();
        try {
            $holder->table('distribution_partners')->where('id', $list)->lockForUpdate()->first();
            foreach ($operations as $name => $operation) {
                try {
                    $operation();
                    $this->fail($name.' did not wait for the list');
                } catch (QueryException $e) {
                    $this->assertSame(1205, $e->errorInfo[1], $name);
                }
            }
        } finally {
            $holder->rollBack();
            DB::purge('holder');
        }
        $this->assertSame(0, DB::table('partner_year_closings')->count());

        $operations['receive']();
        $operations['close year']();
        $this->assertSame('-10.00', (string) DB::table('partner_year_closings')->value('closing_balance'));
    }
}
