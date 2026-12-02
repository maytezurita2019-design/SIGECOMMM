<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Conductor;
use App\Models\ConductorVehiculo;
use App\Models\Vehiculo;
use App\Support\ActoresSistema;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AsignarConductorVehiculo
{
    public function validar(Conductor $conductor, Vehiculo $vehiculo): void
    {
        if ($conductor->usuario_id && !ActoresSistema::permite($conductor->usuario, ['CONDUCTOR'])) {
            throw ValidationException::withMessages(['conductor_id' => 'Si el conductor tiene cuenta, debe estar habilitada como CONDUCTOR.']);
        }
        if (!$vehiculo->estado) {
            throw ValidationException::withMessages(['vehiculo_id' => 'Solo se pueden asignar vehículos activos.']);
        }
    }

    /** Debe ejecutarse dentro de la transacción del controlador. */
    public function guardar(Vehiculo $vehiculo, array $datos): void
    {
        ActoresSistema::exigirOperacion();
        if (!array_key_exists('conductor_id', $datos) || $datos['conductor_id'] === 'conservar') {
            return;
        }

        // Orden común de bloqueo para ambos puntos de entrada: primero vehículo, luego conductor.
        $vehiculo = Vehiculo::whereKey($vehiculo->id)->lockForUpdate()->firstOrFail();
        $id = $datos['conductor_id'] ?: null;
        $conductor = $id
            ? Conductor::with('usuario.rol')->lockForUpdate()->find($id)
            : null;
        if ($id && !$conductor) {
            throw ValidationException::withMessages(['conductor_id' => 'El conductor seleccionado no existe.']);
        }
        $activasVehiculo = ConductorVehiculo::where('vehiculo_id', $vehiculo->id)
            ->activas()->orderBy('id')->lockForUpdate()->get();
        if ($conductor && $activasVehiculo->contains(fn ($asignacion) => (int) $asignacion->conductor_id !== (int) $conductor->id)) {
            throw ValidationException::withMessages([
                'vehiculo_id' => 'Este vehículo ya tiene un conductor asignado. Seleccione otro vehículo disponible',
            ]);
        }

        $activaConductor = $conductor
            ? ConductorVehiculo::where('conductor_id', $conductor->id)->activas()
                ->orderBy('id')->lockForUpdate()->first()
            : null;

        if ($activaConductor && (int) $activaConductor->vehiculo_id === (int) $vehiculo->id
            && $activasVehiculo->count() === 1) {
            return;
        }

        if ($conductor) {
            $this->validar($conductor, $vehiculo);
        }

        $timestamp = now();
        foreach ($activasVehiculo as $asignacion) {
            $timestamp = $this->cierreValido($timestamp, $asignacion);
        }
        if ($activaConductor && !$activasVehiculo->contains('id', $activaConductor->id)) {
            $timestamp = $this->cierreValido($timestamp, $activaConductor);
        }

        foreach ($activasVehiculo as $asignacion) {
            $this->cerrar($asignacion, $timestamp, 'FINALIZAR ASIGNACIÓN VEHÍCULO');
        }
        if ($activaConductor && !$activasVehiculo->contains('id', $activaConductor->id)) {
            $this->cerrar($activaConductor, $timestamp, 'FINALIZAR ASIGNACIÓN CONDUCTOR');
        }

        if ($conductor) {
            $asignacion = $vehiculo->asignacionesConductores()->create([
                'conductor_id' => $conductor->id,
                'habitual' => false,
                'desde' => $timestamp,
                'autorizado_por' => auth()->id(),
            ]);
            $this->auditar($asignacion->id, 'ASIGNAR CONDUCTOR', [], $asignacion->getAttributes());
        }
    }

    private function cierreValido(Carbon $timestamp, ConductorVehiculo $asignacion): Carbon
    {
        $desde = $asignacion->desde;
        return $desde && $desde->greaterThan($timestamp) ? $desde->copy() : $timestamp;
    }

    private function cerrar(ConductorVehiculo $asignacion, Carbon $timestamp, string $accion): void
    {
        $antes = $asignacion->getAttributes();
        $asignacion->update(['hasta' => $timestamp]);
        $this->auditar($asignacion->id, $accion, $antes, $asignacion->fresh()->getAttributes());
    }

    private function auditar(int $id, string $accion, array $antes, array $despues): void
    {
        Auditoria::create([
            'usuario_id' => auth()->id(), 'accion' => $accion, 'tabla' => 'conductor_vehiculo',
            'registro_id' => $id, 'datos_anteriores' => $antes, 'datos_nuevos' => $despues,
            'ip' => request()->ip(), 'descripcion' => $accion,
        ]);
    }
}
