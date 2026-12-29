<?php

namespace App\Services\FamilyCards;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Attachments\AttachmentStore;
use App\Support\FamilyCodes;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The receipt card of a family for a year, in the design of its funder: the QR (a link with a random token, no personal data), the code, the
 * receiver, the partner's logo and, on the back, the year's distributions. One card or all of a partner's families at once. The token is made
 * the first time a card is printed. Needs families.view in the center.
 */
final class FamilyCards
{
    /** Cards on one page of the bulk print: full A4 sheets for both designs (4 and 8 to a sheet). */
    public const BATCH = 80;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    private function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'families.view'), 403);
    }

    /** The family must be active in a program (an enrollment that is on) to get a card. */
    public function eligible(int $center, int $family): bool
    {
        return DB::table('family_enrollments')->where('center_id', $center)->where('family_id', $family)->where('is_active', true)->whereNull('deleted_at')->exists();
    }

    public function tokenFor(Account $actor, int $center, int $family): string
    {
        $this->authorize($actor, $center);
        $row = DB::table('families')->where('id', $family)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'qr_token']);
        abort_if($row === null, 404);
        if ($row->qr_token !== null) {
            return $row->qr_token;
        }
        $token = Str::random(24);
        DB::table('families')->where('id', $family)->update(['qr_token' => $token]);
        $this->audit->record($actor->id, 'families.card_token_created', 'succeeded', $center, 'families', $family);

        return $token;
    }

    public function svg(string $text, string $color = '#000000'): string
    {
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $style = new RendererStyle(240, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb($r, $g, $b)));

        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))->writeString($text));
    }

    /** One card per year; from December on it is the card of the next year. */
    public static function defaultYear(): int
    {
        return (int) now()->year + (now()->month === 12 ? 1 : 0);
    }

    public function card(Account $actor, int $center, int $family, int $year, string $locale): object
    {
        $this->authorize($actor, $center);
        abort_unless($this->eligible($center, $family), 404);
        $card = $this->build($actor, $center, [$family], $year, $locale)[0] ?? abort(404);
        $this->audit->record($actor->id, 'families.card_printed', 'succeeded', $center, 'families', $family);

        return $card;
    }

    /** The partner–program pairs of a center that have active families, for the picker of the bulk page. @return Collection<int, object> */
    public function links(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('partner_programs as pp')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->join('family_enrollments as e', 'e.partner_program_id', '=', 'pp.id')->join('families as f', 'f.id', '=', 'e.family_id')
            ->where('pp.center_id', $center)->where('e.is_active', true)->whereNull('e.deleted_at')->whereNull('f.deleted_at')->whereNull('pp.deleted_at')->whereNull('pa.deleted_at')
            ->groupBy('pp.id', 'pa.name_ar', 'pa.name_en', 'pr.code')->orderBy('pr.code')->orderBy('pa.name_ar')
            ->get(['pp.id', 'pa.name_ar', 'pa.name_en', 'pr.code', DB::raw('COUNT(DISTINCT f.id) as families')]);
    }

    /**
     * The cards of every active family of a partner in a program, by family code, a batch at a time (a page of hundreds of QR codes is slow to print).
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function partnerCards(Account $actor, int $center, int $link, int $year, string $locale): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        abort_unless(DB::table('partner_programs')->where('id', $link)->where('center_id', $center)->whereNull('deleted_at')->exists(), 404);
        $page = DB::table('family_enrollments as e')->join('families as f', 'f.id', '=', 'e.family_id')
            ->where('e.center_id', $center)->where('e.partner_program_id', $link)->where('e.is_active', true)->whereNull('e.deleted_at')->whereNull('f.deleted_at')
            ->orderBy('f.code')->orderBy('f.id')->paginate(self::BATCH, ['f.id'])->withQueryString();
        $cards = $this->build($actor, $center, collect($page->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), $year, $locale);
        if ($cards !== []) {
            $this->audit->record($actor->id, 'families.cards_printed', 'succeeded', $center, 'partner_programs', $link, AccountAuditTrail::changes([], ['cards' => count($cards), 'year' => $year]));
        }

        return $page->setCollection(collect($cards));
    }

    /** At most this many ticked families in one print (their numbers travel in the address). */
    public const PICKED = 300;

    /**
     * The cards of the families ticked in the list, a batch at a time. The inactive ones have no card and are only counted.
     *
     * @param  list<int>  $ids
     * @return array{0: LengthAwarePaginator<int, object>, 1: int}
     */
    public function pickedCards(Account $actor, int $center, array $ids, int $year, string $locale): array
    {
        $this->authorize($actor, $center);
        $ids = array_slice(array_values(array_unique($ids)), 0, self::PICKED);
        $page = DB::table('families as f')->where('f.center_id', $center)->whereNull('f.deleted_at')->whereIn('f.id', $ids ?: [0])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('family_enrollments as e')->whereColumn('e.family_id', 'f.id')->where('e.is_active', true)->whereNull('e.deleted_at'))
            ->orderBy('f.code')->orderBy('f.id')->paginate(self::BATCH, ['f.id'])->withQueryString();
        $found = DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->whereIn('id', $ids ?: [0])->count();
        $cards = $this->build($actor, $center, collect($page->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), $year, $locale);
        if ($cards !== []) {
            $this->audit->record($actor->id, 'families.cards_printed', 'succeeded', $center, null, null, AccountAuditTrail::changes([], ['cards' => count($cards), 'year' => $year]));
        }

        return [$page->setCollection(collect($cards)), $found - $page->total()];
    }

    /**
     * What each card shows. `design` is the funder's: CP (folded, twelve months), MCC (nine payments), or the folded one with the program's own name.
     *
     * @param  list<int>  $ids
     * @return list<object>
     */
    private function build(Account $actor, int $center, array $ids, int $year, string $locale): array
    {
        $families = DB::table('families as f')->join('family_enrollments as e', 'e.family_id', '=', 'f.id')
            ->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('f.center_id', $center)->whereIn('f.id', $ids ?: [0])->whereNull('f.deleted_at')->where('e.is_active', true)->whereNull('e.deleted_at')
            ->get(['f.id', 'f.code', 'f.city_id', 'pr.id as program_id', 'pr.code as program', 'pr.name_ar as program_name', 'pr.logo_path as program_logo',
                'pa.id as partner_id', 'pa.name_ar as partner', 'pa.logo_path as partner_logo'])->keyBy('id');
        $receivers = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereIn('fm.family_id', $ids ?: [0])->where('fm.is_receiver', true)->whereNull('fm.deleted_at')->whereNull('fm.left_on')
            ->orderBy('fm.id')->selectRaw("fm.family_id, TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as n")->get()->groupBy('family_id');
        $payouts = $this->payouts($ids, $year);

        $cards = [];
        foreach ($ids as $id) {
            $f = $families[$id] ?? null;
            if ($f === null) {
                continue;
            }
            $design = $f->program === 'MCC' ? 'mcc' : ($f->program === 'CP' ? 'cp' : 'other');
            // Only what this card's funder gives: a family that moved from one program to another keeps the other card's payments off this one.
            $rows = ($payouts[$id] ?? collect())->where('program_id', $f->program_id)->values();
            $names = ($receivers[$id] ?? collect())->pluck('n');
            $cards[] = (object) ['design' => $design, 'code' => FamilyCodes::show($f->code, $f->city_id), 'receiver' => (string) $names->get(0), 'second' => (string) $names->get(1),
                'partner' => $f->partner, 'partner_logo' => AttachmentStore::logoUrl('partner', (int) $f->partner_id, $f->partner_logo),
                'program' => $f->program_name, 'program_logo' => AttachmentStore::logoUrl('program', (int) $f->program_id, $f->program_logo),
                'svg' => $this->svg(route('scan.show', ['locale' => $locale, 'token' => $this->tokenFor($actor, $center, $id)]), $design === 'mcc' ? '#1f6fb2' : '#000000'),
                'months' => $this->months($rows), 'payments' => $rows->all()];
        }

        return $cards;
    }

    /** The family's rows in the lists of the year; the day and hour are known only when the list has a single appointment. @return Collection<int, Collection<int, object>> */
    private function payouts(array $ids, int $year): Collection
    {
        $rows = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->whereIn('pl.family_id', $ids ?: [0])->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->whereBetween('d.distributed_on', [$year.'-01-01', $year.'-12-31'])->orderBy('d.distributed_on')->orderBy('pl.id')
            ->get(['pl.family_id', 'pl.is_received', 'dp.id as list', 'd.distributed_on', DB::raw('COALESCE(pp.program_id, d.program_id) as program_id')]);
        $slots = DB::table('distribution_slots')->whereIn('distribution_partner_id', $rows->pluck('list')->unique()->all() ?: [0])->whereNull('deleted_at')->whereNull('cancelled_at')->whereNotNull('slot_date')
            ->get(['distribution_partner_id', 'slot_date', 'start_time'])->groupBy('distribution_partner_id');

        return $rows->each(function ($r) use ($slots) {
            $own = $slots[$r->list] ?? collect();
            $slot = $own->count() === 1 ? $own->first() : null;
            $r->month = (int) substr($r->distributed_on, 5, 2);
            $r->date = $slot === null ? null : substr($slot->slot_date, 0, 10);
            $r->time = $slot?->start_time;
        })->groupBy('family_id');
    }

    /**
     * Two distributions in one month share its line: received when both are, and dated only when they agree.
     *
     * @param  Collection<int, object>  $rows
     * @return array<int, object>
     */
    private function months(Collection $rows): array
    {
        return $rows->groupBy('month')->map(function (Collection $r) {
            $dates = $r->map(fn ($x) => [$x->date, $x->time])->unique()->values();
            [$date, $time] = $dates->count() === 1 ? $dates[0] : [null, null];

            return (object) ['date' => $date, 'time' => $time, 'received' => $r->every(fn ($x) => (bool) $x->is_received)];
        })->all();
    }
}
