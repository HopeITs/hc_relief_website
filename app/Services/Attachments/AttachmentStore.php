<?php

namespace App\Services\Attachments;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * T05: private files, limited to what the approved schema stores.
 *  - distribution_attachments: many files per distribution, optionally tied to one of its partners (signed paper lists).
 *  - logo_path on partners (per center) and programs (shared by all centers): one image each.
 * Files live on the private "local" disk and are only served through this service after a capability check in the
 * owning row's center. Deleting an attachment soft-deletes its row and keeps the file (zero data loss); replacing or
 * removing a logo keeps the old file too. Signatures (payout_list_items.signature_path) belong to T18.
 */
final class AttachmentStore
{
    public const DISK = 'local';

    /** Real content types accepted for distribution attachments (checked from the bytes, not the name). */
    public const DOCUMENT_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const DOCUMENT_MAX_KB = 10240;

    public const LOGO_MAX_KB = 2048;

    /** Logo owners: table, center scoped or shared, capability to see and to change. */
    public const LOGOS = [
        'partner' => ['table' => 'partners', 'scoped' => true, 'view' => 'partners.view', 'manage' => 'partners.manage'],
        'program' => ['table' => 'programs', 'scoped' => false, 'view' => null, 'manage' => 'lookups.manage'],
    ];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    /** Refuses and audits. A row found by id answers 404, so other centers cannot learn which ids exist. */
    private function allow(Account $actor, int $center, string $capability, string $event, ?string $subject = null, ?int $id = null, int $status = 403): void
    {
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, $capability)) {
            $this->audit->record($actor->id, $event, 'denied', $center, $subject, $id);
            abort($status);
        }
    }

    // Distribution attachments ------------------------------------------------------------------------------------

    /** The distribution in that center (and the partner row of it, when given); 404 for anything else. */
    private function distribution(int $center, int $distribution, ?int $partner): object
    {
        $row = DB::table('distributions')->where('center_id', $center)->where('id', $distribution)->whereNull('deleted_at')->first(['id', 'center_id']);
        abort_if($row === null, 404);
        if ($partner !== null) {
            abort_unless(DB::table('distribution_partners')->where('center_id', $center)->where('distribution_id', $distribution)
                ->where('id', $partner)->whereNull('deleted_at')->exists(), 404);
        }

        return $row;
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'distributions.manage');
    }

    /**
     * Attachments of a distribution. With a partner: that partner's files plus those of the whole distribution;
     * without one: every file of the distribution.
     *
     * @return Collection<int, object>
     */
    public function list(Account $actor, int $center, int $distribution, ?int $partner = null): Collection
    {
        $this->allow($actor, $center, 'distributions.view', 'attachments.listed', 'distributions', $distribution);
        $this->distribution($center, $distribution, $partner);

        return DB::table('distribution_attachments as a')->leftJoin('accounts as u', 'u.id', '=', 'a.created_by')
            ->where('a.center_id', $center)->where('a.distribution_id', $distribution)->whereNull('a.deleted_at')
            ->when($partner !== null, fn ($q) => $q->where(fn ($q) => $q->where('a.distribution_partner_id', $partner)->orWhereNull('a.distribution_partner_id')))
            ->orderByDesc('a.created_at')->orderByDesc('a.id')
            ->get(['a.id', 'a.distribution_partner_id', 'a.original_name', 'a.mime_type', 'a.size_bytes', 'a.legacy_id', 'a.created_at', 'u.name as uploaded_by']);
    }

    public function store(Account $actor, int $center, int $distribution, ?int $partner, mixed $file): int
    {
        $this->allow($actor, $center, 'distributions.manage', 'attachments.uploaded', 'distributions', $distribution);
        $this->distribution($center, $distribution, $partner);
        [$mime, $extension] = $this->validated($file, self::DOCUMENT_TYPES, self::DOCUMENT_MAX_KB);
        $path = $this->put($file, "attachments/{$center}/distributions/{$distribution}", $extension);
        try {
            return DB::transaction(function () use ($actor, $center, $distribution, $partner, $file, $mime, $path) {
                $this->distribution($center, $distribution, $partner);
                $data = ['center_id' => $center, 'distribution_id' => $distribution, 'distribution_partner_id' => $partner, 'file_path' => $path,
                    'original_name' => self::cleanName($file->getClientOriginalName(), self::DOCUMENT_TYPES[$mime]), 'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(), 'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
                $id = (int) DB::table('distribution_attachments')->insertGetId($data);
                $this->audit->record($actor->id, 'attachments.uploaded', 'succeeded', $center, 'distribution_attachments', $id,
                    AccountAuditTrail::changes([], array_intersect_key($data, array_flip(['distribution_id', 'distribution_partner_id', 'original_name', 'mime_type', 'size_bytes']))));

                return $id;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }
    }

    /** The attachment row, only through a center the account may read distributions in; 404 when unknown or deleted. */
    private function attachment(Account $actor, int $id, string $capability, string $event): object
    {
        $row = DB::table('distribution_attachments')->where('id', $id)->whereNull('deleted_at')->first();
        abort_if($row === null, 404);
        $this->allow($actor, (int) $row->center_id, $capability, $event, 'distribution_attachments', $id,
            $this->access->check($actor, (int) $row->center_id, 'distributions.view') ? 403 : 404);

        return $row;
    }

    public function delete(Account $actor, int $id): void
    {
        $row = $this->attachment($actor, $id, 'distributions.manage', 'attachments.deleted');
        DB::transaction(function () use ($actor, $row) {
            $updated = DB::table('distribution_attachments')->where('id', $row->id)->whereNull('deleted_at')
                ->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            abort_if($updated === 0, 404);
            $this->audit->record($actor->id, 'attachments.deleted', 'succeeded', (int) $row->center_id, 'distribution_attachments', (int) $row->id,
                [['field' => 'original_name', 'before' => $row->original_name, 'after' => null]]);
        });
    }

    public function download(Account $actor, int $id, bool $asAttachment = false): StreamedResponse
    {
        $row = $this->attachment($actor, $id, 'distributions.view', 'attachments.downloaded');
        $this->audit->record($actor->id, 'attachments.downloaded', 'succeeded', (int) $row->center_id, 'distribution_attachments', (int) $row->id);

        return $this->respond($row->file_path, $row->mime_type, $row->original_name, $asAttachment, self::DOCUMENT_TYPES);
    }

    // Logos -------------------------------------------------------------------------------------------------------

    /** @return array{table: string, scoped: bool, view: ?string, manage: string} */
    private function logoOwner(string $owner): array
    {
        return self::LOGOS[$owner] ?? abort(404);
    }

    private function logoRow(string $owner, int $id, ?int $center, bool $lock = false): object
    {
        $definition = $this->logoOwner($owner);
        $row = DB::table($definition['table'])->where('id', $id)
            ->when($definition['scoped'], fn ($q) => $q->where('center_id', $center)->whereNull('deleted_at'))
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** Partners: the center is the partner's own. Programs are shared, so the center is where lookups.manage is held. */
    public function storeLogo(Account $actor, string $owner, int $id, int $center, mixed $file): string
    {
        $definition = $this->logoOwner($owner);
        $this->allow($actor, $center, $definition['manage'], 'attachments.logo_changed', $definition['table'], $id);
        $this->logoRow($owner, $id, $center);
        [, $extension] = $this->validated($file, self::IMAGE_TYPES, self::LOGO_MAX_KB);
        $folder = $definition['scoped'] ? "logos/{$center}/{$definition['table']}/{$id}" : "logos/{$definition['table']}/{$id}";
        $path = $this->put($file, $folder, $extension);
        try {
            $this->setLogo($actor, $owner, $id, $center, $path);
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }

        return $path;
    }

    /** Removes the reference only; the earlier file stays on the private disk. */
    public function removeLogo(Account $actor, string $owner, int $id, int $center): void
    {
        $definition = $this->logoOwner($owner);
        $this->allow($actor, $center, $definition['manage'], 'attachments.logo_changed', $definition['table'], $id);
        $this->setLogo($actor, $owner, $id, $center, null);
    }

    private function setLogo(Account $actor, string $owner, int $id, int $center, ?string $path): void
    {
        $definition = $this->logoOwner($owner);
        DB::transaction(function () use ($actor, $definition, $owner, $id, $center, $path) {
            $before = $this->logoRow($owner, $id, $center, true);
            if ($before->logo_path === $path) {
                return;
            }
            $data = ['logo_path' => $path, 'updated_at' => now()];
            if ($definition['scoped']) {
                $data['updated_by'] = $actor->id;
            }
            DB::table($definition['table'])->where('id', $id)->update($data);
            $this->audit->record($actor->id, 'attachments.logo_changed', 'succeeded', $center, $definition['table'], $id,
                [['field' => 'logo_path', 'before' => $before->logo_path, 'after' => $path]]);
        });
    }

    /** The URL of a logo for an <img>, or null; the version part changes when the file does. */
    public static function logoUrl(string $owner, int $id, ?string $path): ?string
    {
        return $path === null || $path === '' ? null
            : route('attachments.logo', ['locale' => app()->getLocale(), 'owner' => $owner, 'id' => $id, 'v' => substr(sha1($path), 0, 10)]);
    }

    public function logo(Account $actor, string $owner, int $id): StreamedResponse
    {
        $definition = $this->logoOwner($owner);
        $row = DB::table($definition['table'])->where('id', $id)->when($definition['scoped'], fn ($q) => $q->whereNull('deleted_at'))->first();
        abort_if($row === null || $row->logo_path === null, 404);
        AccountAccess::forget();
        $allowed = $definition['scoped'] ? $this->access->check($actor, (int) $row->center_id, $definition['view']) : $this->access->anyCenters($actor)->isNotEmpty();
        abort_unless($allowed, 404);
        $mime = Storage::disk(self::DISK)->exists($row->logo_path) ? (string) Storage::disk(self::DISK)->mimeType($row->logo_path) : '';

        return $this->respond($row->logo_path, $mime, 'logo.'.(self::IMAGE_TYPES[$mime] ?? 'bin'), false, self::IMAGE_TYPES);
    }

    // Shared ------------------------------------------------------------------------------------------------------

    /** @return array{0: string, 1: string} the type read from the bytes (never the browser's claim) and the extension to store under */
    private function validated(mixed $file, array $types, int $maxKb): array
    {
        $extensions = implode(',', array_unique([...array_values($types), ...(in_array('jpg', $types, true) ? ['jpeg'] : [])]));
        $names = strtoupper(str_replace(',', ', ', $extensions));
        $messages = ['file.required' => __('attachments.errors.required'), 'file.file' => __('attachments.errors.failed'), 'file.uploaded' => __('attachments.errors.failed'),
            'file.max' => __('attachments.errors.size', ['size' => round($maxKb / 1024, 1)]), 'file.extensions' => __('attachments.errors.type', ['types' => $names])];
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'max:'.$maxKb, 'extensions:'.$extensions]], $messages)->validate();
        /** @var UploadedFile $file */
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());
        if (! isset($types[$mime])) {
            throw ValidationException::withMessages(['file' => $messages['file.extensions']]);
        }

        return [$mime, $types[$mime]];
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }

    private function put(UploadedFile $file, string $folder, string $extension): string
    {
        $path = $folder.'/'.Str::ulid()->toBase32().'.'.$extension;
        abort_unless(Storage::disk(self::DISK)->putFileAs($folder, $file, basename($path)) !== false, 500);

        return $path;
    }

    public static function cleanName(string $name, string $extension): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', basename(str_replace('\\', '/', $name))) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', ' .');
        if ($name === '') {
            $name = 'file.'.$extension;
        }

        return mb_substr($name, -255);
    }

    /** Streams a stored file. Only known safe types are shown in the browser; anything else is downloaded as bytes. */
    private function respond(string $path, string $mime, string $name, bool $asAttachment, array $inlineTypes): StreamedResponse
    {
        $path = str_replace('\\', '/', $path);
        abort_if($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path) === 1, 404);
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($path), 404);
        $inline = ! $asAttachment && isset($inlineTypes[$mime]);

        return $disk->response($path, $name, [
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ], $inline ? 'inline' : 'attachment');
    }
}
