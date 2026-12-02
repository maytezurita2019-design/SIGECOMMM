<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.solicitudes_vales (
    id bigserial NOT NULL,
    autorizacion_id bigint NOT NULL,
    tipo_combustible_id bigint,
    motivo text NOT NULL,
    observaciones text,
    estado character varying(255) DEFAULT 'PENDIENTE'::character varying NOT NULL,
    revisado_por bigint,
    revisado_en timestamp(0) without time zone,
    motivo_revision text,
    vale_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    kilometraje character varying(50),
    conductor_nombre_snapshot character varying(250),
    conductor_ci_snapshot character varying(20),
    conductor_cargo_snapshot character varying(150),
    unidad_id_snapshot bigint,
    unidad_nombre_snapshot character varying(150),
    operacion_id uuid,
    operacion_huella character(64),
    CONSTRAINT solicitudes_vales_estado_check CHECK (((estado)::text = ANY (ARRAY[('PENDIENTE'::character varying)::text, ('APROBADA'::character varying)::text, ('RECHAZADA'::character varying)::text, ('ATENDIDA'::character varying)::text]))),
    CONSTRAINT solicitudes_vales_operacion_completa CHECK (((operacion_id IS NULL) = (operacion_huella IS NULL)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.solicitudes_vales');
    }
};
