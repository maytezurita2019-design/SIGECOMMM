<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.precios_combustible (
    id bigserial NOT NULL,
    tipo_combustible_id bigint NOT NULL,
    precio_unitario numeric(12,4) NOT NULL,
    fecha_inicio date NOT NULL,
    fecha_fin date,
    usuario_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    estado character varying(10) DEFAULT 'ACTIVO'::character varying NOT NULL,
    CONSTRAINT precios_combustible_estado_check CHECK (((estado)::text = ANY (ARRAY[('ACTIVO'::character varying)::text, ('INACTIVO'::character varying)::text]))),
    CONSTRAINT precios_combustible_vigencia_valida_check CHECK (((precio_unitario > (0)::numeric) AND ((fecha_fin IS NULL) OR (fecha_fin >= fecha_inicio))))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.precios_combustible');
    }
};
