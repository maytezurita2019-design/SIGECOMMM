<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SolicitudVale extends Model
{
    protected $table='solicitudes_vales';
    protected $guarded=['id'];
    protected $casts=['revisado_en'=>'datetime'];
    protected $appends=['datos_conductor'];

    /**
     * Mantiene la interfaz PHP usada por las vistas, almacenando cada dato
     * del conductor en su propia columna relacional.
     */
    protected function datosConductor(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $datos = [
                    'nombre' => $this->attributes['conductor_nombre_snapshot'] ?? null,
                    'ci' => $this->attributes['conductor_ci_snapshot'] ?? null,
                    'cargo' => $this->attributes['conductor_cargo_snapshot'] ?? null,
                    'unidad' => $this->attributes['unidad_nombre_snapshot'] ?? null,
                ];

                if (($this->attributes['unidad_id_snapshot'] ?? null) !== null) {
                    $datos['unidad_id'] = (int) $this->attributes['unidad_id_snapshot'];
                }
                if (($this->attributes['operacion_id'] ?? null) !== null) {
                    $datos['_operacion_id'] = $this->attributes['operacion_id'];
                }
                if (($this->attributes['operacion_huella'] ?? null) !== null) {
                    $datos['_operacion_huella'] = $this->attributes['operacion_huella'];
                }

                return $datos;
            },
            set: function ($value): array {
                $value = is_array($value) ? $value : [];

                return [
                    'conductor_nombre_snapshot' => $value['nombre'] ?? null,
                    'conductor_ci_snapshot' => $value['ci'] ?? null,
                    'conductor_cargo_snapshot' => $value['cargo'] ?? null,
                    'unidad_id_snapshot' => isset($value['unidad_id']) ? (int) $value['unidad_id'] : null,
                    'unidad_nombre_snapshot' => $value['unidad'] ?? null,
                    'operacion_id' => $value['_operacion_id'] ?? null,
                    'operacion_huella' => $value['_operacion_huella'] ?? null,
                ];
            },
        );
    }
    public function getEstadoEtiquetaAttribute(): string
    {
        return ['PENDIENTE'=>'Pendiente','APROBADA'=>'Aprobada','RECHAZADA'=>'Rechazada','ATENDIDA'=>'Atendida'][$this->estado]??$this->estado;
    }

    public function impedimentoEmision(): ?string
    {
        if ($this->estado === 'ATENDIDA' || $this->vale_id !== null) {
            return 'La solicitud ya fue atendida.';
        }

        return $this->estado === 'APROBADA' ? null : 'La solicitud debe estar aprobada para emitir un vale.';
    }
    public function autorizacion(): BelongsTo
    {
        return $this->belongsTo(ConductorVehiculo::class);
    }

    public function scopeDelConductor(Builder $query, int $conductorId): Builder
    {
        return $query->whereHas('autorizacion', fn (Builder $autorizacion) =>
            $autorizacion->where('conductor_id', $conductorId));
    }

    public function getConductorAttribute(): ?Conductor
    {
        return $this->autorizacion?->conductor;
    }

    public function getVehiculoAttribute(): ?Vehiculo
    {
        return $this->autorizacion?->vehiculo;
    }

    public function getConductorIdAttribute(): ?int
    {
        return $this->autorizacion?->conductor_id;
    }

    public function getVehiculoIdAttribute(): ?int
    {
        return $this->autorizacion?->vehiculo_id;
    }
    public function tipoCombustible(){return $this->belongsTo(TipoCombustible::class);}
    public function vale(){return $this->belongsTo(ValeCombustible::class);}
}
