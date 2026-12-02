<?php

namespace App\Support;

final class DatosAuditoria
{
    private const CAMPOS_OPERATIVOS = [
        'id', 'estado', 'vale_id', 'solicitud_id', 'lote_vale_id', 'entrega_id', 'entrega_policia_id',
        'periodo_id', 'vehiculo_id', 'autorizacion_id', 'tipo_combustible_id', 'estacion_servicio_id',
        'serie_vale_id', 'serie_correlativa_id', 'codigo_serie', 'anio', 'relleno',
        'numero_inicial', 'numero_final', 'numero_vale', 'ultimo_numero', 'cantidad',
        'fecha', 'fecha_recepcion', 'fecha_entrega', 'fecha_carga', 'fecha_anulacion',
        'fecha_creacion', 'fecha_cierre', 'created_at', 'updated_at',
        'cantidad_litros', 'precio_unitario', 'total', 'total_factura', 'numero_factura',
        'kilometraje', 'consumo_verificacion', 'consumo_enviado_en', 'consumo_revisado_en',
        'consumo_revisado_por', 'consumo_reportado_por', 'uso_registrado_en',
        'revisado_en', 'revisado_por', 'contrato', 'dependencia',
    ];

    public static function ocultarSecretos(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            $nombre = preg_replace('/[^a-z0-9]/', '', mb_strtolower(str_replace('ñ', 'n', (string) $clave)));
            if (preg_match('/password|contrasena|token|secret|clavehash|apikey|codigoverificacion|versioncredenciales|operacionhuella|operacionid|comprobanteconsumo|^clave$|^cookie$|^authorization$/', $nombre)) {
                $datos[$clave] = '[PROTEGIDO]';
            } elseif (is_array($valor)) {
                $datos[$clave] = self::ocultarSecretos($valor);
            } elseif (is_string($valor) && preg_match('/^\s*[\[{]/', $valor)) {
                $json = json_decode($valor, true);
                if (is_array($json)) {
                    $protegido = self::ocultarSecretos($json);
                    if ($protegido !== $json) {
                        $datos[$clave] = json_encode($protegido, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }
            }
        }

        return $datos;
    }

    public static function operativos(array $datos): array
    {
        return array_filter(
            array_intersect_key($datos, array_flip(self::CAMPOS_OPERATIVOS)),
            fn ($valor) => $valor === null || is_scalar($valor)
        );
    }
}
