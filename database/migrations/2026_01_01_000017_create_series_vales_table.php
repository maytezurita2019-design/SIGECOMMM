<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.series_vales (
    id bigserial NOT NULL,
    nombre character varying(100) NOT NULL,
    numero_inicial bigint DEFAULT '1'::bigint NOT NULL,
    ultimo_numero bigint DEFAULT '0'::bigint NOT NULL,
    estado boolean DEFAULT true NOT NULL,
    motivo text,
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

        DB::unprepared('DROP TABLE IF EXISTS public.series_vales');
    }
};
