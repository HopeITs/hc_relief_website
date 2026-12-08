<?php

namespace App\Models\Scopes;

use App\Support\CenterContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limits center-owned rows to the centers the current request may read (see CenterContext). */
final class CenterScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(CenterContext::class);
        if ($context->active()) {
            $builder->whereIn($model->qualifyColumn('center_id'), $context->centerIds());
        }
    }
}
