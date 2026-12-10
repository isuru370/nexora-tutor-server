<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Use on every business model (classes, students, attendance, payments ...).
 *
 *  - Queries only see rows of the current tenant.
 *  - New rows get the current tenant_id automatically.
 *
 * Inside a request the tenant comes from the logged-in user. In jobs and
 * commands set it first: app(TenantContext::class)->set($tenant).
 * With no tenant set, queries return nothing (safe default), except in
 * code that explicitly calls withoutGlobalScope('tenant').
 *
 * Only used on Eloquent models (tells the editor where creating() etc. come from):
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 *
 * @method static void creating(\Closure|callable|array|string $callback)
 * @method static void addGlobalScope(\Illuminate\Database\Eloquent\Scope|\Closure|string $scope, \Illuminate\Database\Eloquent\Scope|\Closure|null $implementation = null)
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $context = app(TenantContext::class);
            $column = $builder->getModel()->getTable().'.tenant_id';

            if ($context->has()) {
                $builder->where($column, $context->id());
            } else {
                $builder->whereRaw('1 = 0');
            }
        });

        static::creating(function ($model) {
            if (empty($model->tenant_id)) {
                $model->tenant_id = app(TenantContext::class)->id()
                    ?? throw new \LogicException('No tenant set while creating '.static::class);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
