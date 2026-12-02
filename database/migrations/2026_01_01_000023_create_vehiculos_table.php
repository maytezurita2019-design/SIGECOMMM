<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.vehiculos (
    id bigserial NOT NULL,
    codigo character varying(50) NOT NULL,
    placa character varying(20) NOT NULL,
    tipo character varying(100),
    industria character varying(100),
    marca character varying(100),
    color character varying(50),
    unidad_id bigint NOT NULL,
    estado boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    apertura_programatica_id bigint,
    detalle_asignacion_predeterminado text,
    capacidad_tanque_litros numeric(10,2),
    CONSTRAINT vehiculos_capacidad_tanque_positiva CHECK (((capacidad_tanque_litros IS NULL) OR (capacidad_tanque_litros > (0)::numeric)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.vehiculos');
    }
};
