<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Parish extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'name_en'];

    public function families(): HasMany
    {
        return $this->hasMany(Family::class);
    }
}
