<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    protected $fillable = [
        'old_id',
        'first_name',
        'father_name',
        'last_name',
        'first_name_en',
        'father_name_en',
        'last_name_en',
        'dob',
        'sex_id',
        'nationality_id',
        'national_number',
        'is_educated',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'is_educated' => 'boolean',
        ];
    }

    public function sex(): BelongsTo
    {
        return $this->belongsTo(Sex::class);
    }

    public function nationality(): BelongsTo
    {
        return $this->belongsTo(Nationality::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(FamilyMembership::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->father_name,
            $this->last_name,
        ])));
    }
}
