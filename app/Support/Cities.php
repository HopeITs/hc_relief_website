<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The cities as filter choices, named in the language of the page. */
final class Cities
{
    /** @return array<int, string> */
    public static function options(): array
    {
        return DB::table('cities')->where('is_active', true)->orderBy('id')->get(['id', 'name_ar', 'name_en'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => app()->getLocale() === 'ar' ? $c->name_ar : ($c->name_en ?: $c->name_ar)])->all();
    }
}
