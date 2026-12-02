<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function shouldRun(): bool
    {
        return in_array(false, $this->columnasObligatorias(), true) || $this->tieneRestriccionAnterior();
    }

    public function up(): void
    {
        DB::statement('LOCK TABLE public.vales_emision IN ACCESS EXCLUSIVE MODE');

        if ($this->tieneRestriccionAnterior()) {
            DB::statement('ALTER TABLE public.vales_emision DROP CONSTRAINT vales_anio_segun_numeracion RESTRICT');
        }

        $columnas = $this->columnasObligatorias();
        if (!$columnas['fecha']) {
            DB::update(<<<'SQL'
                UPDATE public.vales_emision v
                SET fecha = entrega.fecha_entrega
                FROM public.entregas_policia entrega
                WHERE v.entrega_policia_id = entrega.id AND v.fecha IS NULL AND entrega.fecha_entrega IS NOT NULL
                SQL);
            $sinFecha = DB::table('public.vales_emision')->whereNull('fecha')->orderBy('id')->limit(20)->pluck('id');
            if ($sinFecha->isNotEmpty()) {
                throw new RuntimeException('Hay vales sin fecha verificable. Revise estos IDs antes de aplicar la migración: '.$sinFecha->implode(', '));
            }

            DB::statement('ALTER TABLE public.vales_emision ALTER COLUMN fecha SET NOT NULL');
        }

        if (!$columnas['anio']) {
            if (DB::table('public.vales_emision')->whereNull('anio')->exists()) {
                $this->completarAnios();
            }

            DB::statement('ALTER TABLE public.vales_emision ALTER COLUMN anio SET NOT NULL');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('La restricción anterior es incompatible con los años guardados en las emisiones.');
    }

    private function columnasObligatorias(): array
    {
        return array_column(DB::select(<<<'SQL'
            SELECT attname, attnotnull
            FROM pg_attribute
            WHERE attrelid = 'public.vales_emision'::regclass
              AND attname IN ('fecha', 'anio') AND NOT attisdropped
            SQL), 'attnotnull', 'attname');
    }

    private function tieneRestriccionAnterior(): bool
    {
        $restriccion = DB::selectOne(<<<'SQL'
            SELECT pg_get_constraintdef(oid) AS definicion
            FROM pg_constraint
            WHERE conrelid = 'public.vales_emision'::regclass
              AND conname = 'vales_anio_segun_numeracion'
            SQL);

        return preg_replace('/[\s()]/', '', strtolower($restriccion->definicion ?? ''))
            === 'checkserie_correlativa_idisnullandentrega_policia_idisnull=anioisnotnull';
    }

    private function completarAnios(): void
    {
        $trigger = DB::selectOne(<<<'SQL'
            SELECT tgenabled FROM pg_trigger
            WHERE tgrelid = 'public.vales_emision'::regclass AND tgname = 'sigecom_numero_emitido'
            SQL);
        $restaurar = match ($trigger->tgenabled ?? null) {
            'O' => 'ENABLE TRIGGER',
            'R' => 'ENABLE REPLICA TRIGGER',
            'A' => 'ENABLE ALWAYS TRIGGER',
            default => null,
        };

        // El trigger protege la inmutabilidad del año. Solo se suspende durante
        // el relleno de años nulos, bajo el bloqueo y en la misma transacción.
        if ($restaurar !== null) {
            DB::statement('ALTER TABLE public.vales_emision DISABLE TRIGGER sigecom_numero_emitido');
        }

        DB::update(<<<'SQL'
            WITH gestiones AS (
                SELECT v.id, COALESCE(s.anio, p.anio, EXTRACT(YEAR FROM v.fecha)::smallint) AS anio
                FROM public.vales_emision v
                LEFT JOIN public.entregas_policia e ON e.id = v.entrega_policia_id
                LEFT JOIN public.lotes_vales l ON l.id = e.lote_vale_id
                LEFT JOIN public.series_correlativas s ON s.id = COALESCE(v.serie_correlativa_id, l.serie_correlativa_id)
                LEFT JOIN public.periodos p ON p.id = COALESCE(l.periodo_id, v.periodo_id)
                WHERE v.anio IS NULL
            )
            UPDATE public.vales_emision v SET anio = gestiones.anio
            FROM gestiones WHERE v.id = gestiones.id
            SQL);

        if ($restaurar !== null) {
            DB::statement("ALTER TABLE public.vales_emision $restaurar sigecom_numero_emitido");
        }
    }
};
