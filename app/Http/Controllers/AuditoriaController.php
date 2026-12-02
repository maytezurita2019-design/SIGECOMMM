<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Support\DatosAuditoria;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    private const TABLAS_OPERATIVAS = [
        'solicitudes_vales', 'vales_combustible', 'vales_emision', 'consumos_vale',
        'entregas_policia', 'policia_recepciones', 'policia_devoluciones',
        'lotes_vales', 'series_correlativas', 'series_vales', 'numeracion_vales',
    ];

    public function index(Request $request)
    {
        $general = $request->user()?->can('administrador') ?? false;
        abort_unless($general || $request->user()?->can('combustible-auditoria'), 403);

        $cantidadesPagina = [10, 30];
        $filtros = $request->validate([
            'usuario_id' => $general ? ['nullable', 'integer', 'exists:usuarios,id'] : ['nullable', 'integer'],
            'tabla' => ['nullable', 'string', 'max:100'],
            ...($general ? ['por_pagina' => ['nullable', 'integer', 'in:'.implode(',', $cantidadesPagina)]] : []),
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => [
                'nullable', 'date_format:Y-m-d',
                ...($request->filled('fecha_desde') ? ['after_or_equal:fecha_desde'] : []),
            ],
        ]);

        $base = Auditoria::query()->when(!$general, fn ($q) => $q->whereIn('tabla', self::TABLAS_OPERATIVAS));
        $consulta = (clone $base)->with($general ? 'usuario.rol' : 'usuario:id,nombre,apellido');
        if (!$general) {
            $consulta->select(['id', 'usuario_id', 'accion', 'tabla', 'registro_id', 'created_at', 'datos_anteriores', 'datos_nuevos']);
        }

        foreach (['usuario_id', 'tabla'] as $campo) {
            if ($request->filled($campo)) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if ($request->filled('fecha_desde')) {
            $consulta->whereDate('created_at', '>=', $filtros['fecha_desde']);
        }
        if ($request->filled('fecha_hasta')) {
            $consulta->whereDate('created_at', '<=', $filtros['fecha_hasta']);
        }

        $porPagina = (int) ($filtros['por_pagina'] ?? ($general ? $cantidadesPagina[0] : 30));
        $auditorias = $consulta->latest('created_at')->orderByDesc('id')->paginate($porPagina)->appends($filtros);
        $auditorias->through(function (Auditoria $auditoria) use ($general) {
            foreach (['datos_anteriores', 'datos_nuevos'] as $campo) {
                if (is_array($auditoria->$campo)) {
                    $auditoria->$campo = $general
                        ? DatosAuditoria::ocultarSecretos($auditoria->$campo)
                        : DatosAuditoria::operativos($auditoria->$campo);
                }
            }

            return $auditoria;
        });

        $usuarios = Usuario::query()
            ->when(
                $general,
                fn ($q) => $q->where('estado', true),
                fn ($q) => $q->whereIn('id', (clone $base)->select('usuario_id')),
            )
            ->orderByRaw("LOWER(TRIM(nombre || ' ' || COALESCE(apellido, '')))")
            ->orderBy('id')
            ->get(['id', 'nombre', 'apellido', 'estado']);
        $tablas = (clone $base)->whereNotNull('tabla')->distinct()->orderBy('tabla')->pluck('tabla');

        return view('auditoria.index', compact('auditorias', 'usuarios', 'tablas', 'general', 'cantidadesPagina', 'porPagina'));
    }
}
