<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitType extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'name_en'];

    public function definitions(): HasMany
    {
        return $this->hasMany(VisitDefinition::class);
    }
}
