<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ParteDiario extends Model
{
    use HasFactory;

    protected $table = 'partes_diarios';

    protected $fillable = [
        'vehiculo_id',
        'fecha',
        'presentado',
        'odometro_funciona',
        'km_inicial',
        'km_final',
        'observacion',
        'realizo_actividad',
    ];

    protected $casts = [
        'fecha' => 'date',
        'presentado' => 'boolean',
        'odometro_funciona' => 'boolean',
        'km_inicial' => 'integer',
        'km_final' => 'integer',
        'realizo_actividad' => 'boolean',
    ];

    public function vehiculo()
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public static function estadoPara(?self $parte): string
    {
        if ($parte?->presentado) { return 'ENTREGADO'; }
        if ($parte?->realizo_actividad === true) { return 'PENDIENTE'; }
        if ($parte?->realizo_actividad === false) { return 'SIN ACTIVIDAD'; }
        return 'NO DETERMINADO';
    }

    public function getEstadoSeguimientoAttribute(): string
    {
        return self::estadoPara($this);
    }

    public function scopeEstadoSeguimiento($query, ?string $estado)
    {
        if (!$estado) { return $query; }
        $actividadDisponible = \Illuminate\Support\Facades\Schema::hasColumn('partes_diarios', 'realizo_actividad');
        return match ($estado) {
            'ENTREGADO' => $query->where('presentado', true),
            'PENDIENTE' => $actividadDisponible ? $query->where('presentado', false)->where('realizo_actividad', true) : $query->whereRaw('1 = 0'),
            'SIN ACTIVIDAD' => $actividadDisponible ? $query->where('presentado', false)->where('realizo_actividad', false) : $query->whereRaw('1 = 0'),
            default => $query->where('presentado', false)->when($actividadDisponible, fn ($q) => $q->whereNull('realizo_actividad')),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | CALCULAR KILÓMETROS RECORRIDOS
    |--------------------------------------------------------------------------
    */

    public function getKmRecorridosAttribute(): ?int
    {
        if (
            $this->presentado === false ||
            $this->odometro_funciona === false ||
            $this->km_inicial === null ||
            $this->km_final === null ||
            $this->km_final < $this->km_inicial
        ) {
            return null;
        }

        return $this->km_final - $this->km_inicial;
    }
}
