<?php

namespace Tests\Feature;

use App\Livewire\LegacyScoring\VisitScore;
use App\Models\LegacyFamilyScore;
use App\Models\LegacyScoringRule;
use App\Services\LegacyScoring\ScoreArchive;
use App\Services\LegacyScoring\ScoreLayout;
use App\Support\CenterContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LegacyScoringTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $other;

    private int $family;

    private int $oldVisit;

    private int $newVisit;

    /** @var array<string, mixed> */
    private array $parts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->other = $this->secondCenter();
        $now = now();
        $this->family = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'A100', 'created_at' => $now, 'updated_at' => $now]);
        $visit = fn (string $name) => (int) DB::table('visits')->insertGetId(['center_id' => $this->center, 'family_id' => $this->family,
            'visit_type_id' => (int) DB::table('visit_types')->value('id'), 'name' => $name, 'state' => 'done', 'visited_on' => '2024-05-02', 'created_at' => $now, 'updated_at' => $now]);
        $this->oldVisit = $visit('زيارة قديمة');
        $this->newVisit = $visit('زيارة جديدة');

        // Every desktop tmarks column, each with its own value; a few nulls, text and zero kept as they are, and one column the layout
        // does not know (as a later desktop version could have added).
        $columns = $this->tmarksColumns();
        foreach ($columns as $i => $column) {
            $this->parts[$column] = str_ends_with($column, '_Mark') ? sprintf('%d.%03d', $i, $i) : $i;
        }
        $this->parts['Home_Type'] = 'ملك';
        $this->parts['Saving'] = null;
        $this->parts['isMeal'] = 0;
        $this->parts['Final_Mark'] = '61.2500';
        $this->parts['Future_Column'] = 'x';
        DB::table('legacy_family_scores')->insert(['center_id' => $this->center, 'legacy_id' => 7001, 'family_id' => $this->family, 'visit_id' => $this->oldVisit,
            'final_mark' => '61.2500', 'parts' => json_encode($this->parts, JSON_UNESCAPED_UNICODE), 'created_at' => '2026-12-08 10:00:00', 'updated_at' => '2026-12-08 10:00:00']);

        DB::table('legacy_scoring_rules')->insert([
            ['factor' => 'workexp.Average', 'option_key' => '146', 'members_count' => null, 'range_min' => null, 'range_max' => null, 'mark' => '1000000.0000',
                'note' => json_encode(['id' => 146, 'name' => 'بلا خبرة', 'Average' => 1000000]), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['factor' => 'workexp.Needs', 'option_key' => '146', 'members_count' => null, 'range_min' => null, 'range_max' => null, 'mark' => '0.2500',
                'note' => json_encode(['id' => 146, 'name' => 'بلا خبرة', 'Needs' => 0.25]), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['factor' => 'savings_marks.mark', 'option_key' => '2', 'members_count' => 4, 'range_min' => '100000.00', 'range_max' => '250000.00', 'mark' => '0.7500',
                'note' => json_encode(['id' => 2, 'NumOfMembers' => 4, 'MIN' => 100000, 'MAX' => 250000, 'mark' => 0.75]), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /** @return list<string> */
    private function tmarksColumns(): array
    {
        $sql = file_get_contents(base_path('docs/planning/legacy/legacy-schema.sql'));
        preg_match('/CREATE TABLE `tmarks` \((.*?)\) ENGINE/s', $sql, $table);
        preg_match_all('/^  `([^`]+)`/m', $table[1], $columns);

        return $columns[1];
    }

    public function test_every_archived_column_is_shown_once_with_its_stored_value(): void
    {
        $score = app(ScoreArchive::class)->visit($this->account('admin', 'administrator', $this->center), $this->center, $this->oldVisit);

        $this->assertSame('61.2500', $score['final_mark']);
        $shown = [];
        foreach ($score['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                $shown[] = $row;
            }
        }
        // Rebuild the stored row from what is shown: same columns, same values, nothing twice.
        $rebuilt = [];
        foreach (ScoreLayout::SECTIONS as $rows) {
            foreach ($rows as $layout) {
                $row = collect($shown)->first(fn ($r) => ! $r['raw'] && $r['label'] === $layout[0]);
                $this->assertNotNull($row, $layout[0]);
                foreach ($layout[1] as $i => $column) {
                    $rebuilt[$column] = $row['values'][$i];
                }
                if ($layout[2] !== null) {
                    $rebuilt[$layout[2]] = $row['mark'];
                }
            }
        }
        foreach (collect($shown)->where('raw', true) as $row) {
            $this->assertArrayNotHasKey($row['label'], $rebuilt, 'shown twice: '.$row['label']);
            $rebuilt[$row['label']] = $row['values'][0];
        }
        ksort($rebuilt);
        $expected = $this->parts;
        ksort($expected);
        $this->assertSame($expected, $rebuilt);
        $this->assertSame(['Future_Column'], collect($shown)->where('raw', true)->pluck('label')->all(), 'only the unknown column falls to "other"');
    }

    public function test_new_visits_have_no_marks_and_nothing_is_written_or_recalculated(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $before = DB::table('legacy_family_scores')->get()->toJson().DB::table('legacy_scoring_rules')->get()->toJson();

        $this->assertNull(app(ScoreArchive::class)->visit($admin, $this->center, $this->newVisit));
        $this->actingAs($admin)->get("/ar/legacy-scores/{$this->center}/{$this->newVisit}")->assertOk()->assertSee(__('legacy-scoring.none_title'));
        Livewire::actingAs($admin)->test(VisitScore::class, ['center' => $this->center, 'visit' => $this->newVisit, 'embedded' => true])
            ->assertDontSee(__('legacy-scoring.none_title'))->assertDontSee(__('legacy-scoring.final_mark'));
        $this->actingAs($admin)->get("/ar/legacy-scores/{$this->center}/{$this->oldVisit}")->assertOk()
            ->assertSee('61.2500')->assertSee(__('legacy-scoring.read_only'))->assertSee('Future_Column')->assertSee('ملك');
        $this->actingAs($admin)->get('/ar/legacy-scores/rules')->assertOk();

        $this->assertSame($before, DB::table('legacy_family_scores')->get()->toJson().DB::table('legacy_scoring_rules')->get()->toJson());
        $this->assertDatabaseCount('legacy_family_scores', 1);

        // The models refuse every write, so no later code can create, change or recalculate a mark through them.
        $score = LegacyFamilyScore::query()->firstOrFail();
        $writes = [
            fn () => $score->forceFill(['final_mark' => '1'])->save(),
            fn () => $score->delete(),
            fn () => (new LegacyFamilyScore)->forceFill(['center_id' => $this->center, 'family_id' => $this->family, 'visit_id' => $this->newVisit, 'parts' => []])->save(),
            fn () => LegacyScoringRule::query()->firstOrFail()->forceFill(['mark' => '2'])->save(),
            fn () => LegacyScoringRule::query()->firstOrFail()->delete(),
            fn () => $score->saveQuietly(),
            fn () => $score->deleteQuietly(),
            fn () => $score->forceDeleteQuietly(),
            fn () => $score->restoreQuietly(),
            fn () => LegacyFamilyScore::query()->update(['final_mark' => 1]),
            fn () => LegacyFamilyScore::query()->delete(),
            fn () => LegacyFamilyScore::query()->increment('final_mark'),
            fn () => $score->increment('final_mark'),
            fn () => LegacyScoringRule::query()->insert(['factor' => 'new', 'mark' => 1]),
            fn () => LegacyScoringRule::query()->upsert([['factor' => 'new', 'mark' => 1]], ['id']),
        ];
        foreach ($writes as $write) {
            try {
                $write();
                $this->fail('An archive write was allowed.');
            } catch (LogicException) {
            }
        }
        $this->assertSame($before, DB::table('legacy_family_scores')->get()->toJson().DB::table('legacy_scoring_rules')->get()->toJson());
    }

    public function test_weights_archive_keeps_values_exact_and_grouped_by_table(): void
    {
        $groups = collect(app(ScoreArchive::class)->rules($this->account('viewer', 'viewer', $this->center)))->keyBy('table');

        $this->assertSame(['savings_marks', 'workexp'], $groups->keys()->all());
        $this->assertSame(['Average', 'Needs'], array_column($groups['workexp']['rows'], 'column'));
        $this->assertSame('1000000.0000', $groups['workexp']['rows'][0]['mark']);
        $this->assertSame('بلا خبرة', $groups['workexp']['rows'][0]['option']);
        $savings = $groups['savings_marks']['rows'][0];
        $this->assertSame([4, '100000.00', '250000.00', '0.7500'], [$savings['members'], $savings['min'], $savings['max'], $savings['mark']]);

        $this->actingAs($this->account('viewer2', 'viewer', $this->center))->get('/ar/legacy-scores/rules')->assertOk()
            ->assertSee('خبرة العمل')->assertSee('1000000.0000')->assertSee('100000.00');
        $this->actingAs($this->account('viewer3', 'viewer', $this->center))->get('/en/legacy-scores/rules')->assertOk()->assertSee('Work experience');
    }

    public function test_other_centers_and_missing_visits_are_invisible(): void
    {
        $outsider = $this->account('outsider', 'administrator', $this->other);
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $status = function (callable $call): int {
            try {
                $call();

                return 200;
            } catch (HttpException $e) {
                return $e->getStatusCode();
            }
        };

        $this->assertSame(404, $status(fn () => app(ScoreArchive::class)->visit($outsider, $this->center, $this->oldVisit)));
        $this->assertSame(404, $status(fn () => app(ScoreArchive::class)->visit($outsider, $this->other, $this->oldVisit)), 'a visit id from another center');
        $this->assertSame(404, $status(fn () => app(ScoreArchive::class)->visit($viewer, $this->center, 999999)));
        $this->assertSame(200, $status(fn () => app(ScoreArchive::class)->visit($viewer, $this->center, $this->oldVisit)));
        $this->actingAs($outsider)->get("/ar/legacy-scores/{$this->center}/{$this->oldVisit}")->assertNotFound();

        DB::table('visits')->where('id', $this->oldVisit)->update(['deleted_at' => now()]);
        $this->assertSame(404, $status(fn () => app(ScoreArchive::class)->visit($viewer, $this->center, $this->oldVisit)), 'archived visit');
    }

    public function test_visit_screen_embeds_the_archive_and_links_the_weights_only_for_archived_marks(): void
    {
        $this->actingAs($this->account('reader', 'viewer', $this->center));
        $this->get("/en/visits/{$this->center}/{$this->oldVisit}")->assertOk()->assertSee('61.2500')->assertSee('Old scoring weights');
        $this->get("/ar/visits/{$this->center}/{$this->newVisit}")->assertOk()->assertDontSee('61.2500')->assertDontSee(__('legacy-scoring.final_mark'));
        app(CenterContext::class)->restrictTo([$this->other]);
        $this->assertSame(0, LegacyFamilyScore::count(), 'The inherited center scope remains active.');
        app(CenterContext::class)->clear();
    }

    public function test_revoked_access_and_deleted_family_are_rechecked(): void
    {
        $viewer = $this->account('reader', 'viewer', $this->center);
        $archive = app(ScoreArchive::class);
        $archive->visit($viewer, $this->center, $this->oldVisit);
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'visits.view')->update(['revoked_at' => now()]);
        try {
            $archive->visit($viewer, $this->center, $this->oldVisit);
            $this->fail('Revoked access must be denied.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->update(['revoked_at' => null]);
        DB::table('families')->where('id', $this->family)->update(['deleted_at' => now()]);
        $this->actingAs($viewer)->get("/ar/legacy-scores/{$this->center}/{$this->oldVisit}")->assertNotFound();
    }
}
