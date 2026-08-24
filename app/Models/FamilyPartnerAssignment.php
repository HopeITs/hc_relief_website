<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyPartnerAssignment extends Model
{
    protected $fillable = [
        'family_id',
        'partner_donor_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function partnerDonor(): BelongsTo
    {
        return $this->belongsTo(PartnerDonor::class);
    }
}
