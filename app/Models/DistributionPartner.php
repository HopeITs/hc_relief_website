<?php

namespace App\Models;

use App\Models\Base\CenterModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `distribution_partners` (center, from desktop `partner_distribution`).
 *
 * @handwritten It has the columns of the 2026-12-23 migration (add_unified_flow), which the approved schema does not list. Not overwritten by the model generator.
 */
class DistributionPartner extends CenterModel
{
    protected $table = 'distribution_partners';

    protected function casts(): array
    {
        return [
            'center_id' => 'integer',
            'legacy_id' => 'integer',
            'distribution_id' => 'integer',
            'partner_program_id' => 'integer',
            'admin_cost' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'list_approved' => 'boolean',
            'list_approved_at' => 'datetime',
            'list_approved_by' => 'integer',
            'submitted_at' => 'datetime',
            'submitted_by' => 'integer',
            'receipt_approved' => 'boolean',
            'receipt_approved_at' => 'datetime',
            'receipt_approved_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(Distribution::class, 'distribution_id');
    }

    public function partnerProgram(): BelongsTo
    {
        return $this->belongsTo(PartnerProgram::class, 'partner_program_id');
    }

    public function listApprovedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'list_approved_by');
    }

    public function receiptApprovedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receipt_approved_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'updated_by');
    }

    public function distributionSlots(): HasMany
    {
        return $this->hasMany(DistributionSlot::class, 'distribution_partner_id');
    }

    public function payoutListItems(): HasMany
    {
        return $this->hasMany(PayoutListItem::class, 'distribution_partner_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'distribution_partner_id');
    }

    public function distributionTargets(): HasMany
    {
        return $this->hasMany(DistributionTarget::class, 'distribution_partner_id');
    }
}
