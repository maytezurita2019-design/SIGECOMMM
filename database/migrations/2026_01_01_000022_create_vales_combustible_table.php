<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.vales_emision (
    id bigint NOT NULL,
    numero_vale bigint NOT NULL,
    fecha date,
    lote_vale_id bigint,
    vehiculo_id bigint,
    apertura_programatica_id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    kilometraje character varying(50),
    observacion text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    estacion_servicio_id bigint,
    periodo_id bigint,
    estado character varying(20) DEFAULT 'EMITIDO'::character varying NOT NULL,
    motivo_anulacion text,
    fecha_anulacion timestamp(0) without time zone,
    documento_respaldo character varying(255),
    anio smallint,
    entrega_policia_id bigint,
    serie_vale_id bigint,
    detalle_asignacion text,
    serie_correlativa_id bigint,
    qr_token character varying(64),
    codigo_verificacion character varying(11),
    consumo_clave_hash character varying(255),
    conductor_nombre character varying(250),
    conductor_ci character varying(20),
    conductor_cargo character varying(150),
    lugar_entrega character varying(150),
    CONSTRAINT vales_anio_segun_numeracion CHECK ((((serie_correlativa_id IS NULL) AND (entrega_policia_id IS NULL)) = (anio IS NOT NULL))),
    CONSTRAINT vales_policiales_lote_por_entrega CHECK (((entrega_policia_id IS NULL) OR ((lote_vale_id IS NULL) AND (periodo_id IS NULL)))),
    CONSTRAINT vales_policiales_serie_derivada CHECK (((entrega_policia_id IS NULL) OR (serie_correlativa_id IS NULL)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.vales_emision');
    }
};
