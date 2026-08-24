<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerGroup extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'name_en'];

    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class);
    }
}
