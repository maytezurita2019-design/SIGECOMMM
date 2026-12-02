<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL ejecuta esta migración en una sola transacción.
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE public.series_correlativas, public.periodos, public.lotes_vales,
            public.entregas_policia, public.vales_emision IN ACCESS EXCLUSIVE MODE');

        $this->validarDatosExistentes();

        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist;

            ALTER TABLE public.lotes_vales
                ADD CONSTRAINT lotes_numero_inicial_positivo CHECK (numero_inicial > 0),
                ADD CONSTRAINT lotes_extremos_ordenados CHECK (numero_final >= numero_inicial);

            -- numrange evita el desbordamiento al cerrar un rango en el máximo bigint.
            ALTER TABLE public.lotes_vales
                ADD CONSTRAINT lotes_rangos_disjuntos EXCLUDE USING gist (
                    serie_correlativa_id WITH =,
                    numrange(numero_inicial::numeric, numero_final::numeric, '[]') WITH &&
                ),
                ADD COLUMN anio_integridad smallint,
                ADD COLUMN codigo_serie_integridad varchar(32),
                ADD COLUMN numeracion_fijada boolean NOT NULL DEFAULT false;

            UPDATE public.lotes_vales l
            SET anio_integridad = s.anio,
                codigo_serie_integridad = s.codigo_serie,
                numeracion_fijada = EXISTS (SELECT 1 FROM public.entregas_policia e WHERE e.lote_vale_id = l.id)
                    OR EXISTS (SELECT 1 FROM public.vales_emision v WHERE v.lote_vale_id = l.id)
            FROM public.series_correlativas s
            WHERE s.id = l.serie_correlativa_id;

            ALTER TABLE public.periodos ADD CONSTRAINT periodos_id_anio_key UNIQUE (id, anio);
            ALTER TABLE public.series_correlativas
                ADD CONSTRAINT series_id_anio_codigo_key UNIQUE (id, anio, codigo_serie);
            ALTER TABLE public.lotes_vales
                ALTER COLUMN anio_integridad SET NOT NULL,
                ALTER COLUMN codigo_serie_integridad SET NOT NULL,
                ADD CONSTRAINT lotes_periodo_gestion_fk FOREIGN KEY (periodo_id, anio_integridad)
                    REFERENCES public.periodos (id, anio),
                ADD CONSTRAINT lotes_serie_gestion_codigo_fk
                    FOREIGN KEY (serie_correlativa_id, anio_integridad, codigo_serie_integridad)
                    REFERENCES public.series_correlativas (id, anio, codigo_serie);

            ALTER TABLE public.vales_emision ADD COLUMN serie_efectiva_id bigint;
            UPDATE public.vales_emision v
            SET serie_efectiva_id = v.serie_correlativa_id
            WHERE v.serie_correlativa_id IS NOT NULL AND v.entrega_policia_id IS NULL;
            UPDATE public.vales_emision v
            SET serie_efectiva_id = l.serie_correlativa_id
            FROM public.entregas_policia e
            JOIN public.lotes_vales l ON l.id = e.lote_vale_id
            WHERE e.id = v.entrega_policia_id;
            ALTER TABLE public.vales_emision
                ADD CONSTRAINT vales_serie_efectiva_numero_key UNIQUE (serie_efectiva_id, numero_vale);

            CREATE FUNCTION public.sigecom_proteger_lote() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.numeracion_fijada AND (
                    NOT NEW.numeracion_fijada OR
                    (NEW.numero_inicial, NEW.numero_final, NEW.serie_correlativa_id, NEW.periodo_id)
                        IS DISTINCT FROM (OLD.numero_inicial, OLD.numero_final, OLD.serie_correlativa_id, OLD.periodo_id)
                ) THEN
                    RAISE EXCEPTION 'El rango, la serie y el período de un lote asociado a una entrega o emisión son inmutables'
                        USING ERRCODE = '23514';
                END IF;

                SELECT anio, codigo_serie INTO NEW.anio_integridad, NEW.codigo_serie_integridad
                FROM public.series_correlativas WHERE id = NEW.serie_correlativa_id;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'La serie del lote no existe' USING ERRCODE = '23503';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER sigecom_proteger_lote
                BEFORE INSERT OR UPDATE ON public.lotes_vales
                FOR EACH ROW EXECUTE FUNCTION public.sigecom_proteger_lote();

            CREATE FUNCTION public.sigecom_fijar_numeracion_lote(lote_id bigint) RETURNS void
            LANGUAGE sql AS $$
                -- La primera referencia escribe el lote y se serializa con los cambios del rango.
                UPDATE public.lotes_vales SET numeracion_fijada = true
                WHERE id = lote_id AND NOT numeracion_fijada;
            $$;

            CREATE FUNCTION public.sigecom_proteger_lote_entrega() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.lote_vale_id IS DISTINCT FROM OLD.lote_vale_id THEN
                        RAISE EXCEPTION 'El lote de una entrega policial es inmutable' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END IF;

                PERFORM public.sigecom_fijar_numeracion_lote(NEW.lote_vale_id);
                IF NOT EXISTS (
                    SELECT 1 FROM public.lotes_vales
                    WHERE id = NEW.lote_vale_id AND codigo_serie_integridad = 'POL-GAS'
                ) THEN
                    RAISE EXCEPTION 'La entrega policial requiere un lote POL-GAS' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER sigecom_proteger_lote_entrega
                BEFORE INSERT OR UPDATE OF lote_vale_id ON public.entregas_policia
                FOR EACH ROW EXECUTE FUNCTION public.sigecom_proteger_lote_entrega();

            CREATE FUNCTION public.sigecom_asignar_serie_efectiva() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.entrega_policia_id IS NOT NULL THEN
                    SELECT l.serie_correlativa_id INTO NEW.serie_efectiva_id
                    FROM public.entregas_policia e
                    JOIN public.lotes_vales l ON l.id = e.lote_vale_id
                    WHERE e.id = NEW.entrega_policia_id
                      AND l.codigo_serie_integridad = 'POL-GAS'
                      AND NEW.numero_vale BETWEEN l.numero_inicial AND l.numero_final;
                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'El vale no pertenece al rango POL-GAS de su entrega' USING ERRCODE = '23514';
                    END IF;
                ELSE
                    NEW.serie_efectiva_id := NEW.serie_correlativa_id;
                    IF NEW.lote_vale_id IS NOT NULL THEN
                        PERFORM public.sigecom_fijar_numeracion_lote(NEW.lote_vale_id);
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER sigecom_asignar_serie_efectiva
                BEFORE INSERT OR UPDATE OF serie_efectiva_id, serie_correlativa_id, entrega_policia_id,
                    numero_vale, lote_vale_id ON public.vales_emision
                FOR EACH ROW EXECUTE FUNCTION public.sigecom_asignar_serie_efectiva();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER sigecom_asignar_serie_efectiva ON public.vales_emision;
            DROP TRIGGER sigecom_proteger_lote_entrega ON public.entregas_policia;
            DROP TRIGGER sigecom_proteger_lote ON public.lotes_vales;
            DROP FUNCTION public.sigecom_asignar_serie_efectiva();
            DROP FUNCTION public.sigecom_proteger_lote_entrega();
            DROP FUNCTION public.sigecom_fijar_numeracion_lote(bigint);
            DROP FUNCTION public.sigecom_proteger_lote();

            ALTER TABLE public.vales_emision DROP COLUMN serie_efectiva_id;
            ALTER TABLE public.lotes_vales
                DROP CONSTRAINT lotes_rangos_disjuntos,
                DROP CONSTRAINT lotes_numero_inicial_positivo,
                DROP CONSTRAINT lotes_extremos_ordenados,
                DROP CONSTRAINT lotes_periodo_gestion_fk,
                DROP CONSTRAINT lotes_serie_gestion_codigo_fk,
                DROP COLUMN anio_integridad,
                DROP COLUMN codigo_serie_integridad,
                DROP COLUMN numeracion_fijada;
            ALTER TABLE public.periodos DROP CONSTRAINT periodos_id_anio_key;
            ALTER TABLE public.series_correlativas DROP CONSTRAINT series_id_anio_codigo_key;
            SQL);
    }

    private function validarDatosExistentes(): void
    {
        $conflictos = DB::select(<<<'SQL'
            WITH emisiones AS (
                SELECT v.id, v.numero_vale, v.entrega_policia_id, v.serie_correlativa_id,
                       COALESCE(l.serie_correlativa_id, v.serie_correlativa_id) AS serie_efectiva_id,
                       l.numero_inicial, l.numero_final, s.codigo_serie
                FROM public.vales_emision v
                LEFT JOIN public.entregas_policia e ON e.id = v.entrega_policia_id
                LEFT JOIN public.lotes_vales l ON l.id = e.lote_vale_id
                LEFT JOIN public.series_correlativas s ON s.id = l.serie_correlativa_id
            ), rangos AS (
                SELECT id, numero_inicial,
                       max(numero_final) OVER (
                           PARTITION BY serie_correlativa_id ORDER BY numero_inicial, id
                           ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                       ) AS mayor_fin_anterior
                FROM public.lotes_vales
                WHERE numero_inicial > 0 AND numero_final >= numero_inicial
            ), problemas AS (
                SELECT 'rango inválido' AS regla, id::text AS referencia
                FROM public.lotes_vales WHERE numero_inicial < 1 OR numero_final < numero_inicial
                UNION ALL
                SELECT 'lote superpuesto con uno anterior de su serie', id::text
                FROM rangos WHERE numero_inicial <= mayor_fin_anterior
                UNION ALL
                SELECT 'lote con año incompatible', l.id::text
                FROM public.lotes_vales l
                JOIN public.periodos p ON p.id = l.periodo_id
                JOIN public.series_correlativas s ON s.id = l.serie_correlativa_id
                WHERE p.anio <> s.anio
                UNION ALL
                SELECT 'entrega sin lote POL-GAS', e.id::text
                FROM public.entregas_policia e
                JOIN public.lotes_vales l ON l.id = e.lote_vale_id
                JOIN public.series_correlativas s ON s.id = l.serie_correlativa_id
                WHERE s.codigo_serie <> 'POL-GAS'
                UNION ALL
                SELECT 'emisión policial incompatible con su lote', id::text
                FROM emisiones WHERE entrega_policia_id IS NOT NULL
                    AND (codigo_serie IS DISTINCT FROM 'POL-GAS'
                         OR numero_vale NOT BETWEEN numero_inicial AND numero_final
                         OR (serie_correlativa_id IS NOT NULL AND serie_correlativa_id <> serie_efectiva_id))
                UNION ALL
                SELECT 'número repetido (serie/número)', serie_efectiva_id || '/' || numero_vale
                FROM emisiones WHERE serie_efectiva_id IS NOT NULL
                GROUP BY serie_efectiva_id, numero_vale HAVING count(*) > 1
            )
            SELECT regla, referencia FROM problemas ORDER BY regla, referencia LIMIT 20
            SQL);

        if ($conflictos !== []) {
            $muestras = array_map(fn ($fila) => "$fila->regla [$fila->referencia]", $conflictos);
            throw new RuntimeException('Conflictos previos de integridad (hasta 20): '.implode(', ', $muestras));
        }
    }
};
