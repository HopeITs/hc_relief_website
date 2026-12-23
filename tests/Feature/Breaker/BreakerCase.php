<?php

namespace Tests\Feature\Breaker;

use App\Models\Account;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Scratch fixture for the adversarial tests: one center, one cash distribution (scale: 2 members = 10), one partner, families A and B (2 members each). */
abstract class BreakerCase extends TestCase
{
    use RefreshDatabase;

    protected int $center;

    protected Account $admin;

    protected int $program;

    protected int $link;

    protected int $scale;

    protected int $dist;

    protected int $partner;

    protected int $a;

    protected int $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $this->link = $this->newLink('كنيسة الأمل');
        $this->scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '10']]]);
        $this->dist = $this->newDistribution('نقدي');
        $this->partner = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $this->link);
        $this->a = $this->family('A', $this->link);
        $this->b = $this->family('B', $this->link);
    }

    protected function newLink(string $name): int
    {
        $pid = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => $name, 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $pid, 'program_id' => $this->program, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function newDistribution(string $name, array $over = []): int
    {
        return app(DistributionSetup::class)->save($this->admin, $this->center, null, $over + ['name' => $name, 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => [],
            'budget_id' => $this->budgetFor($this->center, $over['kind'] ?? 'cash', $over['program_id'] ?? $this->program)]);
    }

    protected function family(string $code, int $link, int $members = 2, bool $receiver = true, bool $enrol = true): int
    {
        $id = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $members; $i++) {
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'فرد'.$i, 'last_name' => $code, 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $id, 'person_id' => $p, 'is_receiver' => $receiver && $i === 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($enrol) {
            $this->enrol($id, $link);
        }

        return $id;
    }

    protected function enrol(int $family, int $link): void
    {
        DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $family, 'partner_program_id' => $link, 'is_active' => true, 'activated_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function lists(): PayoutLists
    {
        return app(PayoutLists::class);
    }

    protected function receipts(): PayoutReceipts
    {
        return app(PayoutReceipts::class);
    }

    protected function generate(?int $partner = null): array
    {
        return $this->lists()->generate($this->admin, $this->center, $partner ?? $this->partner);
    }

    protected function approve(?int $partner = null): array
    {
        return $this->lists()->approve($this->admin, $this->center, $partner ?? $this->partner);
    }

    protected function approved(): void
    {
        $this->generate();
        $this->approve();
    }

    protected function receive(int $family, ?Account $who = null, ?int $partner = null, string $date = '2026-12-09'): ?string
    {
        return $this->receipts()->receive($who ?? $this->admin, $this->center, $partner ?? $this->partner, $family, ['method' => 'manual', 'reason' => 'سبب كاف', 'date' => $date]);
    }

    protected function rows(?int $partner = null)
    {
        return DB::table('payout_list_items')->where('distribution_partner_id', $partner ?? $this->partner)->whereNull('deleted_at')->orderBy('family_id')->get();
    }

    /** @return array<string, list<string>> */
    protected function errors(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    protected function codeOf(callable $callback): int
    {
        try {
            $callback();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP error.');
    }

    /** Runs and returns 'ok', 'validation:<keys>' or 'http:<code>' without failing. */
    protected function outcome(callable $callback): string
    {
        try {
            $callback();

            return 'ok';
        } catch (ValidationException $e) {
            return 'validation:'.implode(',', array_keys($e->errors()));
        } catch (HttpException $e) {
            return 'http:'.$e->getStatusCode();
        }
    }
}
