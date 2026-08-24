<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerDonor extends Model
{
    public $timestamps = false;

    protected $fillable = ['partner_id', 'donor_id'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(FamilyPartnerAssignment::class);
    }

    /** Human label: "الممول - الشريك" (donor - partner). */
    public function getLabelAttribute(): string
    {
        $donor = $this->donor?->name;
        $partner = $this->partner?->name;

        return trim(implode(' - ', array_filter([$donor, $partner])));
    }
}
