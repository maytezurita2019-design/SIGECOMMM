<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.auditorias (
    id bigserial NOT NULL,
    usuario_id bigint,
    accion character varying(50) NOT NULL,
    tabla character varying(100) NOT NULL,
    registro_id bigint NOT NULL,
    datos_anteriores json,
    datos_nuevos json,
    ip character varying(45),
    descripcion text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.auditorias');
    }
};
