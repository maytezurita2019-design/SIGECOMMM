<?php

namespace App\Support;

class AperturaHistoricaReporte
{
    public static function campoApertura(string $campo): string
    {
        return self::campo('aperturas_programaticas', $campo, 'vales_proyectados.apertura_programatica_id');
    }

    public static function seleccionar($consulta): void
    {
        $fuente = self::campoApertura('fuente_financiamiento_id');
        $organismo = self::campoApertura('organismo_financiador_id');
        $consulta->selectRaw(self::campoApertura('codigo').' AS apertura_codigo_reporte')
            ->selectRaw("$fuente AS fuente_id_reporte, $organismo AS organismo_id_reporte")
            ->selectRaw(self::campo('fuentes_financiamiento', 'codigo', "($fuente)::bigint").' AS fuente_codigo_reporte')
            ->selectRaw(self::campo('organismos_financiadores', 'codigo', "($organismo)::bigint").' AS organismo_codigo_reporte');
    }

    private static function campo(string $tabla, string $campo, string $id): string
    {
        // El primer cambio posterior contiene el valor vigente al emitir el vale.
        return "(SELECT CASE WHEN cambio.id IS NULL THEN catalogo.$campo::text ELSE cambio.valor END
            FROM $tabla catalogo
            LEFT JOIN LATERAL (
                SELECT auditorias.id, datos_anteriores::jsonb ->> '$campo' AS valor
                FROM auditorias
                WHERE tabla = '$tabla' AND registro_id = catalogo.id AND accion = 'ACTUALIZAR'
                    AND created_at > vales_proyectados.created_at
                    AND jsonb_exists(datos_anteriores::jsonb, '$campo')
                ORDER BY created_at, id
                LIMIT 1
            ) cambio ON TRUE
            WHERE catalogo.id = $id)";
    }
}
