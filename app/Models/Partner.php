<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Partner extends Model
{
    protected $fillable = ['name', 'name_en', 'logo_path', 'partner_group_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PartnerGroup::class, 'partner_group_id');
    }

    public function donors(): BelongsToMany
    {
        return $this->belongsToMany(Donor::class, 'partner_donors');
    }
}
