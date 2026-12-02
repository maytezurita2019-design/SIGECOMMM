<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TipoSerieCorrelativa extends Model
{
    protected $table = 'tipos_serie_correlativa';
    protected $primaryKey = 'codigo_serie';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    public function tipoCombustible(): BelongsTo
    {
        return $this->belongsTo(TipoCombustible::class, 'tipo_combustible_id');
    }

    public function getCombustibleAttribute(): ?string
    {
        return $this->tipoCombustible?->nombre;
    }
}
