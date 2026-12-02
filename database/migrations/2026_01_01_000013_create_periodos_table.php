<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.periodos (
    id bigserial NOT NULL,
    mes smallint NOT NULL,
    anio smallint NOT NULL,
    fecha_inicio date NOT NULL,
    fecha_fin date NOT NULL,
    estado boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT periodos_fechas_mismo_mes_anio_check CHECK (((mes >= 1) AND (mes <= 12) AND (fecha_fin >= fecha_inicio) AND ((EXTRACT(month FROM fecha_inicio))::smallint = mes) AND ((EXTRACT(year FROM fecha_inicio))::smallint = anio) AND ((EXTRACT(month FROM fecha_fin))::smallint = mes) AND ((EXTRACT(year FROM fecha_fin))::smallint = anio)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.periodos');
    }
};
