<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist;
            CREATE UNIQUE INDEX vehiculos_placa_normalizada_unique
                ON public.vehiculos (upper(trim(regexp_replace(placa, '[[:space:]]+', ' ', 'g'))));
            ALTER TABLE public.vehiculos
                ADD CONSTRAINT vehiculos_placa_no_vacia CHECK (placa ~ '[^[:space:]]') NOT VALID;

            ALTER TABLE public.conductor_vehiculo
                ADD CONSTRAINT asignaciones_conductor_periodos_disjuntos EXCLUDE USING gist (
                    conductor_id WITH =, tsrange(desde, hasta, '[)') WITH &&
                );

            ALTER TABLE public.partes_diarios
                ADD CONSTRAINT partes_odometro_y_kilometraje_validos CHECK (
                    (km_inicial IS NULL OR km_inicial >= 0)
                    AND (km_final IS NULL OR km_final >= 0)
                    AND (NOT presentado OR odometro_funciona IS NOT NULL)
                    AND (
                        (presentado AND odometro_funciona IS TRUE
                         AND km_inicial IS NOT NULL AND km_final IS NOT NULL AND km_final >= km_inicial)
                        OR ((NOT presentado OR odometro_funciona IS DISTINCT FROM true)
                            AND km_inicial IS NULL AND km_final IS NULL)
                    )
                ) NOT VALID;

            CREATE FUNCTION public.sigecom_impedir_solicitud_duplicada() RETURNS trigger
            LANGUAGE plpgsql AS $$
            DECLARE
                titular bigint;
                dia date;
            BEGIN
                IF TG_OP = 'UPDATE'
                   AND (NEW.autorizacion_id, NEW.created_at, NEW.operacion_id, NEW.operacion_huella)
                       IS NOT DISTINCT FROM (OLD.autorizacion_id, OLD.created_at, OLD.operacion_id, OLD.operacion_huella) THEN
                    RETURN NEW;
                END IF;

                IF NEW.created_at IS NULL THEN
                    RAISE EXCEPTION 'La solicitud requiere fecha de creación' USING ERRCODE = '23514';
                END IF;

                dia := NEW.created_at::date;
                SELECT c.id INTO titular
                    FROM public.conductor_vehiculo a
                    JOIN public.conductores c ON c.id = a.conductor_id
                    WHERE a.id = NEW.autorizacion_id
                    FOR NO KEY UPDATE OF c;

                IF EXISTS (
                    SELECT 1 FROM public.solicitudes_vales s
                    JOIN public.conductor_vehiculo a ON a.id = s.autorizacion_id
                    WHERE a.conductor_id = titular AND s.id <> NEW.id
                    AND ((s.created_at >= dia AND s.created_at < dia + 1)
                         OR (NEW.operacion_id IS NOT NULL AND s.operacion_id = NEW.operacion_id))
                ) THEN
                    RAISE EXCEPTION 'El conductor ya tiene una solicitud para el día o la operación' USING ERRCODE = '23505';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER sigecom_solicitud_no_duplicada
                BEFORE INSERT OR UPDATE OF autorizacion_id, created_at, operacion_id, operacion_huella
                ON public.solicitudes_vales FOR EACH ROW
                EXECUTE FUNCTION public.sigecom_impedir_solicitud_duplicada();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER sigecom_solicitud_no_duplicada ON public.solicitudes_vales;
            DROP FUNCTION public.sigecom_impedir_solicitud_duplicada();
            ALTER TABLE public.partes_diarios DROP CONSTRAINT partes_odometro_y_kilometraje_validos;
            ALTER TABLE public.conductor_vehiculo DROP CONSTRAINT asignaciones_conductor_periodos_disjuntos;
            ALTER TABLE public.vehiculos DROP CONSTRAINT vehiculos_placa_no_vacia;
            DROP INDEX public.vehiculos_placa_normalizada_unique;
            SQL);
    }
};
