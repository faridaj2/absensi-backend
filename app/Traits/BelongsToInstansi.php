<?php

namespace App\Traits;

use App\Models\Instansi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToInstansi
{
    protected static function bootBelongsToInstansi()
    {
        static::addGlobalScope('instansi', function (Builder $builder) {
            if (auth()->check()) {
                $user = auth()->user();
                // Superadmin tanpa instansi aktif melihat semua instansi;
                // selain itu (termasuk superadmin dengan instansi aktif) difilter per instansi.
                if ($user->role !== 'superadmin' || $user->instansi_id) {
                    $builder->where($builder->getQuery()->from . '.instansi_id', $user->instansi_id);
                }
            }
        });

        static::creating(function ($model) {
            if (auth()->check() && empty($model->instansi_id)) {
                $model->instansi_id = auth()->user()->instansi_id;
            }
        });
    }

    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class);
    }
}
