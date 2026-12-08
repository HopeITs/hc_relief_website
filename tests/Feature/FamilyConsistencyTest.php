<?php

namespace Tests\Feature;

use App\Services\Families\FamilyCohabitations;
use App\Services\Families\FamilyService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Committed fixtures and two MySQL connections reproduce overlapping REPEATABLE READ snapshots. */
class FamilyConsistencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_housing_checks_read_committed_changes_after_an_older_transaction_snapshot(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('editor', 'data_entry', $center);
        $families = app(FamilyService::class);
        $housing = app(FamilyCohabitations::class);
        $a = $families->save($actor, $center, null, ['code' => 'A1']);
        $b = $families->save($actor, $center, null, ['code' => 'A2']);
        $c = $families->save($actor, $center, null, ['code' => 'A3']);
        $ab = $housing->set($actor, $center, $a, $b, ['is_on' => true]);
        $housing->set($actor, $center, $a, $c, ['is_on' => true]);
        config(['database.connections.family_concurrent' => config('database.connections.'.config('database.default'))]);
        $concurrent = DB::connection('family_concurrent');
        try {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::transaction(function () use ($concurrent, $housing, $actor, $center, $a, $b, $c, $ab) {
                // Establish the older snapshot before the other transaction removes A-B.
                DB::table('families')->count();
                $concurrent->transaction(function () use ($concurrent, $ab, $b) {
                    $concurrent->table('family_cohabitations')->where('id', $ab)->update(['deleted_at' => now()]);
                    $concurrent->table('families')->where('id', $b)->update(['lives_with_other_family' => false]);
                });
                $housing->set($actor, $center, $a, $c, ['is_on' => false]);
                $this->assertDatabaseHas('families', ['id' => $a, 'lives_with_other_family' => false]);
            });

            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::transaction(function () use ($concurrent, $families, $actor, $center, $a, $b, $ab) {
                DB::table('families')->count();
                $concurrent->transaction(function () use ($concurrent, $a, $b, $ab) {
                    $concurrent->table('family_cohabitations')->where('id', $ab)->update(['deleted_at' => null]);
                    $concurrent->table('families')->whereIn('id', [$a, $b])->update(['lives_with_other_family' => true]);
                });
                try {
                    $families->save($actor, $center, $a, ['lives_with_other_family' => false]);
                    $this->fail('A newly committed housing link must prevent clearing the family flag.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('lives_with_other_family', $exception->errors());
                }
            });
            $this->assertDatabaseHas('families', ['id' => $a, 'lives_with_other_family' => true]);
        } finally {
            DB::purge('family_concurrent');
        }
    }
}
