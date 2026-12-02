<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FUNCIONES = [
        'sigecom_regla_anual_desde_2027',
        'sigecom_regla_anual_por_serie',
        'sigecom_validar_avance',
        'sigecom_validar_numero_emitido',
        'sigecom_validar_numero_emitido_por_entrega',
        'sigecom_validar_numero_emitido_por_serie',
    ];

    private const EMISIONES = <<<'SQL'
        FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v
        SQL;

    public function shouldRun(): bool
    {
        return DB::selectOne("SELECT to_regclass('public.vales_combustible') AS vista")->vista !== null;
    }

    public function up(): void
    {
        foreach ($this->definiciones() as $funcion) {
            $definicion = preg_replace(
                '/\bFROM\s+public\.vales_combustible\b(?:\s+v\b)?/i',
                self::EMISIONES,
                $funcion->definicion,
                count: $reemplazos,
            );
            if ($reemplazos > 0) {
                DB::unprepared($definicion);
            }
        }
    }

    public function down(): void
    {
        if (DB::selectOne("SELECT to_regclass('public.vales_combustible') AS vista")->vista === null) {
            throw new RuntimeException('La vista original debe existir antes de revertir las funciones de numeración.');
        }

        foreach ($this->definiciones() as $funcion) {
            $definicion = str_replace(self::EMISIONES, 'FROM public.vales_combustible v', $funcion->definicion, $reemplazos);
            if ($reemplazos > 0) {
                DB::unprepared($definicion);
            }
        }
    }

    private function definiciones(): array
    {
        return DB::table('pg_proc as p')
            ->join('pg_namespace as n', 'n.oid', '=', 'p.pronamespace')
            ->where('n.nspname', 'public')
            ->whereIn('p.proname', self::FUNCIONES)
            ->where('p.pronargs', 0)
            ->selectRaw('pg_get_functiondef(p.oid) AS definicion')
            ->get()->all();
    }
};
