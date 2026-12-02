<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist;
            ALTER TABLE public.precios_combustible
                ADD CONSTRAINT precios_combustible_vigencias_disjuntas EXCLUDE USING gist (
                    tipo_combustible_id WITH =,
                    daterange(fecha_inicio, fecha_fin, '[]') WITH &&
                );
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.precios_combustible DROP CONSTRAINT precios_combustible_vigencias_disjuntas');
    }
};
