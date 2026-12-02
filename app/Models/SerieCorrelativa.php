<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class SerieCorrelativa extends Model
{
    protected $table = 'series_correlativas';

    protected $fillable = [
        'codigo_serie',
        'ultimo_numero',
        'anio',
        'estado',
        'numero_inicial',
        'relleno',
        'bloqueada_en',
        'motivo_gestion',
        'creado_por',
    ];

    protected $casts = [
        'ultimo_numero' => 'integer',
        'anio' => 'integer',
        'estado' => 'string',
        'numero_inicial' => 'integer',
        'relleno' => 'integer',
        'bloqueada_en' => 'datetime',
        'fecha_creacion' => 'datetime',
        'fecha_cierre' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $serie) {
            // PostgreSQL también protege estas fechas para escrituras directas.
            if (\Illuminate\Support\Facades\Schema::hasColumn($serie->getTable(), 'fecha_creacion')) {
                $serie->fecha_creacion = now();
                $serie->fecha_cierre = $serie->estado === 'INACTIVA' ? now() : null;
            }
        });
        static::updating(function (self $serie) {
            if ($serie->getOriginal('estado') === 'INACTIVA' && ($serie->isDirty('estado') || $serie->isDirty('ultimo_numero'))) {
                throw ValidationException::withMessages(['estado' => 'Una serie cerrada no puede reabrirse ni emitir nuevos números.']);
            }
            if ($serie->getOriginal('fecha_creacion') !== null) {
                $serie->fecha_creacion = $serie->getOriginal('fecha_creacion');
                $serie->creado_por = $serie->getOriginal('creado_por');
                $serie->fecha_cierre = $serie->isDirty('estado') && $serie->estado === 'INACTIVA'
                    ? now() : $serie->getOriginal('fecha_cierre');
            }
        });
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    public function tipoSerie(): BelongsTo
    {
        return $this->belongsTo(TipoSerieCorrelativa::class, 'codigo_serie', 'codigo_serie');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(LoteVale::class, 'serie_correlativa_id');
    }

    public function vales(): HasMany
    {
        return $this->hasMany(ValeCombustible::class, 'serie_correlativa_id');
    }
}
