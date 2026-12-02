<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function shouldRun(): bool
    {
        return Schema::hasColumn('public.conductores', 'unidad_id');
    }

    public function up(): void
    {
        DB::statement('LOCK TABLE public.conductores IN ACCESS EXCLUSIVE MODE');

        if (DB::table('public.conductores')->whereNotNull('unidad_id')->exists()) {
            throw new RuntimeException('Todavía existen unidades históricas en conductores. Conserve esos valores antes de retirar la columna.');
        }

        DB::statement('ALTER TABLE public.conductores DROP COLUMN unidad_id RESTRICT');
    }

    public function down(): void
    {
        throw new RuntimeException('El retiro de la unidad del conductor no se revierte mediante migraciones. La unidad se administra en el vehículo.');
    }
};
