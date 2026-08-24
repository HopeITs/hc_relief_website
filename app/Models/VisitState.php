<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisitState extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'name_en'];
}
