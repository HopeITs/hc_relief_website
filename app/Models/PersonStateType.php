<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonStateType extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'type'];
}
