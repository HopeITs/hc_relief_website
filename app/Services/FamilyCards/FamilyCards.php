<?php

namespace App\Services\FamilyCards;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\FamilyCodes;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The receipt card of a family: the QR (a link with a random token, no personal data), the code, the receiver and, on the back, the
 * distributions of the family. The token is made the first time a card is printed. Needs families.view in the center.
 */
final class FamilyCards
{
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

    public function svg(string $text): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd())))->writeString($text);
    }

    /**
     * @return array{code: string, receiver: string, members: int, programs: list<string>, svg: string, rows: list<object>, blank: int, needs_count: bool}
     */
    public function card(Account $actor, int $center, int $family, ?int $count, string $locale): array
    {
        $this->authorize($actor, $center);
        abort_unless($this->eligible($center, $family), 404);
        $token = $this->tokenFor($actor, $center, $family);
        $row = DB::table('families')->where('id', $family)->first(['code', 'city_id']);
        $ar = $locale === 'ar';
        $receiver = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->where('fm.family_id', $family)->where('fm.is_receiver', true)->whereNull('fm.deleted_at')->whereNull('fm.left_on')
            ->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as n")->value('n');
        $programs = DB::table('family_enrollments as e')->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('e.family_id', $family)->where('e.is_active', true)->whereNull('e.deleted_at')->get(['pr.name_ar', 'pr.name_en'])->map(fn ($p) => $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar))->unique()->values()->all();
        $rows = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('pl.family_id', $family)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->orderByRaw('COALESCE(d.distributed_on, DATE(pl.created_at))')->orderBy('pl.id')->get(['d.name', 'd.distributed_on', 'pl.is_received'])->all();
        $members = (int) DB::table('family_members')->where('family_id', $family)->whereNull('deleted_at')->whereNull('left_on')->count();
        // A family with no distribution generated yet: the printer asks how many boxes the back should have.
        $needsCount = $rows === [] && $count === null;
        $blank = max(0, min(60, ($count ?? 0) - count($rows)));
        $this->audit->record($actor->id, 'families.card_printed', 'succeeded', $center, 'families', $family);

        return ['code' => FamilyCodes::show($row->code, $row->city_id), 'receiver' => (string) $receiver, 'members' => $members, 'programs' => $programs,
            'svg' => $this->svg(route('scan.show', ['locale' => $locale, 'token' => $token])), 'rows' => $rows, 'blank' => $blank, 'needs_count' => $needsCount];
    }
}
