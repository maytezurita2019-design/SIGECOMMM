<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\EntregaPolicia;
use App\Models\ValeCombustible;
use Illuminate\Support\Collection;


class DetalleEntregaPolicial
{
    public const ESTADOS = ['PENDIENTE', 'ASIGNADO', 'UTILIZADO', 'DEVUELTO', 'ANULADO'];

    public function expresionEstado(): string
    {

        return "CASE WHEN vales_proyectados.estado IN ('UTILIZADO','ANULADO','DEVUELTO') THEN vales_proyectados.estado WHEN vales_proyectados.estado = 'ASIGNADO' OR (vales_proyectados.estado = 'ENTREGADO' AND (vales_proyectados.vehiculo_id IS NOT NULL)) THEN 'ASIGNADO' WHEN vales_proyectados.estado = 'ENTREGADO' THEN 'PENDIENTE' ELSE vales_proyectados.estado END";
    }

    public function filtrar($query, ?string $estado)
    {
        if (! $estado) {
            return $query;
        }

        return $query->whereRaw($this->expresionEstado().' = ?', [$estado === 'ENTREGADO' ? 'PENDIENTE' : $estado]);
    }

    public function resumen(EntregaPolicia $e): array
    {
        $r = array_fill_keys(self::ESTADOS, 0);
        foreach ($e->vales()->selectRaw($this->expresionEstado().' AS estado_presentado, COUNT(*) AS cantidad')->groupByRaw($this->expresionEstado())->get() as $grupo) {
            $r[$grupo->estado_presentado] = (int) $grupo->cantidad;
        }

        return $r + ['TOTAL' => array_sum($r)];
    }

    public function filas(Collection $vales): Collection
    {
        $vales = new \Illuminate\Database\Eloquent\Collection($vales->all());
        $rel = ['vehiculo', 'usuarioRegistroUso'];
        $vales->load($rel);
        $auditorias = Auditoria::with('usuario')->where('tabla', 'vales_combustible')->whereIn('registro_id', $vales->pluck('id'))->orderByDesc('created_at')->orderByDesc('id')->get()->groupBy('registro_id');
        return $vales->map(function ($v) use ($auditorias) {

            $estado = in_array($v->estado, ['ANULADO', 'DEVUELTO', 'UTILIZADO'], true) ? $v->estado : ($v->estado === 'ASIGNADO' || $v->vehiculo_id ? 'ASIGNADO' : ($v->estado === 'ENTREGADO' ? 'PENDIENTE' : $v->estado));
            $actor = null;
            $movimientos = $auditorias->get($v->id, collect());
            if ($estado === 'UTILIZADO') {
                $actor = $v->usuarioRegistroUso?->name;
            }
            if (! $actor && $estado !== 'PENDIENTE') {
                $a = $movimientos->first(fn ($a) => ($a->datos_nuevos['estado'] ?? null) === $estado || ($estado === 'UTILIZADO' && $a->accion === 'REGISTRAR USO'));
                $actor = $a?->usuario?->name;
            }
            $vehiculo = $v->vehiculo;
            $fecha = ($estado === 'UTILIZADO' ? $v->fecha : null);

            return ['id' => $v->id, 'numero' => $v->numero_vale_formateado, 'estado' => $estado, 'estado_guardado' => $v->estado, 'fecha_uso' => $fecha?->format('d/m/Y'), 'vehiculo' => $vehiculo?->codigo, 'placa' => $vehiculo?->placa, 'registrado_por' => $actor, 'vale' => $v];
        });
    }

    public function devolucionesHistoricas(Collection $vales): Collection
    {
        // El nombre es una etiqueta histórica de auditoría, no una tabla consultada.
        return Auditoria::with('usuario')
            ->where('tabla', 'policia_devoluciones')
            ->whereIn('datos_nuevos->vale_id', $vales->pluck('id')->map(fn ($id) => (string) $id))
            ->orderBy('created_at')->orderBy('id')->get();
    }

    private function consultaRecepcionesHistoricas(int $entregaId): \Illuminate\Database\Eloquent\Builder
    {
        // Ambos eventos del antiguo portal se unen por registro_id. La recepción
        // contiene la entrega en datos_anteriores; la vinculación, en datos_nuevos.
        $ids = Auditoria::query()->select('registro_id')
            ->where('tabla', 'policia_recepciones')
            ->where(fn ($q) => $q->where('datos_nuevos->entrega_id', (string) $entregaId)
                ->orWhere('datos_anteriores->entrega_id', (string) $entregaId));

        return Auditoria::query()->where('tabla', 'policia_recepciones')->whereIn('registro_id', $ids);
    }

    public function recepcionesHistoricas(EntregaPolicia $entrega): Collection
    {
        return $this->consultaRecepcionesHistoricas((int) $entrega->id)
            ->with('usuario')->orderBy('created_at')->orderBy('id')->get();
    }

    public function historial(ValeCombustible $vale): Collection
    {

        $recepciones=$this->consultaRecepcionesHistoricas((int) $vale->entrega_policia_id)->select('id');
        return Auditoria::with('usuario')->where(function ($q) use ($vale, $recepciones) {
            $q->where(fn ($q) => $q->where('tabla', 'vales_combustible')->where('registro_id', $vale->id));
            $q->orWhere(fn ($q) => $q->where('tabla', 'entregas_policia')->where('registro_id', $vale->entrega_policia_id));
            $q->orWhere(fn ($q) => $q->where('tabla', 'policia_devoluciones')->where('datos_nuevos->vale_id', (string) $vale->id));
            $q->orWhereIn('id', $recepciones);
        })->orderBy('created_at')->orderBy('id')->get();
    }
}
