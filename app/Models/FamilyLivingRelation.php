<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyLivingRelation extends Model
{
    protected $fillable = [
        'family_id',
        'related_family_id',
        'note',
    ];

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function relatedFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'related_family_id');
    }
}
