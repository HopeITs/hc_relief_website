<?php

namespace App\Models;

use App\Models\Base\CenterModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `budgets` (center).
 *
 * @handwritten It has the columns of the 2026-12-23 migration (add_unified_flow) and the city of 2026-12-28, which the approved schema does not list. Not overwritten by the model generator.
 */
class Budget extends CenterModel
{
    protected $table = 'budgets';

    protected function casts(): array
    {
        return [
            'center_id' => 'integer',
            'legacy_id' => 'integer',
            'program_id' => 'integer',
            'city_id' => 'integer',
            'payout_scale_id' => 'integer',
            'kit_id' => 'integer',
            'funder_partner_id' => 'integer',
            'amount' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function funderPartner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'funder_partner_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'updated_by');
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class, 'budget_id');
    }
}
