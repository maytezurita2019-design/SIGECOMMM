<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.conductores (
    id bigserial NOT NULL,
    usuario_id bigint,
    ci character varying(20) NOT NULL,
    cargo character varying(150) NOT NULL,
    unidad_id bigint,
    estado boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    nombre_completo character varying(200),
    telefono character varying(8)
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.conductores');
    }
};
