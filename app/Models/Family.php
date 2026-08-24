<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    protected $fillable = [
        'old_id',
        'code',
        'parish_id',
        'family_number',
        'landline',
        'mobile',
        'street_id',
        'address',
        'building_number',
        'floor',
        'living_with_family',
        'living_with_notes',
        'is_in_evaluation',
        'in_evaluation_by',
        'evaluation_date',
        'evaluation_note',
        'is_approved',
        'approved_by',
        'approval_date',
        'partner_note',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'living_with_family' => 'boolean',
            'is_in_evaluation' => 'boolean',
            'is_approved' => 'boolean',
            'evaluation_date' => 'date',
            'approval_date' => 'date',
            'building_number' => 'integer',
            'floor' => 'integer',
        ];
    }

    // ----- Relationships -----

    public function parish(): BelongsTo
    {
        return $this->belongsTo(Parish::class);
    }

    public function street(): BelongsTo
    {
        return $this->belongsTo(Street::class);
    }

    public function partnerAssignments(): HasMany
    {
        return $this->hasMany(FamilyPartnerAssignment::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(FamilyVisit::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(FamilyMembership::class);
    }

    public function personStates(): HasMany
    {
        return $this->hasMany(PersonState::class);
    }

    public function livingRelations(): HasMany
    {
        return $this->hasMany(FamilyLivingRelation::class);
    }

    /** Registered families this family lives with (via family_living_relations). */
    public function relatedFamilies(): BelongsToMany
    {
        return $this->belongsToMany(
            Family::class,
            'family_living_relations',
            'family_id',
            'related_family_id',
        )->withTimestamps();
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    // ----- Derived attributes -----

    /** عدد أفراد العائلة */
    public function getMembersCountAttribute(): int
    {
        return $this->memberships()->count();
    }

    /** المستلم — head/receiver membership */
    public function receiverMembership()
    {
        return $this->memberships()->where('is_receiver', true)->first();
    }

    /** المستلم — receiver's full name (expects memberships.person to be loaded). */
    public function getReceiverNameAttribute(): ?string
    {
        return $this->memberships
            ->firstWhere('is_receiver', true)?->person?->full_name;
    }
}
