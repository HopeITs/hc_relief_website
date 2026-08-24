<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonState extends Model
{
    protected $fillable = [
        'family_id',
        'person_id',
        'person_state_id',
        'person_state_year',
        'person_state_address',
        'state_address_id',
        'provides_family_support',
        'family_support_amount',
        'family_support_period_id',
        'family_support_note',
        'state_date',
        'is_current',
        'state_note',
    ];

    protected function casts(): array
    {
        return [
            'provides_family_support' => 'boolean',
            'family_support_amount' => 'decimal:2',
            'state_date' => 'date',
            'is_current' => 'boolean',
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

    public function type(): BelongsTo
    {
        return $this->belongsTo(PersonStateType::class, 'person_state_id');
    }

    public function supportPeriod(): BelongsTo
    {
        return $this->belongsTo(FamilySupportPeriod::class, 'family_support_period_id');
    }

    public function stateAddress(): BelongsTo
    {
        return $this->belongsTo(StateAddress::class);
    }
}
