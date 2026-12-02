<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE public.solicitudes_vales
                ADD CONSTRAINT solicitudes_atendidas_con_vale_y_tipo CHECK (
                    (estado = 'ATENDIDA' AND vale_id IS NOT NULL AND tipo_combustible_id IS NOT NULL)
                    OR (estado <> 'ATENDIDA' AND vale_id IS NULL)
                ) NOT VALID;
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.solicitudes_vales
            DROP CONSTRAINT solicitudes_atendidas_con_vale_y_tipo');
    }
};
