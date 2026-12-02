<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.lotes_vales (
    id bigserial NOT NULL,
    numero_inicial bigint NOT NULL,
    numero_final bigint NOT NULL,
    fecha_recepcion date NOT NULL,
    periodo_id bigint NOT NULL,
    estado boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    usuario_id bigint,
    serie_correlativa_id bigint NOT NULL
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.lotes_vales');
    }
};
