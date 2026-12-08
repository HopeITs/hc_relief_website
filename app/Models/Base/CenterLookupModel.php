<?php

namespace App\Models\Base;

use App\Models\Center;
use App\Models\Scopes\CenterScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A list value that belongs to one center (scope "center_lookup"): areas, visitors. */
abstract class CenterLookupModel extends LookupModel
{
    protected static function booted(): void
    {
        static::addGlobalScope(new CenterScope);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
