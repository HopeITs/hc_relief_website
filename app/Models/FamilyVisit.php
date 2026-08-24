<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyVisit extends Model
{
    protected $fillable = [
        'family_id',
        'visit_definition_id',
        'visit_state_id',
        'scheduled_visit_date',
        'visit_date',
        'canceled_reason',
        'story',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_visit_date' => 'date',
            'visit_date' => 'date',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(VisitDefinition::class, 'visit_definition_id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(VisitState::class, 'visit_state_id');
    }
}
