<?php

namespace App\Services\Signatures;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Payouts\PartnerScope;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * T18: the beneficiary signs on a tablet or phone and the family row becomes "received" in one step.
 * `sign()` accepts the canvas PNG as a data URL, checks the bytes (real PNG, bounded size and dimensions, not blank when GD is
 * available), stores it on the private disk and calls the single receipt contract `PayoutReceipts::receive()` with method `signature`;
 * if anything fails the file is removed and nothing is recorded. `image()` serves the PNG after a distributions.view check in the
 * row's center, and records the viewing. Who signed (free text, optional), the staff account and the time are audited.
 * Files are never deleted by the app (zero data loss) except a file whose receipt failed in the same call.
 */
final class PayoutSignatures
{
    public const MAX_BYTES = 262144;

    private const PREFIX = 'data:image/png;base64,';

    public function __construct(private PayoutReceipts $receipts, private AccountAccess $access, private AccountAuditTrail $audit) {}

    /** @return array{bytes: string, width: int, height: int} */
    private function decode(mixed $dataUrl): array
    {
        $fail = fn () => throw ValidationException::withMessages(['signature' => __('payouts.errors.signature_invalid')]);
        if (! is_string($dataUrl) || ! str_starts_with($dataUrl, self::PREFIX) || strlen($dataUrl) > self::MAX_BYTES * 4 / 3 + 100) {
            $fail();
        }
        $bytes = base64_decode(substr($dataUrl, strlen(self::PREFIX)), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_BYTES || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            $fail();
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] < 100 || $info[0] > 1600 || $info[1] < 40 || $info[1] > 800) {
            $fail();
        }
        if (function_exists('imagecreatefromstring') && ! $this->hasInk($bytes, $info[0], $info[1])) {
            throw ValidationException::withMessages(['signature' => __('payouts.errors.signature_blank')]);
        }

        return ['bytes' => $bytes, 'width' => $info[0], 'height' => $info[1]];
    }

    /** At least a few visible pixels on the canvas (sampled), so an empty pad cannot confirm a receipt. */
    private function hasInk(string $bytes, int $w, int $h): bool
    {
        $im = @imagecreatefromstring($bytes);
        if ($im === false) {
            return false;
        }
        $ink = 0;
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $c = imagecolorat($im, $x, $y);
                $alpha = ($c >> 24) & 0x7F;
                $white = ($c & 0xFFFFFF) === 0xFFFFFF;
                if ($alpha < 100 && ! $white && ++$ink >= 20) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Stores the signature and records the receipt atomically. */
    public function sign(Account $actor, int $center, int $partnerId, int $familyId, mixed $dataUrl, string $signer = '', ?string $date = null, ?array $proxy = null): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'payouts.receive') || app(PartnerScope::class)->allowsList($actor, $center, $partnerId), 403);
        $signer = trim(preg_replace('/\s+/u', ' ', $signer));
        if (mb_strlen($signer) > 100) {
            throw ValidationException::withMessages(['signer' => __('payouts.errors.signer')]);
        }
        $png = $this->decode($dataUrl);
        $path = "signatures/{$center}/{$partnerId}/{$familyId}-".Str::uuid().'.png';
        Storage::disk('local')->put($path, $png['bytes']);

        try {
            DB::transaction(function () use ($actor, $center, $partnerId, $familyId, $path, $signer, $date, $proxy) {
                // Whoever came instead of the registered receiver is the one who signed.
                $signer = $this->receipts->receive($actor, $center, $partnerId, $familyId, ['method' => 'signature', 'signature_path' => $path, 'proxy' => $proxy] + ($date === null ? [] : ['date' => $date])) ?? $signer;
                $this->audit->record($actor->id, 'payouts.signed', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId, 'signer' => $signer]));
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function image(Account $actor, int $center, int $partnerId, int $familyId): StreamedResponse
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.view') || app(PartnerScope::class)->allowsList($actor, $center, $partnerId), 403);
        $path = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('pl.center_id', $center)->where('dp.center_id', $center)->where('pl.distribution_partner_id', $partnerId)->where('pl.family_id', $familyId)
            ->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('pl.receipt_method', 'signature')->value('pl.signature_path');
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);
        $this->audit->record($actor->id, 'payouts.signature_viewed', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId]));

        return Storage::disk('local')->response($path, 'signature.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }
}
