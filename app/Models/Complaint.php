<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    protected $fillable = [
        'family_id',
        'person_id',
        'complaint_date',
        'description',
        'is_within_criteria',
        'is_priority',
        'status',
        'follow_up_after_complaint',
        'assigned_to_user_id',
        'resolution_notes',
        'resolved_at',
        'resolved_by_user_id',
        'created_by_user_id',
        'created_by_legacy',
        'updated_by_user_id',
        'legacy_source_table',
        'legacy_source_id',
    ];

    protected function casts(): array
    {
        return [
            'complaint_date' => 'date',
            'is_within_criteria' => 'boolean',
            'is_priority' => 'boolean',
            'resolved_at' => 'datetime',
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
