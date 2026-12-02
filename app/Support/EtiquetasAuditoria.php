<?php

namespace App\Support;

use App\Models\Auditoria;

final class EtiquetasAuditoria
{
    public static function accion(string $accion, ?Auditoria $evento = null): string
    {
        $codigo = mb_strtoupper(trim($accion));

        if ($codigo === 'GUARDAR CONDUCTOR' && $evento?->tabla === 'conductores') {
            if (!empty($evento->datos_anteriores)) {
                return 'Conductor actualizado';
            }
            if ($evento->datos_anteriores === [] && !empty($evento->datos_nuevos)) {
                return 'Conductor registrado';
            }
        }

        return match ($codigo) {
            'GUARDAR CONDUCTOR' => 'Ficha del conductor guardada',
            'DESACTIVAR ACCESO POR BAJA' => 'Acceso del conductor desactivado',
            'AUTORIZAR CAMBIO DE ACCESO CONDUCTOR' => 'Cambio de acceso del conductor autorizado',
            'EMITIR', 'EMITIR VALE' => 'Vale de combustible emitido',
            'APROBAR SOLICITUD' => 'Solicitud de combustible aprobada',
            'RECHAZAR SOLICITUD' => 'Solicitud de combustible rechazada',
            'SOLICITAR VALE' => 'Solicitud de combustible registrada',
            'ATENDER SOLICITUD' => 'Vale asignado a la solicitud',
            'REGISTRAR CONSUMO' => 'Carga de combustible registrada',
            'ENVIAR CONSUMO' => 'Carga de combustible enviada',
            'CORREGIR CARGA' => 'Carga de combustible corregida',
            'VERIFICAR CONSUMO' => 'Consumo verificado',
            'OBSERVAR CONSUMO' => 'Consumo observado',
            default => $accion,
        };
    }

    public static function descripcion(Auditoria $evento): ?string
    {
        $descripcion = trim((string) $evento->descripcion);
        $accion = trim((string) $evento->accion);
        $etiqueta = self::accion($accion, $evento);

        if ($descripcion === '') {
            return $etiqueta !== $accion ? $etiqueta : null;
        }
        if (mb_strtoupper($descripcion) === mb_strtoupper($accion)) {
            return $etiqueta;
        }
        if ($etiqueta !== $accion && str_starts_with($descripcion, $accion.' sobre ')) {
            return $etiqueta.substr($descripcion, strlen($accion));
        }

        return $descripcion;
    }
}
