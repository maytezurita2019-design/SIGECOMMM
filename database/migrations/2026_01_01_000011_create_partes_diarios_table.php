<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.partes_diarios (
    id bigserial NOT NULL,
    vehiculo_id bigint NOT NULL,
    fecha date NOT NULL,
    presentado boolean DEFAULT false NOT NULL,
    observacion text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    km_inicial bigint,
    km_final bigint,
    odometro_funciona boolean,
    realizo_actividad boolean,
    CONSTRAINT parte_actividad_presentacion_check CHECK (((realizo_actividad IS DISTINCT FROM false) OR (presentado = false)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.partes_diarios');
    }
};
