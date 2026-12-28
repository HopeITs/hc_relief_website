<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Going back from the redesign: accounts limited to some cities or funders are listed and stopped, because this version ignores the limit. */
class AccountsScopedTest extends TestCase
{
    // The table is created inside the test, and a CREATE TABLE ends the transaction RefreshDatabase relies on.
    use DatabaseMigrations;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('account_data_scopes');
        parent::tearDown();
    }

    /** As the plan of the redesign fixes it (docs/planning/redesign-2026-12/plan.md, R02 and R08). */
    private function scopes(): void
    {
        Schema::dropIfExists('account_data_scopes');
        Schema::create('account_data_scopes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('city_id')->nullable();
            $table->unsignedBigInteger('program_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    private function limit(Account $account, ?string $city, ?int $program = null): void
    {
        DB::table('account_data_scopes')->insert(['account_id' => $account->id, 'city_id' => $city === null ? null : DB::table('cities')->where('name_en', $city)->value('id'), 'program_id' => $program, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function active(Account $account): bool
    {
        return (bool) DB::table('accounts')->where('id', $account->id)->value('is_active');
    }

    public function test_without_the_table_it_changes_nothing(): void
    {
        Schema::dropIfExists('account_data_scopes');
        $a = $this->account('someone', 'data_entry', $this->center);

        $this->artisan('accounts:scoped', ['--deactivate' => true])->expectsOutputToContain('does not exist')->assertSuccessful();
        $this->assertTrue($this->active($a));
    }

    public function test_it_lists_previews_and_stops_only_the_limited_accounts(): void
    {
        $this->scopes();
        $free = $this->account('free', 'administrator', $this->center);
        $hama = $this->account('hama', 'data_entry', $this->center);
        $this->limit($hama, 'Hama');
        $this->limit($hama, null, (int) DB::table('programs')->value('id'));
        DB::table('accounts')->where('id', $hama->id)->update(['remember_token' => 'kept-login']);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $hama->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 's2', 'user_id' => $free->id, 'payload' => '', 'last_activity' => time()]);

        $this->artisan('accounts:scoped')->expectsOutputToContain('hama')->expectsOutputToContain('1 still active')->assertSuccessful();
        $this->artisan('accounts:scoped', ['--deactivate' => true, '--dry-run' => true])->expectsOutputToContain('Would stop: 1')->assertSuccessful();
        $this->assertTrue($this->active($hama));
        $this->assertSame(2, DB::table('sessions')->count());

        $this->artisan('accounts:scoped', ['--deactivate' => true])->expectsOutputToContain('Stopped: 1')->assertSuccessful();
        $this->assertFalse($this->active($hama));
        $this->assertTrue($this->active($free));
        $this->assertNull(DB::table('accounts')->where('id', $hama->id)->value('remember_token'));
        $this->assertSame(['s2'], DB::table('sessions')->pluck('id')->all());
        $this->assertSame(1, DB::table('account_audit_events')->where('event_type', 'account.updated')->where('subject_id', $hama->id)->count());
        $this->assertSame(2, DB::table('account_data_scopes')->count());

        $this->artisan('accounts:scoped', ['--deactivate' => true])->expectsOutputToContain('Stopped: 0')->assertSuccessful();
    }

    public function test_the_last_account_manager_of_a_center_is_kept_and_reported(): void
    {
        $this->scopes();
        $one = $this->account('boss_one', 'administrator', $this->center);
        $two = $this->account('boss_two', 'administrator', $this->center);
        $this->limit($one, 'Aleppo');
        $this->limit($two, 'Aleppo');

        $this->artisan('accounts:scoped', ['--deactivate' => true])->expectsOutputToContain('boss_two')->assertFailed();
        $this->assertFalse($this->active($one));
        $this->assertTrue($this->active($two));
    }
}
