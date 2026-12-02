<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.series_correlativas (
    id bigserial NOT NULL,
    codigo_serie character varying(32) NOT NULL,
    ultimo_numero bigint NOT NULL,
    anio smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    estado character varying(20) DEFAULT 'ACTIVA'::character varying NOT NULL,
    numero_inicial bigint,
    relleno smallint,
    bloqueada_en timestamp(0) without time zone,
    fecha_creacion timestamp(0) without time zone DEFAULT timezone('America/La_Paz'::text, CURRENT_TIMESTAMP) NOT NULL,
    fecha_cierre timestamp(0) without time zone,
    motivo_gestion text,
    creado_por bigint,
    CONSTRAINT series_configuracion_anual_check CHECK (((numero_inicial >= 1) AND ((relleno >= 1) AND (relleno <= 15)) AND (ultimo_numero >= (numero_inicial - 1)) AND (ultimo_numero <= '999999999999999'::bigint)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.series_correlativas');
    }
};
