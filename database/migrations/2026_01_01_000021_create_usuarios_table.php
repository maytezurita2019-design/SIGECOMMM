<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE public.usuarios (
    id bigserial NOT NULL,
    nombre character varying(100),
    apellido character varying(100),
    correo character varying(150) NOT NULL,
    contrasena character varying(255) NOT NULL,
    rol_id bigint NOT NULL,
    estado boolean DEFAULT true NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    telefono character varying(20),
    debe_cambiar_password boolean DEFAULT false NOT NULL,
    version_credenciales bigint DEFAULT '0'::bigint NOT NULL
);
SQL);
    }

    public function down(): void
    {
        if (\App\Support\LegacySchemaBaseline::preserve(__FILE__)) {
            return;
        }

        DB::unprepared('DROP TABLE IF EXISTS public.usuarios');
    }
};
