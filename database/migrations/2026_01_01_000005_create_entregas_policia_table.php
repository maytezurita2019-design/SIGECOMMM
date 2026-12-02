<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.entregas_policia (
    id bigserial NOT NULL,
    lote_vale_id bigint NOT NULL,
    contrato character varying(150) NOT NULL,
    dependencia character varying(150) NOT NULL,
    recibido_por character varying(150) NOT NULL,
    fecha_entrega date NOT NULL,
    solicitud_token uuid NOT NULL,
    usuario_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    observaciones text
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.entregas_policia');
    }
};
