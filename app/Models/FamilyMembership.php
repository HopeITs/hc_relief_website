<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyMembership extends Model
{
    protected $fillable = [
        'family_id',
        'person_id',
        'relation_id',
        'is_receiver',
    ];

    protected function casts(): array
    {
        return [
            'is_receiver' => 'boolean',
            'relation_id' => 'integer',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
