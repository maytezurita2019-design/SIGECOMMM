<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE public.vales_emision
                ADD CONSTRAINT vales_apertura_obligatoria_sin_entrega_policial
                    CHECK (entrega_policia_id IS NOT NULL OR apertura_programatica_id IS NOT NULL),
                ALTER COLUMN apertura_programatica_id DROP NOT NULL
            SQL);
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE public.vales_emision IN ACCESS EXCLUSIVE MODE');

        if (DB::table('public.vales_emision')->whereNull('apertura_programatica_id')->exists()) {
            throw new RuntimeException('No se puede restaurar NOT NULL mientras existan vales sin apertura programática.');
        }

        DB::statement(<<<'SQL'
            ALTER TABLE public.vales_emision
                ALTER COLUMN apertura_programatica_id SET NOT NULL,
                DROP CONSTRAINT vales_apertura_obligatoria_sin_entrega_policial RESTRICT
            SQL);
    }
};
