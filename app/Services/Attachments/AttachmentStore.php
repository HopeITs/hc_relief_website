<?php

namespace App\Services\Attachments;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\Filters\Multi;
use finfo;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * T05 + schema v5: private files.
 *  - attachments: paper documents of one record each (OWNERS): family, person, visit, partner, program, distribution
 *    (optionally one partner of it: signed paper lists) or complaint, with category, title, note and document date.
 *  - logo_path on partners (per center) and programs (shared by all centers): one image each.
 * Files live on the private "local" disk and are only served through this service after a capability check in the
 * file's center, with the capability of the record kind it belongs to. Deleting an attachment soft-deletes its row
 * and keeps the file (zero data loss); replacing or removing a logo keeps the old file too.
 * Signatures (payout_list_items.signature_path) belong to T18.
 */
final class AttachmentStore
{
    public const DISK = 'local';

    /** Real content types accepted for attachments (checked from the bytes, not the name). */
    public const DOCUMENT_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const DOCUMENT_MAX_KB = 10240;

    public const LOGO_MAX_KB = 2048;

    /**
     * Record kinds that carry attachments: table, owner column, folder, capability to see and to change.
     * Programs are shared by all centers: their files belong to the center they were added in, any account of that
     * center may read them (view null) and lookups.manage changes them.
     */
    public const OWNERS = [
        'family' => ['table' => 'families', 'column' => 'family_id', 'folder' => 'families', 'view' => 'families.view', 'manage' => 'families.manage', 'scoped' => true],
        'person' => ['table' => 'people', 'column' => 'person_id', 'folder' => 'people', 'view' => 'people.view', 'manage' => 'people.manage', 'scoped' => true],
        'visit' => ['table' => 'visits', 'column' => 'visit_id', 'folder' => 'visits', 'view' => 'visits.view', 'manage' => 'visits.manage', 'scoped' => true],
        'partner' => ['table' => 'partners', 'column' => 'partner_id', 'folder' => 'partners', 'view' => 'partners.view', 'manage' => 'partners.manage', 'scoped' => true],
        'program' => ['table' => 'programs', 'column' => 'program_id', 'folder' => 'programs', 'view' => null, 'manage' => 'lookups.manage', 'scoped' => false],
        'distribution' => ['table' => 'distributions', 'column' => 'distribution_id', 'folder' => 'distributions', 'view' => 'distributions.view', 'manage' => 'distributions.manage', 'scoped' => true],
        'complaint' => ['table' => 'complaints', 'column' => 'complaint_id', 'folder' => 'complaints', 'view' => 'complaints.view', 'manage' => 'complaints.manage', 'scoped' => true],
    ];

    /** Columns an uploader may set besides the file. */
    public const DETAILS = ['category_id', 'title', 'note', 'document_date'];

    /** Logo owners: table, center scoped or shared, capability to see and to change. */
    public const LOGOS = [
        'partner' => ['table' => 'partners', 'scoped' => true, 'view' => 'partners.view', 'manage' => 'partners.manage'],
        'program' => ['table' => 'programs', 'scoped' => false, 'view' => null, 'manage' => 'lookups.manage'],
    ];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    /** Refuses and audits. A row found by id answers 404, so other centers cannot learn which ids exist. */
    private function allow(Account $actor, int $center, ?string $capability, string $event, ?string $subject = null, ?int $id = null, int $status = 403): void
    {
        if (! $this->may($actor, $center, $capability)) {
            $this->audit->record($actor->id, $event, 'denied', $center, $subject, $id);
            abort($status);
        }
    }

    /** A null capability means "any grant in that center". */
    private function may(Account $actor, int $center, ?string $capability): bool
    {
        AccountAccess::forget();

        return $capability === null ? $this->access->anyCenters($actor)->contains('id', $center) : $this->access->check($actor, $center, $capability);
    }

    // Attachments -------------------------------------------------------------------------------------------------

    /** @return array{table: string, column: string, folder: string, view: ?string, manage: string, scoped: bool} */
    public static function owner(string $owner): array
    {
        return self::OWNERS[$owner] ?? abort(404);
    }

    /** The owner kind of a stored row: the one owner column that is set. */
    public static function ownerOf(object $row): string
    {
        foreach (self::OWNERS as $kind => $definition) {
            if ($row->{$definition['column']} !== null) {
                return $kind;
            }
        }
        throw new \LogicException("Attachment {$row->id} has no owner.");
    }

    /** The record in that center (shared programs: anywhere), and the partner row of a distribution when given; 404 otherwise. */
    private function record(int $center, string $owner, int $id, ?int $partner = null): void
    {
        $definition = self::owner($owner);
        abort_unless(DB::table($definition['table'])->where('id', $id)
            ->when($definition['scoped'], fn ($q) => $q->where('center_id', $center))
            ->when($owner !== 'program', fn ($q) => $q->whereNull('deleted_at'))->exists(), 404);
        abort_if($partner !== null && $owner !== 'distribution', 404);
        if ($partner !== null) {
            abort_unless(DB::table('distribution_partners')->where('center_id', $center)->where('distribution_id', $id)
                ->where('id', $partner)->whereNull('deleted_at')->exists(), 404);
        }
    }

    public function canView(Account $actor, int $center, string $owner): bool
    {
        return $this->may($actor, $center, self::owner($owner)['view']);
    }

    public function canManage(Account $actor, int $center, string $owner = 'distribution'): bool
    {
        return $this->may($actor, $center, self::owner($owner)['manage']);
    }

    /** Owner kinds the account may read in that center. @return list<string> */
    public function visibleOwners(Account $actor, int $center): array
    {
        return array_values(array_filter(array_keys(self::OWNERS), fn ($owner) => $this->canView($actor, $center, $owner)));
    }

    /** Owner kinds the account may add files to in that center. @return list<string> */
    public function manageableOwners(Account $actor, int $center): array
    {
        return array_values(array_filter(array_keys(self::OWNERS), fn ($owner) => $this->canManage($actor, $center, $owner)));
    }

    private function base(): Builder
    {
        return DB::table('attachments as a')->leftJoin('accounts as u', 'u.id', '=', 'a.created_by')
            ->leftJoin('attachment_categories as c', 'c.id', '=', 'a.category_id')->whereNull('a.deleted_at')
            ->select(['a.*', 'u.name as uploaded_by', 'c.name_ar as category_ar', 'c.name_en as category_en']);
    }

    /**
     * Attachments of one record. For a distribution with a partner: that partner's files plus those of the whole
     * distribution; without one: every file of the distribution.
     *
     * @return Collection<int, object>
     */
    public function list(Account $actor, int $center, string $owner, int $id, ?int $partner = null): Collection
    {
        $definition = self::owner($owner);
        $this->allow($actor, $center, $definition['view'], 'attachments.listed', $definition['table'], $id);
        $this->record($center, $owner, $id, $partner);

        return $this->base()->where('a.center_id', $center)->where('a.'.$definition['column'], $id)
            ->when($partner !== null, fn ($q) => $q->where(fn ($q) => $q->where('a.distribution_partner_id', $partner)->orWhereNull('a.distribution_partner_id')))
            ->orderByDesc('a.created_at')->orderByDesc('a.id')->get();
    }

    /**
     * Number of live files per record id, for the buttons in a list. Ids the account may not read count as 0.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function counts(Account $actor, int $center, string $owner, array $ids): array
    {
        $definition = self::owner($owner);
        if ($ids === [] || ! $this->canView($actor, $center, $owner)) {
            return [];
        }

        return DB::table('attachments')->where('center_id', $center)->whereIn($definition['column'], $ids)->whereNull('deleted_at')
            ->groupBy($definition['column'])->pluck(DB::raw('COUNT(*)'), $definition['column'])->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Every attachment the account may read, newest first, for the central page.
     * Filters: center (required), owner, category, search (file name, title or note), from/to (upload date).
     */
    public function browse(Account $actor, int $center, array $filters = []): Builder
    {
        $owners = $this->visibleOwners($actor, $center);
        $asked = Multi::clean($filters['owner'] ?? null);
        $query = $this->base()->where('a.center_id', $center);
        if ($asked !== []) {
            $owners = array_values(array_intersect($owners, $asked));
        }
        $categories = Multi::ids($filters['category'] ?? null);
        $query->where(function ($q) use ($owners) {
            $q->whereRaw('1 = 0');
            foreach ($owners as $kind) {
                $q->orWhereNotNull('a.'.self::OWNERS[$kind]['column']);
            }
        });
        $search = trim((string) ($filters['search'] ?? ''));

        return $query
            ->when($categories !== [], fn ($q) => $q->whereIn('a.category_id', $categories))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('a.original_name', 'like', '%'.$search.'%')
                ->orWhere('a.title', 'like', '%'.$search.'%')->orWhere('a.note', 'like', '%'.$search.'%')))
            ->when(! empty($filters['from']), fn ($q) => $q->where('a.created_at', '>=', $filters['from'].' 00:00:00'))
            ->when(! empty($filters['to']), fn ($q) => $q->where('a.created_at', '<=', $filters['to'].' 23:59:59'))
            ->orderByDesc('a.created_at')->orderByDesc('a.id');
    }

    /** Active categories offered for that owner kind (applies_to null = every kind). @return Collection<int, object> */
    public function categories(?string $owner = null): Collection
    {
        return DB::table('attachment_categories')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(function ($row) use ($owner) {
                $applies = $row->applies_to === null ? null : json_decode($row->applies_to, true);

                return $owner === null || ! is_array($applies) || in_array($owner, $applies, true);
            })->values();
    }

    /** @return array<string, mixed> the validated details (category, title, note, document date) */
    private function details(string $owner, array $input): array
    {
        $allowed = $this->categories($owner)->pluck('id')->all();
        $data = Validator::make($input, [
            'category_id' => ['nullable', 'integer', Rule::in($allowed)],
            'title' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:5000'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'category_id.in' => __('attachments.errors.category'), 'title.max' => __('attachments.errors.title'),
            'note.max' => __('attachments.errors.note'), 'document_date.*' => __('attachments.errors.date'),
        ])->validate();
        $out = [];
        foreach (self::DETAILS as $field) {
            $value = $data[$field] ?? null;
            $out[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        return $out;
    }

    /** Readable names of records, for the central page and the record picker. @param list<int> $ids @return array<int, string> */
    public static function labels(string $owner, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $ar = app()->getLocale() === 'ar';
        $rows = self::labelQuery($owner, $ar)->whereIn('r.id', $ids)->get();

        return $rows->mapWithKeys(fn ($row) => [(int) $row->id => trim((string) $row->label) !== '' ? trim((string) $row->label) : '#'.$row->id])->all();
    }

    private static function labelQuery(string $owner, bool $ar): Builder
    {
        $definition = self::owner($owner);
        $query = DB::table($definition['table'].' as r');

        return match ($owner) {
            'family' => $query->select('r.id', DB::raw("CONCAT_WS(' · ', r.code, NULLIF(r.booklet_number, '')) as label"), 'r.center_id'),
            'person' => $query->select('r.id', DB::raw($ar ? "CONCAT_WS(' ', r.first_name, r.father_name, r.last_name) as label"
                : "CONCAT_WS(' ', COALESCE(r.first_name_en, r.first_name), COALESCE(r.father_name_en, r.father_name), COALESCE(r.last_name_en, r.last_name)) as label"), 'r.center_id'),
            'visit' => $query->leftJoin('families as f', 'f.id', '=', 'r.family_id')
                ->select('r.id', DB::raw("CONCAT_WS(' · ', f.code, NULLIF(r.name, ''), COALESCE(r.visited_on, r.scheduled_on)) as label"), 'r.center_id'),
            'partner', 'program' => $query->select('r.id', DB::raw($ar ? 'r.name_ar as label' : 'COALESCE(r.name_en, r.name_ar) as label'), $owner === 'partner' ? 'r.center_id' : DB::raw('NULL as center_id')),
            'distribution' => $query->select('r.id', DB::raw("CONCAT_WS(' · ', r.name, DATE_FORMAT(r.distributed_on, '%Y-%m')) as label"), 'r.center_id'),
            'complaint' => $query->leftJoin('families as f', 'f.id', '=', 'r.family_id')
                ->select('r.id', DB::raw("CONCAT_WS(' · ', f.code, r.received_on) as label"), 'r.center_id'),
        };
    }

    /** Records of one kind in that center matching a name or number, for adding a file from the central page. @return Collection<int, object> */
    public function findRecords(Account $actor, int $center, string $owner, string $term): Collection
    {
        $definition = self::owner($owner);
        if (! $this->canManage($actor, $center, $owner)) {
            return collect();
        }
        $term = trim($term);
        $query = self::labelQuery($owner, app()->getLocale() === 'ar')
            ->when($definition['scoped'], fn ($q) => $q->where('r.center_id', $center))
            ->when($owner !== 'program', fn ($q) => $q->whereNull('r.deleted_at'));
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($owner, $term, $like) {
                if (ctype_digit($term)) {
                    $q->orWhere('r.id', (int) $term);
                }
                match ($owner) {
                    'family' => $q->orWhere('r.code', 'like', $like)->orWhere('r.booklet_number', 'like', $like),
                    'person' => $q->orWhereRaw("CONCAT_WS(' ', r.first_name, r.father_name, r.last_name) like ?", [$like])
                        ->orWhereRaw("CONCAT_WS(' ', r.first_name_en, r.father_name_en, r.last_name_en) like ?", [$like])->orWhere('r.national_number', 'like', $like),
                    'visit', 'complaint' => $q->orWhere('f.code', 'like', $like),
                    'partner', 'program' => $q->orWhere('r.name_ar', 'like', $like)->orWhere('r.name_en', 'like', $like),
                    'distribution' => $q->orWhere('r.name', 'like', $like),
                };
            });
        }

        return $query->orderByDesc('r.id')->limit(20)->get();
    }

    /** Stores one file for one record. $details: category_id, title, note, document_date. */
    public function store(Account $actor, int $center, string $owner, int $id, mixed $file, array $details = [], ?int $partner = null): int
    {
        $definition = self::owner($owner);
        $this->allow($actor, $center, $definition['manage'], 'attachments.uploaded', $definition['table'], $id);
        $this->record($center, $owner, $id, $partner);
        $details = $this->details($owner, $details);
        [$mime, $extension] = $this->validated($file, self::DOCUMENT_TYPES, self::DOCUMENT_MAX_KB);
        $path = $this->put($file, "attachments/{$center}/{$definition['folder']}/{$id}", $extension);
        try {
            return DB::transaction(function () use ($actor, $center, $owner, $definition, $id, $partner, $file, $mime, $path, $details) {
                $this->record($center, $owner, $id, $partner);
                $data = ['center_id' => $center, $definition['column'] => $id, 'distribution_partner_id' => $partner] + $details + ['file_path' => $path,
                    'original_name' => self::cleanName($file->getClientOriginalName(), self::DOCUMENT_TYPES[$mime]), 'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(), 'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
                $attachment = (int) DB::table('attachments')->insertGetId($data);
                $this->audit->record($actor->id, 'attachments.uploaded', 'succeeded', $center, 'attachments', $attachment,
                    AccountAuditTrail::changes([], array_intersect_key($data, array_flip([$definition['column'], 'distribution_partner_id', ...self::DETAILS, 'original_name', 'mime_type', 'size_bytes']))));

                return $attachment;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }
    }

    /** The attachment row, only through the capability of its record kind in its center; 404 when unknown, deleted or unreadable. */
    private function attachment(Account $actor, int $id, string $action, string $event): object
    {
        $row = DB::table('attachments')->where('id', $id)->whereNull('deleted_at')->first();
        abort_if($row === null, 404);
        $definition = self::owner(self::ownerOf($row));
        $center = (int) $row->center_id;
        $this->allow($actor, $center, $definition[$action], $event, 'attachments', $id, $this->may($actor, $center, $definition['view']) ? 403 : 404);

        return $row;
    }

    /** Changes the category, title, note or document date of a file. */
    public function update(Account $actor, int $id, array $details): void
    {
        $row = $this->attachment($actor, $id, 'manage', 'attachments.updated');
        $details = $this->details(self::ownerOf($row), $details);
        DB::transaction(function () use ($actor, $row, $details) {
            $before = DB::table('attachments')->where('id', $row->id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($before === null, 404);
            $changes = AccountAuditTrail::changes(array_intersect_key((array) $before, $details), $details);
            if ($changes === null || $changes === []) {
                return;
            }
            DB::table('attachments')->where('id', $row->id)->update($details + ['updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'attachments.updated', 'succeeded', (int) $row->center_id, 'attachments', (int) $row->id, $changes);
        });
    }

    public function delete(Account $actor, int $id): void
    {
        $row = $this->attachment($actor, $id, 'manage', 'attachments.deleted');
        DB::transaction(function () use ($actor, $row) {
            $updated = DB::table('attachments')->where('id', $row->id)->whereNull('deleted_at')
                ->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            abort_if($updated === 0, 404);
            $this->audit->record($actor->id, 'attachments.deleted', 'succeeded', (int) $row->center_id, 'attachments', (int) $row->id,
                [['field' => 'original_name', 'before' => $row->original_name, 'after' => null]]);
        });
    }

    public function download(Account $actor, int $id, bool $asAttachment = false): StreamedResponse
    {
        $row = $this->attachment($actor, $id, 'view', 'attachments.downloaded');
        $this->audit->record($actor->id, 'attachments.downloaded', 'succeeded', (int) $row->center_id, 'attachments', (int) $row->id);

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
