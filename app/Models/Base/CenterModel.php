<?php

namespace App\Models\Base;

use App\Models\Center;
use App\Models\Scopes\CenterScope;
use App\Support\CenterContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * A row that belongs to one center (scopes "center" and "center_detail" in the unified schema):
 * center_id, legacy_id, created_by / updated_by, soft deletes.
 * Reads are limited to the permitted centers; writing a row of a center outside them is refused.
 * A new row without center_id goes to the request's current center; created_by / updated_by follow the signed-in account.
 */
abstract class CenterModel extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new CenterScope);
        static::saving(function (CenterModel $model) {
            $context = app(CenterContext::class);
            if ($model->center_id === null && $context->current() !== null) {
                $model->center_id = $context->current();
            }
            if (! $context->allows((int) $model->center_id)) {
                throw new RuntimeException('This center is not permitted for the current account.');
            }
            $account = Auth::id();
            if ($account !== null) {
                if (! $model->exists && $model->created_by === null) {
                    $model->created_by = $account;
                }
                $model->updated_by = $account;
            }
        });
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function scopeImported($query)
    {
        return $query->whereNotNull($this->qualifyColumn('legacy_id'));
    }
}
