<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\People\PersonLabels;
use App\Support\Age;
use App\Support\TableTools\TableQuery;
use App\Tables\AidHistoryTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** R25, George's answers of 2027-01-01: age is the year of birth alone, and an old receipt has the day of its distribution. */
class AgeAndReceiptDayTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $partner = $this->add('partners', ['name_ar' => 'شريك', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true]);
        $this->link = $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
    }

    private function add(string $table, array $row): int
    {
        return (int) DB::table($table)->insertGetId($row + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function family(string $code, bool $funded = true): int
    {
        $id = $this->add('families', ['code' => $code]);
        $funded && $this->add('family_enrollments', ['family_id' => $id, 'partner_program_id' => $this->link, 'is_active' => true, 'activated_on' => '2025-01-01']);

        return $id;
    }

    public function test_the_age_is_the_same_all_year_and_the_same_in_php_and_in_the_database(): void
    {
        foreach (['2026-01-01', '2026-06-30', '2026-12-31'] as $today) {
            $this->travelTo($today.' 12:00:00');
            $this->assertSame([75, 75, 0], [PersonLabels::age('1951-01-01'), PersonLabels::age('1951-12-31'), PersonLabels::age('2026-12-30')]);
        }
        $this->travelTo('2027-01-01 00:10:00');
        $this->assertSame([76, null], [PersonLabels::age('1951-12-31'), PersonLabels::age(null)]);
        $this->travelBack();
        $row = DB::selectOne('SELECT YEAR(CURDATE()) as y, '.Age::sql("DATE('1951-12-31')").' as age');
        $this->assertSame(Age::in((int) $row->y, '1951-12-31'), (int) $row->age);
    }

    public function test_an_old_receipt_has_the_day_of_its_distribution_and_the_newest_come_first(): void
    {
        $items = [];
        foreach (['2024-03-01' => 3, '2026-05-01' => 2, '2025-02-01' => 30] as $date => $families) {
            $d = $this->add('distributions', ['name' => 'ت'.$date, 'kind' => 'cash', 'distributed_on' => $date]);
            $list = $this->add('distribution_partners', ['distribution_id' => $d, 'partner_program_id' => $this->link]);
            for ($i = 0; $i < $families; $i++) {
                $items[] = $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family("R$list-$i"), 'members_count' => 1, 'amount' => 5, 'is_received' => true]);
            }
        }
        DB::table('payout_list_items')->where('id', $items[0])->update(['received_at' => '2026-05-03 09:00:00']);
        DB::table('payout_list_items')->where('id', $items[5])->update(['received_at' => '2025-02-20 09:00:00']);
        $ask = fn (array $input = []) => app(TableQuery::class)->prepare($this->admin, app(AidHistoryTable::class), $input);

        $table = $ask();
        $slow = $table->query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame($items[0], $slow[0]);
        foreach ([1, 2, 3] as $page) {
            $fast = app(AidHistoryTable::class)->pageIds($table->state, $table->centers, $page, 10);
            $this->assertSame(array_slice($slow, ($page - 1) * 10, 10), array_map('intval', $fast));
        }
        $this->assertNull(app(AidHistoryTable::class)->pageIds($table->state, $table->centers, 4, 10), 'the last page is read the ordinary way');
        $this->assertSame(3, $ask(['filters' => ['year' => ['2026']]])->count());
        $this->assertSame(30, $ask(['filters' => ['received_between' => ['from' => '2025-01-01', 'to' => '2025-12-31']]])->count());
    }
}
