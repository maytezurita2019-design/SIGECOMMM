<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.conductor_vehiculo (
    id bigserial NOT NULL,
    conductor_id bigint NOT NULL,
    vehiculo_id bigint NOT NULL,
    habitual boolean DEFAULT false NOT NULL,
    desde timestamp(0) without time zone NOT NULL,
    hasta timestamp(0) without time zone,
    autorizado_por bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT conductor_vehiculo_hasta_no_anterior_desde CHECK (((hasta IS NULL) OR (hasta >= desde)))
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.conductor_vehiculo');
    }
};
