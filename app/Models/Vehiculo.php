<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Vehiculo extends Model
{
    public const FORMATO_KILOMETRAJE = '/\A[0-9]+\z/';
    public const FORMATO_KILOMETRAJE_GAMS = '/\A(?:[0-9]+|\p{L}[\p{L}\p{M} ]*)\z/u';
    public const REGLAS_KILOMETRAJE = ['bail', 'required', 'string', 'max:50', 'regex:'.self::FORMATO_KILOMETRAJE_GAMS];
    public const MENSAJE_KILOMETRAJE = 'Ingrese un número entero sin puntos ni comas. Si el odómetro no funciona, escriba una observación con letras, por ejemplo «No funciona».';

    protected $table = 'vehiculos';

    protected $fillable = [
        'codigo',
        'placa',
        'tipo',
        'industria',
        'marca',
        'color',
        'capacidad_tanque_litros',
        'detalle_asignacion_predeterminado',
        'unidad_id',
        'apertura_programatica_id',
        'estado',
    ];

    protected $casts = [
        'estado' => 'boolean',
        'capacidad_tanque_litros' => 'decimal:2',
    ];

    public function scopeAutorizablesPara($query, Conductor $conductor)
    {
        return $query->where(function ($vehiculos) use ($conductor) {
            $vehiculos->where(fn ($libres) => $libres->where('estado', true)->whereDoesntHave('asignacionesActivas'));

            if ($conductor->exists) {
                $vehiculos->orWhereHas('asignacionesActivas', fn ($asignaciones) => $asignaciones
                    ->where('conductor_id', $conductor->id));
            }
        });
    }

    public function asignacionesConductores(): HasMany
    {
        return $this->hasMany(ConductorVehiculo::class);
    }

    public function asignacionesActivas(): HasMany
    {
        return $this->asignacionesConductores()->activas();
    }

    public function asignacionActiva(): HasOne
    {
        return $this->hasOne(ConductorVehiculo::class)->activas();
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(Unidad::class, 'unidad_id');
    }

    public function getCapacidadTanqueFormateadaAttribute(): string
    {
        if ($this->capacidad_tanque_litros === null) {
            return 'Sin registrar';
        }

        return \App\Support\FormatoCombustible::litros($this->capacidad_tanque_litros);
    }

    public function aperturaProgramatica(): BelongsTo
    {
        return $this->belongsTo(
            AperturaProgramatica::class,
            'apertura_programatica_id'
        );
    }

    public function valesCombustible(): HasMany
    {
        return $this->hasMany(
            ValeCombustible::class,
            'vehiculo_id'
        );
    }

    public function partesDiarios()
    {
        return $this->hasMany(ParteDiario::class);
    }
}
