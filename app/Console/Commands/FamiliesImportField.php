<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Attachments\AttachmentStore;
use App\Services\Distributions\Contents\Catalogue;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Forms\StandardForms;
use App\Services\People\MemberCounts;
use App\Support\FamilyCodes;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Enters the families the field teams surveyed in Hama and Damascus with their members, relief and medical answers, and the distributions
 * they signed for, from a prepared folder (data.json and the scanned lists) that is private and never in the repository.
 *
 * One transaction; repeating it adds only what is missing. The relief form's source reference is what tells an entered family. Numbers are
 * given at run time after the last one of each letter. A family held for an answer is not entered: its signed row stays in the list without
 * a family, and gets it on a later run once the file is corrected.
 */
class FamiliesImportField extends Command
{
    protected $signature = 'families:import-field {folder : folder with data.json and the PDF lists} {--by= : username the entries are recorded under} {--center=1} {--dry-run : do everything, then take it back}';

    protected $description = 'Enter surveyed families, their forms and their signed distributions from a prepared folder';

    private int $center;

    private Account $actor;

    /** @var array<string, int> */
    private array $done = [];

    /** @var list<string> */
    private array $attention = [];

    /** @var array<string, int> source reference => family id */
    private array $families = [];

    /** @var array<string, int> city letter => id */
    private array $cities = [];

    public function handle(AccountAuditTrail $audit, StandardForms $forms, AttachmentStore $files, Catalogue $catalogue): int
    {
        $folder = rtrim((string) $this->argument('folder'), '/\\');
        $data = is_file($folder.'/data.json') ? json_decode((string) file_get_contents($folder.'/data.json'), true) : null;
        $actor = Account::query()->where('username', (string) $this->option('by'))->first();
        if (! is_array($data) || $actor === null) {
            $this->error($actor === null ? 'Give an existing username with --by=' : 'No readable data.json in that folder.');

            return self::FAILURE;
        }
        $this->actor = $actor;
        $this->center = (int) $this->option('center');
        $this->cities = DB::table('cities')->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();
        $lists = [];

        DB::beginTransaction();
        try {
            $forms->ensure($actor, $this->center);
            $this->enterFamilies($data, $audit);
            $lists = $this->enterDistributions($data, $audit, $catalogue);
            $this->option('dry-run') ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if (! $this->option('dry-run')) {
            $this->attach($folder, $lists, $files);
        }
        $this->table(['what', $this->option('dry-run') ? 'would be' : 'done'], collect($this->done)->map(fn ($n, $what) => [$what, $n])->values()->all());
        foreach ($this->attention as $line) {
            $this->warn($line);
        }

        return self::SUCCESS;
    }

    private function count(string $what, int $by = 1): void
    {
        $this->done[$what] = ($this->done[$what] ?? 0) + $by;
    }

    /** @return array<string, mixed> */
    private function stamp(): array
    {
        return ['center_id' => $this->center, 'created_by' => $this->actor->id, 'updated_by' => $this->actor->id, 'created_at' => now(), 'updated_at' => now()];
    }

    /** National numbers are compared without the zeros in front: the desktop dropped them. */
    private static function bare(?string $number): string
    {
        return ltrim((string) $number, '0');
    }

    private function enterFamilies(array $data, AccountAuditTrail $audit): void
    {
        $relief = StandardForms::form($this->center, 'relief');
        $medical = StandardForms::form($this->center, 'medical');
        $this->families = DB::table('form_submissions')->where('form_id', $relief['id'])->whereNotNull('source_ref')->pluck('family_id', 'source_ref')->map(fn ($id) => (int) $id)->all();
        $known = DB::table('people')->where('center_id', $this->center)->whereNull('deleted_at')->whereNotNull('national_number')->pluck('national_number')
            ->mapWithKeys(fn ($n) => [self::bare($n) => true])->all();
        $relations = DB::table('relations')->pluck('id', 'name_ar');
        $residences = DB::table('residences')->pluck('id', 'name_ar');
        $present = DB::table('person_statuses')->where('is_active_member', true)->orderByRaw("name_ar = 'مقيم' DESC")->orderBy('id')->value('id');
        $syrian = DB::table('nationalities')->where('name_ar', 'سوري')->value('id');
        $denominations = DB::table('denominations')->pluck('id', 'name_ar');
        $areas = DB::table('areas')->where('center_id', $this->center)->pluck('id', 'name_ar');
        $next = $this->lastNumbers($data);

        foreach ($data['families'] as $f) {
            if (isset($this->families[$f['ref']])) {
                $this->count('families already entered');

                continue;
            }
            if ($f['held']) {
                $this->count('families held for an answer');

                continue;
            }
            if ($f['existing'] !== null) {
                $id = DB::table('families')->where('center_id', $this->center)->where('code', $f['existing'])->whereNull('deleted_at')->value('id');
                if ($id === null) {
                    $this->attention[] = "Family {$f['existing']} is not in this database; its forms and signed row have no family.";

                    continue;
                }
                $this->count('families we already had, forms added');
            } else {
                $head = collect($f['members'])->firstWhere('head', true);
                if ($head['national_number'] !== null && isset($known[self::bare($head['national_number'])])) {
                    // Entered on the desktop since the review: not a second time.
                    $this->attention[] = "Not entered, the national number of {$f['head_name']} is already in the data (survey {$f['ref']}).";

                    continue;
                }
                if (! isset($areas[$f['area']])) {
                    $areas[$f['area']] = DB::table('areas')->insertGetId(['center_id' => $this->center, 'name_ar' => $f['area'], 'name_en' => $data['areas'][$f['area']] ?? null, 'sort_order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    $this->count('areas');
                }
                $number = $next[$f['letter']] = $next[$f['letter']] + 1;
                $code = sprintf('%s%04d', $f['letter'], $number);
                if ($f['expected'] !== null && $f['expected'] !== $code) {
                    $this->count('families with another number than in the review');
                }
                if (! isset($denominations[$f['denomination']])) {
                    throw new \RuntimeException("Unknown denomination {$f['denomination']}.");
                }
                $id = DB::table('families')->insertGetId(['code' => $code, 'city_id' => $this->cities[$f['city']], 'denomination_id' => $denominations[$f['denomination']], 'area_id' => $areas[$f['area']],
                    'booklet_number' => $f['booklet'], 'mobile' => $f['mobile'], 'mobile_2' => $f['mobile_2'], 'notes' => $f['notes']] + $this->stamp());
                $this->enterMembers((int) $id, $f, $relations, $present, $residences[$f['city'] === 'H' ? 'حماه' : 'دمشق'] ?? null, $syrian);
                $audit->record($this->actor->id, 'families.imported', 'succeeded', $this->center, 'families', (int) $id,
                    [['field' => 'code', 'after' => $code], ['field' => 'members', 'after' => count($f['members'])], ['field' => 'source', 'after' => $f['ref']]]);
                $this->count('families');
            }
            $this->families[$f['ref']] = (int) $id;
            $this->enterForm($relief, (int) $id, $f, $f['relief']);
            $this->enterForm($medical, (int) $id, $f, $f['medical']);
        }
    }

    /** The last number of each letter: ours, or the reviewed one where this copy is behind it. @return array<string, int> */
    private function lastNumbers(array $data): array
    {
        $last = $data['last'];
        foreach (DB::table('families')->where('center_id', $this->center)->whereNotIn('code', $data['ignore_codes'])->pluck('code') as $code) {
            if (preg_match('/\A([A-Z])(\d{4})\z/', (string) $code, $m) === 1 && isset($last[$m[1]])) {
                $last[$m[1]] = max($last[$m[1]], (int) $m[2]);
            }
        }
        foreach (array_unique(array_column($data['families'], 'letter')) as $letter) {
            $last[$letter] ?? throw new \RuntimeException("No last number for letter {$letter}.");
        }

        return $last;
    }

    private function enterMembers(int $family, array $f, $relations, ?int $status, ?int $residence, ?int $nationality): void
    {
        $members = $states = [];
        foreach ($f['members'] as $m) {
            if ($m['relation'] !== null && ! isset($relations[$m['relation']])) {
                throw new \RuntimeException("Unknown relation {$m['relation']}.");
            }
            $person = DB::table('people')->insertGetId(['first_name' => $m['first'], 'father_name' => $m['father'], 'last_name' => $m['last'], 'birth_date' => $m['birth'], 'sex' => $m['sex'],
                'nationality_id' => $nationality, 'national_number' => $m['national_number'], 'is_beneficiary' => false] + $this->stamp());
            $members[] = ['family_id' => $family, 'person_id' => $person, 'relation_id' => $m['relation'] === null ? null : $relations[$m['relation']], 'is_receiver' => $m['head'], 'joined_on' => $f['filled_on']] + $this->stamp();
            $states[] = ['family_id' => $family, 'person_id' => $person, 'person_status_id' => $status, 'residence_id' => $residence, 'recorded_on' => $f['filled_on'], 'is_current' => true] + $this->stamp();
        }
        DB::table('family_members')->insert($members);
        DB::table('person_status_history')->insert($states);
        MemberCounts::snapshot($this->center, $family, 'استمارة ميدانية '.$f['filled_on'], $this->actor->id);
        $this->count('members', count($members));
    }

    /** @param array{id: int, questions: array<string, int>} $form */
    private function enterForm(array $form, int $family, array $f, array $answers): void
    {
        if ($answers === []) {
            return;
        }
        $id = DB::table('form_submissions')->insertGetId(['form_id' => $form['id'], 'family_id' => $family, 'filled_on' => $f['filled_on'], 'filled_by_name' => $f['filled_by'] ?: null, 'source_ref' => $f['ref']] + $this->stamp());
        $rows = [];
        foreach ($answers as $key => $values) {
            $question = $form['questions'][$key] ?? throw new \RuntimeException("The form has no question {$key}.");
            foreach ((array) $values as $value) {
                $rows[] = ['center_id' => $this->center, 'form_submission_id' => $id, 'form_question_id' => $question, 'value' => $value, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('form_answers')->insert($rows);
        $this->count('forms filled');
    }

    /** @return list<array{distribution: int, partner: int, date: string, pdf: string, pdf_name: string}> */
    private function enterDistributions(array $data, AccountAuditTrail $audit, Catalogue $catalogue): array
    {
        $surveys = collect($data['families'])->keyBy('ref');
        $sizes = DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->whereIn('m.family_id', array_values($this->families) ?: [0])->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')
            ->groupBy('m.family_id')->pluck(DB::raw('COUNT(*)'), 'm.family_id')->all();
        $program = DB::table('programs')->where('code', 'CP')->value('id') ?? throw new \RuntimeException('Program CP is missing.');
        $lists = [];
        foreach ($data['distributions'] as $d) {
            $city = $this->cities[$d['city']];
            // The money is not known yet; 0 until the team enters it.
            $budget = DB::table('budgets')->where('center_id', $this->center)->where('name', $d['budget'])->value('id')
                ?? DB::table('budgets')->insertGetId(['name' => $d['budget'], 'program_id' => $program, 'amount' => 0, 'currency' => 'SYP', 'kind' => 'in_kind', 'city_id' => $city, 'starts_on' => $d['month'],
                    'notes' => 'المبلغ غير معروف بعد. اكتبوه هنا عند وصوله.'] + $this->stamp());
            $distribution = DB::table('distributions')->where('center_id', $this->center)->where('name', $d['name'])->value('id');
            if ($distribution === null) {
                $distribution = DB::table('distributions')->insertGetId(['program_id' => $program, 'name' => $d['name'], 'kind' => 'in_kind', 'distributed_on' => $d['month'], 'audience' => 'manual', 'budget_id' => $budget,
                    'city_id' => $city, 'notes' => 'أُدخلت من القوائم الموقّعة ورقياً؛ القوائم مرفقة.'] + $this->stamp());
                foreach ([['سلة غذائية', 'food'], ['سلة نظافة', 'hygiene']] as [$name, $kind]) {
                    $category = DB::table('item_categories')->where('name_ar', $kind === 'food' ? 'غذائية' : 'نظافة')->value('id');
                    $item = $catalogue->match($this->actor, $this->center, $name, 'سلة', $category === null ? null : (int) $category);
                    DB::table('distribution_items')->insert(['distribution_id' => $distribution, 'item_name' => $name, 'unit' => 'سلة', 'quantity' => 1, 'basis' => 'per_family', 'catalog_item_id' => $item->id, 'category_id' => $item->category_id] + $this->stamp());
                }
                $audit->record($this->actor->id, 'distributions.imported', 'succeeded', $this->center, 'distributions', (int) $distribution, [['field' => 'name', 'after' => $d['name']], ['field' => 'lists', 'after' => count($d['lists'])]]);
                $this->count('distributions');
            }
            $items = DB::table('distribution_items as i')->leftJoin('item_categories as c', 'c.id', '=', 'i.category_id')->where('i.distribution_id', $distribution)->whereNull('i.deleted_at')
                ->get(['i.item_name', 'i.unit', 'i.quantity', 'i.basis', 'i.rule', 'i.distribution_kit_id', 'c.name_ar as category']);
            foreach ($d['lists'] as $l) {
                $partner = DB::table('distribution_partners')->where('distribution_id', $distribution)->where('title', $l['title'])->whereNull('deleted_at')->value('id');
                if ($partner === null) {
                    $partner = DB::table('distribution_partners')->insertGetId(['distribution_id' => $distribution, 'title' => $l['title'], 'list_approved' => true, 'list_approved_at' => now(), 'list_approved_by' => $this->actor->id] + $this->stamp());
                    DB::table('distribution_slots')->insert(['distribution_partner_id' => $partner, 'slot_date' => $l['date'], 'location' => $l['title']] + $this->stamp());
                    $this->count('lists');
                }
                $this->enterRows((int) $distribution, (int) $partner, $l, $surveys, $sizes, $items);
                $lists[] = ['distribution' => (int) $distribution, 'partner' => (int) $partner, 'date' => $l['date'], 'pdf' => $l['pdf'], 'pdf_name' => $l['pdf_name']];
            }
        }

        return $lists;
    }

    /** One row per printed line. Its note says where the signature is in the PDF, and is how a repeated run finds the row. */
    private function enterRows(int $distribution, int $partner, array $l, $surveys, array $sizes, $items): void
    {
        $there = DB::table('payout_list_items')->where('distribution_partner_id', $partner)->whereNull('deleted_at')->get(['id', 'family_id', 'manual_reason'])
            ->keyBy(fn ($r) => explode(' · ', (string) $r->manual_reason)[1] ?? 'row '.$r->id);
        $rows = $targets = [];
        foreach ($l['rows'] as $r) {
            $f = $surveys[$r['ref']];
            $family = $this->families[$r['ref']] ?? null;
            $members = $family === null ? count($f['members']) : (int) ($sizes[$family] ?? 0);
            $target = ['distribution_id' => $distribution, 'distribution_partner_id' => $partner, 'family_id' => $family, 'source' => 'manual'] + $this->stamp();
            $reason = "صفحة {$r['page']}، سطر {$r['line']} · {$r['printed']}".($family === null ? ' · بلا عائلة بعد: '.$f['head_name'] : '').($r['note'] ? ' · '.$r['note'] : '');
            if ($old = $there->get($r['printed'])) {
                if ($old->family_id === null && $family !== null) {
                    DB::table('payout_list_items')->where('id', $old->id)->update(['family_id' => $family, 'members_count' => $members, 'manual_reason' => $reason, 'updated_by' => $this->actor->id, 'updated_at' => now()]);
                    $targets[] = $target;
                    $this->count('signed rows that got their family');
                }

                continue;
            }
            $rows[] = ['distribution_partner_id' => $partner, 'family_id' => $family, 'members_count' => $members, 'items' => json_encode(Entitlement::lines($items, [], $members), JSON_UNESCAPED_UNICODE),
                'is_received' => $r['received'], 'received_at' => $r['received'] ? $l['date'].' 12:00:00' : null, 'receipt_method' => $r['received'] ? 'manual' : null, 'manual_reason' => mb_substr($reason, 0, 255),
                'proxy_name' => $r['proxy']['name'] ?? null, 'proxy_relation' => $r['proxy']['relation'] ?? null, 'proxy_outside' => $r['proxy']['outside'] ?? null] + $this->stamp();
            if ($family === null) {
                $this->count('signed rows without a family');
            } else {
                $targets[] = $target;
            }
            $this->count($r['received'] ? 'rows received' : 'rows not received');
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('payout_list_items')->insert($chunk);
        }
        foreach (array_chunk($targets, 300) as $chunk) {
            DB::table('distribution_targets')->insert($chunk);
        }
    }

    private function attach(string $folder, array $lists, AttachmentStore $files): void
    {
        $category = DB::table('attachment_categories')->where('code', 'signed_list')->value('id');
        foreach ($lists as $l) {
            $path = $folder.'/'.$l['pdf'];
            if (! is_file($path)) {
                $this->attention[] = "The file {$l['pdf']} is missing; its list has no PDF.";
            } elseif (! DB::table('attachments')->where('distribution_partner_id', $l['partner'])->where('title', pathinfo($l['pdf_name'], PATHINFO_FILENAME))->whereNull('deleted_at')->exists()) {
                $files->store($this->actor, $this->center, 'distribution', $l['distribution'], new UploadedFile($path, $l['pdf_name'], 'application/pdf', null, true),
                    ['category_id' => $category, 'title' => pathinfo($l['pdf_name'], PATHINFO_FILENAME), 'document_date' => $l['date']], $l['partner']);
                $this->count('PDF lists attached');
            }
        }
        FamilyCodes::forget();
    }
}
