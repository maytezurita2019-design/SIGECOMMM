<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE SEQUENCE public.vales_combustible_id_seq
    AS bigint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.vales_combustible_id_seq OWNED BY public.vales_emision.id;
ALTER TABLE ONLY public.vales_emision ALTER COLUMN id SET DEFAULT nextval('public.vales_combustible_id_seq'::regclass);

CREATE TABLE public.consumos_vale (
    vale_id bigint NOT NULL,
    numero_factura character varying(50),
    cantidad_litros numeric(21,13),
    precio_unitario numeric(12,4),
    fecha_carga date,
    total_factura numeric(14,2),
    consumo_verificacion character varying(255),
    consumo_enviado_en timestamp(0) without time zone,
    consumo_observacion text,
    consumo_revisado_por bigint,
    consumo_revisado_en timestamp(0) without time zone,
    consumo_reportado_por bigint,
    comprobante_consumo character varying(255),
    uso_registrado_por bigint,
    uso_registrado_en timestamp(0) without time zone,
    CONSTRAINT consumos_vale_verificacion_check CHECK (((consumo_verificacion)::text = ANY (ARRAY[('PENDIENTE'::character varying)::text, ('VERIFICADO'::character varying)::text, ('OBSERVADO'::character varying)::text])))
);

CREATE TABLE public.lotes_vales_series_legacy (
    lote_vale_id bigint NOT NULL,
    serie_vale_id bigint NOT NULL
);

CREATE TABLE public.tipos_serie_correlativa (
    codigo_serie character varying(32) NOT NULL,
    institucion character varying(32) NOT NULL,
    tipo_combustible_id bigint NOT NULL
);

CREATE TABLE public.vales_combustible_tipo_manual (
    vale_id bigint NOT NULL,
    tipo_combustible_id bigint NOT NULL
);

CREATE FUNCTION public.sigecom_conservar_autorizacion_solicitud() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NEW.autorizacion_id IS DISTINCT FROM OLD.autorizacion_id THEN
        RAISE EXCEPTION 'La autorización de una solicitud registrada es inmutable'
            USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_conservar_pareja_autorizada() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF (NEW.conductor_id, NEW.vehiculo_id) IS DISTINCT FROM (OLD.conductor_id, OLD.vehiculo_id) THEN
        RAISE EXCEPTION 'Cierre la autorización y registre otra para cambiar el conductor o el vehículo'
            USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_exigir_capacidad_vehiculo_nuevo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NEW.capacidad_tanque_litros IS NULL THEN
        RAISE EXCEPTION 'Ingresa la capacidad del tanque' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_fechas_serie() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        NEW.fecha_creacion := timezone('America/La_Paz', CURRENT_TIMESTAMP);
        NEW.fecha_cierre := CASE WHEN NEW.estado = 'INACTIVA' THEN timezone('America/La_Paz', CURRENT_TIMESTAMP) ELSE NULL END;
    ELSE
        NEW.fecha_creacion := OLD.fecha_creacion;
        NEW.creado_por := OLD.creado_por;
        IF OLD.estado = 'INACTIVA' AND (NEW.estado IS DISTINCT FROM OLD.estado OR NEW.ultimo_numero IS DISTINCT FROM OLD.ultimo_numero) THEN
            RAISE EXCEPTION 'Una serie cerrada no puede reabrirse ni emitir nuevos números' USING ERRCODE = '23514';
        END IF;
        NEW.fecha_cierre := CASE WHEN NEW.estado = 'INACTIVA' AND OLD.estado <> 'INACTIVA'
            THEN timezone('America/La_Paz', CURRENT_TIMESTAMP) ELSE OLD.fecha_cierre END;
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_reflejar_consumo_vale() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF ROW(
        NEW.numero_factura, NEW.cantidad_litros, NEW.precio_unitario,
        NEW.total, NEW.fecha_carga, NEW.total_factura,
        NEW.consumo_verificacion, NEW.consumo_enviado_en, NEW.consumo_observacion,
        NEW.consumo_revisado_por, NEW.consumo_revisado_en, NEW.consumo_reportado_por,
        NEW.comprobante_consumo, NEW.uso_registrado_por, NEW.uso_registrado_en
    ) IS NULL THEN
        DELETE FROM public.consumos_vale WHERE vale_id = NEW.id;
        RETURN NEW;
    END IF;

    INSERT INTO public.consumos_vale (
        vale_id, numero_factura, cantidad_litros, precio_unitario,
        total, fecha_carga, total_factura, consumo_verificacion,
        consumo_enviado_en, consumo_observacion, consumo_revisado_por, consumo_revisado_en,
        consumo_reportado_por, comprobante_consumo, uso_registrado_por, uso_registrado_en
    ) VALUES (
        NEW.id, NEW.numero_factura, NEW.cantidad_litros,
        NEW.precio_unitario, NEW.total, NEW.fecha_carga,
        NEW.total_factura, NEW.consumo_verificacion, NEW.consumo_enviado_en,
        NEW.consumo_observacion, NEW.consumo_revisado_por, NEW.consumo_revisado_en,
        NEW.consumo_reportado_por, NEW.comprobante_consumo, NEW.uso_registrado_por,
        NEW.uso_registrado_en
    )
    ON CONFLICT (vale_id) DO UPDATE SET
        numero_factura = EXCLUDED.numero_factura,
        cantidad_litros = EXCLUDED.cantidad_litros,
        precio_unitario = EXCLUDED.precio_unitario,
        total = EXCLUDED.total,
        fecha_carga = EXCLUDED.fecha_carga,
        total_factura = EXCLUDED.total_factura,
        consumo_verificacion = EXCLUDED.consumo_verificacion,
        consumo_enviado_en = EXCLUDED.consumo_enviado_en,
        consumo_observacion = EXCLUDED.consumo_observacion,
        consumo_revisado_por = EXCLUDED.consumo_revisado_por,
        consumo_revisado_en = EXCLUDED.consumo_revisado_en,
        consumo_reportado_por = EXCLUDED.consumo_reportado_por,
        comprobante_consumo = EXCLUDED.comprobante_consumo,
        uso_registrado_por = EXCLUDED.uso_registrado_por,
        uso_registrado_en = EXCLUDED.uso_registrado_en;

    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_regla_anual_desde_2027() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE anterior integer;
BEGIN
    IF TG_OP = 'INSERT' THEN
        PERFORM pg_advisory_xact_lock(hashtext('sigecom_series_correlativas_anio'), NEW.anio::integer);
        IF NEW.anio < 2026 OR NEW.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer THEN
            RAISE EXCEPTION 'Una gestión nueva solo se inicia al llegar su año' USING ERRCODE = '23514';
        END IF;
        SELECT MAX(anio) INTO anterior FROM public.series_correlativas WHERE anio < NEW.anio;
        IF anterior IS NOT NULL AND NEW.anio <> anterior + 1 THEN
            RAISE EXCEPTION 'Solo se puede iniciar la gestión siguiente a la última asignada' USING ERRCODE = '23514';
        END IF;
        IF NEW.codigo_serie NOT IN ('GAMS-GAS', 'GAMS-DIE', 'POL-GAS') THEN
            RAISE EXCEPTION 'Solo están autorizadas las tres series institucionales' USING ERRCODE = '23514';
        END IF;
        IF EXISTS (SELECT 1 FROM public.series_correlativas WHERE anio = NEW.anio AND bloqueada_en IS NOT NULL)
           OR EXISTS (SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v WHERE anio = NEW.anio)
           OR EXISTS (SELECT 1 FROM public.lotes_vales l JOIN public.periodos p ON p.id = l.periodo_id WHERE p.anio = NEW.anio) THEN
            RAISE EXCEPTION 'La gestión ya tiene movimientos y no admite nuevas series' USING ERRCODE = '23514';
        END IF;
    ELSIF OLD.anio >= 2026 THEN
        IF NEW.numero_inicial < OLD.numero_inicial OR NEW.ultimo_numero < OLD.ultimo_numero THEN
            RAISE EXCEPTION 'La serie anual asignada solo puede avanzar, nunca retroceder' USING ERRCODE = '23514';
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_regla_anual_por_serie() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE anterior integer;
BEGIN
    IF TG_OP = 'INSERT' THEN
        PERFORM pg_advisory_xact_lock(hashtext('sigecom_series_correlativas_anio'), NEW.anio::integer);
        IF NEW.anio < 2026 OR NEW.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer THEN
            RAISE EXCEPTION 'Una gestión nueva solo se inicia al llegar su año' USING ERRCODE = '23514';
        END IF;
        SELECT MAX(anio) INTO anterior FROM public.series_correlativas WHERE anio < NEW.anio;
        IF anterior IS NOT NULL AND NEW.anio <> anterior + 1 THEN
            RAISE EXCEPTION 'Solo se puede iniciar la gestión siguiente a la última asignada' USING ERRCODE = '23514';
        END IF;
        IF NEW.codigo_serie NOT IN ('GAMS-GAS', 'GAMS-DIE', 'POL-GAS') THEN
            RAISE EXCEPTION 'Solo están autorizadas las tres series institucionales' USING ERRCODE = '23514';
        END IF;
        IF EXISTS (SELECT 1 FROM public.series_correlativas WHERE anio = NEW.anio AND bloqueada_en IS NOT NULL)
           OR EXISTS (
               SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v
               LEFT JOIN public.series_correlativas s ON s.id = v.serie_correlativa_id
               WHERE COALESCE(s.anio, v.anio) = NEW.anio
           )
           OR EXISTS (SELECT 1 FROM public.lotes_vales l JOIN public.periodos p ON p.id = l.periodo_id WHERE p.anio = NEW.anio) THEN
            RAISE EXCEPTION 'La gestión ya tiene movimientos y no admite nuevas series' USING ERRCODE = '23514';
        END IF;
    ELSIF OLD.anio >= 2026 THEN
        IF NEW.numero_inicial < OLD.numero_inicial OR NEW.ultimo_numero < OLD.ultimo_numero THEN
            RAISE EXCEPTION 'La serie anual asignada solo puede avanzar, nunca retroceder' USING ERRCODE = '23514';
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_avance() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE piso bigint;
BEGIN
    IF OLD.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer THEN
        RAISE EXCEPTION 'La gestión anterior es solo historial' USING ERRCODE = '23514';
    END IF;
    SELECT GREATEST(COALESCE((SELECT MAX(numero_vale) FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v WHERE serie_correlativa_id = OLD.id), 0),
                    COALESCE((SELECT MAX(numero_final) FROM public.lotes_vales WHERE serie_correlativa_id = OLD.id), 0)) INTO piso;
    IF NEW.ultimo_numero < piso OR ((OLD.bloqueada_en IS NOT NULL OR piso > 0) AND NEW.ultimo_numero <= OLD.ultimo_numero) THEN
        RAISE EXCEPTION 'El correlativo de % (%) debe avanzar: no puede retroceder ni repetirse', OLD.codigo_serie, OLD.anio USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_configuracion() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NEW.codigo_serie IS DISTINCT FROM OLD.codigo_serie OR NEW.anio IS DISTINCT FROM OLD.anio THEN
        RAISE EXCEPTION 'No se puede cambiar la identidad de una serie histórica' USING ERRCODE = '23514';
    END IF;
    IF (OLD.bloqueada_en IS NOT NULL OR EXISTS (SELECT 1 FROM public.series_correlativas WHERE anio = OLD.anio AND bloqueada_en IS NOT NULL))
       AND (NEW.numero_inicial IS DISTINCT FROM OLD.numero_inicial OR NEW.relleno IS DISTINCT FROM OLD.relleno
            OR (OLD.bloqueada_en IS NOT NULL AND NEW.bloqueada_en IS NULL)) THEN
        RAISE EXCEPTION 'El inicio y relleno están bloqueados por los movimientos de esta gestión' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_numero_emitido() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.numero_vale IS DISTINCT FROM OLD.numero_vale OR NEW.serie_correlativa_id IS DISTINCT FROM OLD.serie_correlativa_id OR NEW.anio IS DISTINCT FROM OLD.anio THEN
            RAISE EXCEPTION 'Un número emitido no puede cambiarse ni trasladarse de serie o gestión' USING ERRCODE = '23514';
        END IF;
    ELSIF NEW.serie_correlativa_id IS NOT NULL THEN
        IF NEW.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer THEN
            RAISE EXCEPTION 'Solo se pueden emitir vales en la gestión actual' USING ERRCODE = '23514';
        END IF;
        IF NOT EXISTS (SELECT 1 FROM public.series_correlativas s WHERE s.id = NEW.serie_correlativa_id AND s.anio = NEW.anio
                       AND s.estado = 'ACTIVA' AND NEW.numero_vale BETWEEN s.numero_inicial AND s.ultimo_numero) THEN
            RAISE EXCEPTION 'El vale no corresponde al rango autorizado de su serie' USING ERRCODE = '23514';
        END IF;
        IF NEW.entrega_policia_id IS NULL AND EXISTS (SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v WHERE v.serie_correlativa_id = NEW.serie_correlativa_id AND v.numero_vale >= NEW.numero_vale) THEN
            RAISE EXCEPTION 'El nuevo vale debe ser mayor que todos los números ya utilizados en su serie' USING ERRCODE = '23514';
        END IF;
        -- Policía utiliza números que ya fueron reservados al crear su lote.
        IF NEW.entrega_policia_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM public.lotes_vales l WHERE l.id = NEW.lote_vale_id
                       AND l.serie_correlativa_id = NEW.serie_correlativa_id AND NEW.numero_vale BETWEEN l.numero_inicial AND l.numero_final) THEN
            RAISE EXCEPTION 'El número policial no pertenece al lote reservado' USING ERRCODE = '23514';
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_numero_emitido_por_entrega() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.numero_vale IS DISTINCT FROM OLD.numero_vale
            OR NEW.serie_correlativa_id IS DISTINCT FROM OLD.serie_correlativa_id
            OR NEW.anio IS DISTINCT FROM OLD.anio
            OR NEW.entrega_policia_id IS DISTINCT FROM OLD.entrega_policia_id THEN
            RAISE EXCEPTION 'La numeración y la entrega de un vale emitido son inmutables' USING ERRCODE = '23514';
        END IF;
        RETURN NEW;
    END IF;

    IF NEW.serie_correlativa_id IS NOT NULL THEN
        IF NEW.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer THEN
            RAISE EXCEPTION 'Solo se pueden emitir vales en la gestión actual' USING ERRCODE = '23514';
        END IF;
        IF NOT EXISTS (
            SELECT 1 FROM public.series_correlativas s
            WHERE s.id = NEW.serie_correlativa_id AND s.anio = NEW.anio AND s.estado = 'ACTIVA'
                AND NEW.numero_vale BETWEEN s.numero_inicial AND s.ultimo_numero
        ) THEN
            RAISE EXCEPTION 'El vale no corresponde al rango autorizado de su serie' USING ERRCODE = '23514';
        END IF;
        IF NEW.entrega_policia_id IS NULL AND EXISTS (
            SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v
            WHERE v.serie_correlativa_id = NEW.serie_correlativa_id AND v.numero_vale >= NEW.numero_vale
        ) THEN
            RAISE EXCEPTION 'El nuevo vale debe ser mayor que todos los números ya utilizados en su serie' USING ERRCODE = '23514';
        END IF;
    END IF;

    IF NEW.entrega_policia_id IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM public.entregas_policia e
        JOIN public.lotes_vales l ON l.id = e.lote_vale_id
        WHERE e.id = NEW.entrega_policia_id AND l.serie_correlativa_id = NEW.serie_correlativa_id
            AND NEW.numero_vale BETWEEN l.numero_inicial AND l.numero_final
            
    ) THEN
        RAISE EXCEPTION 'El número policial no pertenece al rango reservado de su entrega y lote' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_numero_emitido_por_serie() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE
    serie_id bigint;
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.numero_vale IS DISTINCT FROM OLD.numero_vale
            OR NEW.serie_correlativa_id IS DISTINCT FROM OLD.serie_correlativa_id
            OR NEW.anio IS DISTINCT FROM OLD.anio
            OR NEW.entrega_policia_id IS DISTINCT FROM OLD.entrega_policia_id THEN
            RAISE EXCEPTION 'La numeración y la entrega de un vale emitido son inmutables' USING ERRCODE = '23514';
        END IF;
        RETURN NEW;
    END IF;

    IF NEW.entrega_policia_id IS NOT NULL THEN
        SELECT l.serie_correlativa_id INTO serie_id
        FROM public.entregas_policia e
        JOIN public.lotes_vales l ON l.id = e.lote_vale_id
        WHERE e.id = NEW.entrega_policia_id
          AND NEW.numero_vale BETWEEN l.numero_inicial AND l.numero_final
          ;

        IF NOT FOUND OR serie_id IS NULL THEN
            RAISE EXCEPTION 'El número policial no pertenece al rango de su entrega y lote' USING ERRCODE = '23514';
        END IF;

        IF NEW.serie_correlativa_id IS NOT NULL
           AND NEW.serie_correlativa_id IS DISTINCT FROM serie_id THEN
            RAISE EXCEPTION 'El vale no corresponde a la serie de su entrega policial' USING ERRCODE = '23514';
        END IF;
    ELSE
        serie_id := NEW.serie_correlativa_id;
    END IF;

    IF serie_id IS NOT NULL THEN
        IF EXISTS (
            SELECT 1 FROM public.series_correlativas s
            WHERE s.id = serie_id
              AND s.anio <> EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer
        ) THEN
            RAISE EXCEPTION 'Solo se pueden emitir vales en la gestión actual' USING ERRCODE = '23514';
        END IF;

        IF NOT EXISTS (
            SELECT 1 FROM public.series_correlativas s
            WHERE s.id = serie_id AND s.estado = 'ACTIVA'
              AND NEW.numero_vale BETWEEN s.numero_inicial AND s.ultimo_numero
        ) THEN
            RAISE EXCEPTION 'El vale no corresponde al rango autorizado de su serie' USING ERRCODE = '23514';
        END IF;

        IF NEW.entrega_policia_id IS NULL AND EXISTS (
            SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v
            WHERE v.serie_correlativa_id = serie_id AND v.numero_vale >= NEW.numero_vale
        ) THEN
            RAISE EXCEPTION 'El nuevo vale debe ser mayor que todos los números ya utilizados en su serie' USING ERRCODE = '23514';
        END IF;

        IF NEW.entrega_policia_id IS NOT NULL AND EXISTS (
            SELECT 1 FROM (
            SELECT emision.numero_vale, emision.anio, emision.entrega_policia_id,
                   COALESCE(emision.serie_correlativa_id, lote.serie_correlativa_id) AS serie_correlativa_id
            FROM public.vales_emision emision
            LEFT JOIN public.entregas_policia entrega ON entrega.id = emision.entrega_policia_id
            LEFT JOIN public.lotes_vales lote ON lote.id = entrega.lote_vale_id
        ) v
            WHERE v.serie_correlativa_id = serie_id AND v.numero_vale = NEW.numero_vale
        ) THEN
            RAISE EXCEPTION 'El número ya fue registrado en esta serie' USING ERRCODE = '23505';
        END IF;
    END IF;

    RETURN NEW;
END $$;

CREATE FUNCTION public.sigecom_validar_periodo_asignacion_vehiculo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NEW.hasta IS NOT NULL AND NEW.hasta < NEW.desde THEN
        RAISE EXCEPTION 'La fecha de finalización no puede ser anterior a la fecha de inicio.'
            USING ERRCODE = 'check_violation';
    END IF;

    PERFORM pg_advisory_xact_lock(hashtextextended('sigecom_asignacion_vehiculo:' || NEW.vehiculo_id::text, 0));

    IF EXISTS (
        SELECT 1
        FROM public.conductor_vehiculo a
        WHERE a.vehiculo_id = NEW.vehiculo_id
          AND a.id <> COALESCE(NEW.id, 0)
          AND tsrange(a.desde, a.hasta, '[)') && tsrange(NEW.desde, NEW.hasta, '[)')
    ) THEN
        RAISE EXCEPTION 'El periodo se solapa con otra asignación histórica de este vehículo.'
            USING ERRCODE = 'exclusion_violation';
    END IF;
    RETURN NEW;
END;
$$;

ALTER TABLE ONLY public.aperturas_programaticas
    ADD CONSTRAINT aperturas_programaticas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.conductor_vehiculo
    ADD CONSTRAINT conductor_vehiculo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.conductores
    ADD CONSTRAINT conductores_ci_unique UNIQUE (ci);

ALTER TABLE ONLY public.conductores
    ADD CONSTRAINT conductores_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.conductores
    ADD CONSTRAINT conductores_usuario_id_unique UNIQUE (usuario_id);

ALTER TABLE ONLY public.consumos_vale
    ADD CONSTRAINT consumos_vale_pkey PRIMARY KEY (vale_id);

ALTER TABLE ONLY public.entregas_policia
    ADD CONSTRAINT entregas_policia_lote_vale_id_unique UNIQUE (lote_vale_id);

ALTER TABLE ONLY public.entregas_policia
    ADD CONSTRAINT entregas_policia_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.entregas_policia
    ADD CONSTRAINT entregas_policia_solicitud_token_unique UNIQUE (solicitud_token);

ALTER TABLE ONLY public.estaciones_servicio
    ADD CONSTRAINT estaciones_servicio_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.fuentes_financiamiento
    ADD CONSTRAINT fuentes_financiamiento_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.fuentes_financiamiento
    ADD CONSTRAINT fuentes_financiamiento_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.lotes_vales
    ADD CONSTRAINT lotes_vales_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.lotes_vales_series_legacy
    ADD CONSTRAINT lotes_vales_series_legacy_pkey PRIMARY KEY (lote_vale_id);

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.organismos_financiadores
    ADD CONSTRAINT organismos_financiadores_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.organismos_financiadores
    ADD CONSTRAINT organismos_financiadores_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.partes_diarios
    ADD CONSTRAINT partes_diarios_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.partes_diarios
    ADD CONSTRAINT partes_diarios_vehiculo_fecha_unique UNIQUE (vehiculo_id, fecha);

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);

ALTER TABLE ONLY public.periodos
    ADD CONSTRAINT periodos_mes_anio_unique UNIQUE (mes, anio);

ALTER TABLE ONLY public.periodos
    ADD CONSTRAINT periodos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.precios_combustible
    ADD CONSTRAINT precios_combustible_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.series_correlativas
    ADD CONSTRAINT series_correlativas_codigo_anio_unique UNIQUE (codigo_serie, anio);

ALTER TABLE ONLY public.series_correlativas
    ADD CONSTRAINT series_correlativas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.series_vales
    ADD CONSTRAINT series_vales_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_vale_id_unique UNIQUE (vale_id);

ALTER TABLE ONLY public.tipos_combustible
    ADD CONSTRAINT tipos_combustible_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.tipos_combustible
    ADD CONSTRAINT tipos_combustible_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tipos_serie_correlativa
    ADD CONSTRAINT tipos_serie_correlativa_pkey PRIMARY KEY (codigo_serie);

ALTER TABLE ONLY public.unidades
    ADD CONSTRAINT unidades_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_correo_unique UNIQUE (correo);

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_codigo_verificacion_unique UNIQUE (codigo_verificacion);

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_qr_token_unique UNIQUE (qr_token);

ALTER TABLE ONLY public.vales_combustible_tipo_manual
    ADD CONSTRAINT vales_combustible_tipo_manual_pkey PRIMARY KEY (vale_id);

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_correlativa_numero_unique UNIQUE (serie_correlativa_id, numero_vale);

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_serie_numero_unique UNIQUE (serie_vale_id, numero_vale);

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_placa_unique UNIQUE (placa);

ALTER TABLE ONLY public.aperturas_programaticas
    ADD CONSTRAINT aperturas_programaticas_fuente_financiamiento_id_foreign FOREIGN KEY (fuente_financiamiento_id) REFERENCES public.fuentes_financiamiento(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.aperturas_programaticas
    ADD CONSTRAINT aperturas_programaticas_organismo_financiador_id_foreign FOREIGN KEY (organismo_financiador_id) REFERENCES public.organismos_financiadores(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.conductor_vehiculo
    ADD CONSTRAINT conductor_vehiculo_autorizado_por_foreign FOREIGN KEY (autorizado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.conductor_vehiculo
    ADD CONSTRAINT conductor_vehiculo_conductor_id_foreign FOREIGN KEY (conductor_id) REFERENCES public.conductores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.conductor_vehiculo
    ADD CONSTRAINT conductor_vehiculo_vehiculo_id_foreign FOREIGN KEY (vehiculo_id) REFERENCES public.vehiculos(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.conductores
    ADD CONSTRAINT conductores_unidad_id_foreign FOREIGN KEY (unidad_id) REFERENCES public.unidades(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.conductores
    ADD CONSTRAINT conductores_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.consumos_vale
    ADD CONSTRAINT consumos_vale_consumo_reportado_por_fkey FOREIGN KEY (consumo_reportado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.consumos_vale
    ADD CONSTRAINT consumos_vale_consumo_revisado_por_fkey FOREIGN KEY (consumo_revisado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.consumos_vale
    ADD CONSTRAINT consumos_vale_uso_registrado_por_fkey FOREIGN KEY (uso_registrado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.consumos_vale
    ADD CONSTRAINT consumos_vale_vale_id_fkey FOREIGN KEY (vale_id) REFERENCES public.vales_emision(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.entregas_policia
    ADD CONSTRAINT entregas_policia_lote_vale_id_foreign FOREIGN KEY (lote_vale_id) REFERENCES public.lotes_vales(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.entregas_policia
    ADD CONSTRAINT entregas_policia_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.lotes_vales
    ADD CONSTRAINT lotes_vales_periodo_id_foreign FOREIGN KEY (periodo_id) REFERENCES public.periodos(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.lotes_vales
    ADD CONSTRAINT lotes_vales_serie_correlativa_id_foreign FOREIGN KEY (serie_correlativa_id) REFERENCES public.series_correlativas(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.lotes_vales_series_legacy
    ADD CONSTRAINT lotes_vales_series_legacy_lote_foreign FOREIGN KEY (lote_vale_id) REFERENCES public.lotes_vales(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.lotes_vales_series_legacy
    ADD CONSTRAINT lotes_vales_series_legacy_serie_foreign FOREIGN KEY (serie_vale_id) REFERENCES public.series_vales(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.lotes_vales
    ADD CONSTRAINT lotes_vales_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.partes_diarios
    ADD CONSTRAINT partes_diarios_vehiculo_id_foreign FOREIGN KEY (vehiculo_id) REFERENCES public.vehiculos(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.precios_combustible
    ADD CONSTRAINT precios_combustible_tipo_combustible_id_foreign FOREIGN KEY (tipo_combustible_id) REFERENCES public.tipos_combustible(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.precios_combustible
    ADD CONSTRAINT precios_combustible_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE ONLY public.series_correlativas
    ADD CONSTRAINT series_correlativas_creado_por_foreign FOREIGN KEY (creado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.series_correlativas
    ADD CONSTRAINT series_correlativas_tipo_foreign FOREIGN KEY (codigo_serie) REFERENCES public.tipos_serie_correlativa(codigo_serie) ON DELETE RESTRICT;

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_autorizacion_id_foreign FOREIGN KEY (autorizacion_id) REFERENCES public.conductor_vehiculo(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_revisado_por_foreign FOREIGN KEY (revisado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_tipo_combustible_id_foreign FOREIGN KEY (tipo_combustible_id) REFERENCES public.tipos_combustible(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.solicitudes_vales
    ADD CONSTRAINT solicitudes_vales_vale_id_foreign FOREIGN KEY (vale_id) REFERENCES public.vales_emision(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.tipos_serie_correlativa
    ADD CONSTRAINT tipos_serie_correlativa_tipo_combustible_id_foreign FOREIGN KEY (tipo_combustible_id) REFERENCES public.tipos_combustible(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_rol_id_foreign FOREIGN KEY (rol_id) REFERENCES public.roles(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_apertura_programatica_id_foreign FOREIGN KEY (apertura_programatica_id) REFERENCES public.aperturas_programaticas(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_entrega_policia_id_foreign FOREIGN KEY (entrega_policia_id) REFERENCES public.entregas_policia(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_estacion_servicio_id_foreign FOREIGN KEY (estacion_servicio_id) REFERENCES public.estaciones_servicio(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_lote_vale_id_foreign FOREIGN KEY (lote_vale_id) REFERENCES public.lotes_vales(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_periodo_id_foreign FOREIGN KEY (periodo_id) REFERENCES public.periodos(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_serie_correlativa_id_foreign FOREIGN KEY (serie_correlativa_id) REFERENCES public.series_correlativas(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_serie_vale_id_foreign FOREIGN KEY (serie_vale_id) REFERENCES public.series_vales(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_combustible_tipo_manual
    ADD CONSTRAINT vales_combustible_tipo_manual_tipo_id_foreign FOREIGN KEY (tipo_combustible_id) REFERENCES public.tipos_combustible(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_combustible_tipo_manual
    ADD CONSTRAINT vales_combustible_tipo_manual_vale_id_foreign FOREIGN KEY (vale_id) REFERENCES public.vales_emision(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vales_emision
    ADD CONSTRAINT vales_combustible_vehiculo_id_foreign FOREIGN KEY (vehiculo_id) REFERENCES public.vehiculos(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_apertura_programatica_id_foreign FOREIGN KEY (apertura_programatica_id) REFERENCES public.aperturas_programaticas(id) ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE ONLY public.vehiculos
    ADD CONSTRAINT vehiculos_unidad_id_foreign FOREIGN KEY (unidad_id) REFERENCES public.unidades(id) ON UPDATE CASCADE ON DELETE RESTRICT;

CREATE UNIQUE INDEX conductor_asignacion_activa_unique ON public.conductor_vehiculo USING btree (conductor_id) WHERE (hasta IS NULL);

CREATE UNIQUE INDEX conductor_habitual_activo_unique ON public.conductor_vehiculo USING btree (conductor_id) WHERE ((hasta IS NULL) AND (habitual = true));

CREATE UNIQUE INDEX conductor_vehiculo_activo_unique ON public.conductor_vehiculo USING btree (conductor_id, vehiculo_id) WHERE (hasta IS NULL);

CREATE UNIQUE INDEX conductor_vehiculo_asignacion_abierta_unique ON public.conductor_vehiculo USING btree (vehiculo_id) WHERE (hasta IS NULL);

CREATE INDEX notifications_notifiable_type_notifiable_id_index ON public.notifications USING btree (notifiable_type, notifiable_id);

CREATE UNIQUE INDEX precios_combustible_tipo_inicio_unique ON public.precios_combustible USING btree (tipo_combustible_id, fecha_inicio);

CREATE INDEX precios_combustible_vigencia_idx ON public.precios_combustible USING btree (tipo_combustible_id, fecha_inicio, fecha_fin);

CREATE UNIQUE INDEX roles_nombre_normalizado_unique ON public.roles USING btree (lower(TRIM(BOTH FROM nombre)));

CREATE INDEX solicitudes_vales_autorizacion_idx ON public.solicitudes_vales USING btree (autorizacion_id);

CREATE INDEX solicitudes_vales_estado_index ON public.solicitudes_vales USING btree (estado);

CREATE INDEX solicitudes_vales_operacion_id_idx ON public.solicitudes_vales USING btree (operacion_id) WHERE (operacion_id IS NOT NULL);

CREATE UNIQUE INDEX unidades_nombre_normalizado_unique ON public.unidades USING btree (lower(TRIM(BOTH FROM nombre)));

CREATE UNIQUE INDEX unidades_sigla_normalizada_unique ON public.unidades USING btree (lower(TRIM(BOTH FROM sigla)));

CREATE UNIQUE INDEX usuarios_correo_normalizado_unique ON public.usuarios USING btree (lower(TRIM(BOTH FROM correo)));

CREATE UNIQUE INDEX vales_policial_entrega_numero_unique ON public.vales_emision USING btree (entrega_policia_id, numero_vale) WHERE (entrega_policia_id IS NOT NULL);

CREATE TRIGGER sigecom_autorizacion_solicitud_inmutable BEFORE UPDATE OF autorizacion_id ON public.solicitudes_vales FOR EACH ROW EXECUTE FUNCTION public.sigecom_conservar_autorizacion_solicitud();

CREATE TRIGGER sigecom_avance_estricto BEFORE UPDATE OF ultimo_numero ON public.series_correlativas FOR EACH ROW EXECUTE FUNCTION public.sigecom_validar_avance();

CREATE TRIGGER sigecom_capacidad_vehiculo_nuevo BEFORE INSERT ON public.vehiculos FOR EACH ROW EXECUTE FUNCTION public.sigecom_exigir_capacidad_vehiculo_nuevo();

CREATE TRIGGER sigecom_configuracion_bloqueada BEFORE UPDATE OF numero_inicial, relleno, codigo_serie, anio, bloqueada_en ON public.series_correlativas FOR EACH ROW EXECUTE FUNCTION public.sigecom_validar_configuracion();

CREATE TRIGGER sigecom_fechas_serie BEFORE INSERT OR UPDATE ON public.series_correlativas FOR EACH ROW EXECUTE FUNCTION public.sigecom_fechas_serie();

CREATE TRIGGER sigecom_numero_emitido BEFORE INSERT OR UPDATE OF numero_vale, serie_correlativa_id, anio, entrega_policia_id ON public.vales_emision FOR EACH ROW EXECUTE FUNCTION public.sigecom_validar_numero_emitido_por_serie();

CREATE TRIGGER sigecom_pareja_autorizada_inmutable BEFORE UPDATE OF conductor_id, vehiculo_id ON public.conductor_vehiculo FOR EACH ROW EXECUTE FUNCTION public.sigecom_conservar_pareja_autorizada();

CREATE TRIGGER sigecom_periodo_asignacion_vehiculo BEFORE INSERT OR UPDATE OF vehiculo_id, desde, hasta ON public.conductor_vehiculo FOR EACH ROW EXECUTE FUNCTION public.sigecom_validar_periodo_asignacion_vehiculo();

CREATE TRIGGER sigecom_regla_anual_futura BEFORE INSERT OR UPDATE OF numero_inicial, ultimo_numero ON public.series_correlativas FOR EACH ROW EXECUTE FUNCTION public.sigecom_regla_anual_por_serie();
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared(<<<'SQL'
DO $$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT conrelid::regclass AS table_name, conname, contype
        FROM pg_constraint
        WHERE connamespace = 'public'::regnamespace
          AND conrelid <> 'public.migrations'::regclass
        ORDER BY CASE WHEN contype = 'f' THEN 0 ELSE 1 END
    LOOP
        EXECUTE format('ALTER TABLE %s DROP CONSTRAINT %I', item.table_name, item.conname);
    END LOOP;
END $$;

DROP VIEW IF EXISTS public.vales_combustible CASCADE;
DO $$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT oid::regprocedure AS function_signature
        FROM pg_proc
        WHERE pronamespace = 'public'::regnamespace
          AND proname LIKE 'sigecom\_%' ESCAPE '\'
    LOOP
        EXECUTE format('DROP FUNCTION %s CASCADE', item.function_signature);
    END LOOP;
END $$;
DROP TABLE IF EXISTS public.vales_combustible_tipo_manual;
DROP TABLE IF EXISTS public.lotes_vales_series_legacy;
DROP TABLE IF EXISTS public.tipos_serie_correlativa;
DROP TABLE IF EXISTS public.consumos_vale;
SQL);
    }
};
