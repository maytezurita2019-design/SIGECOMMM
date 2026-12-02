<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.organismos_financiadores (
    id bigserial NOT NULL,
    codigo character varying(20) NOT NULL,
    nombre character varying(150) NOT NULL,
    estado boolean DEFAULT true NOT NULL,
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

        DB::unprepared('DROP TABLE IF EXISTS public.organismos_financiadores');
    }
};
