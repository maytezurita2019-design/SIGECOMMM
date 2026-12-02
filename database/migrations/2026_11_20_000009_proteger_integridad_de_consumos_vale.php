<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('LOCK TABLE public.consumos_vale IN ACCESS EXCLUSIVE MODE');

        $restricciones = collect(DB::select(<<<'SQL'
            SELECT conname, contype, convalidated, pg_get_expr(conbin, conrelid) AS expresion,
                   pg_get_constraintdef(oid) AS definicion, confdeltype
            FROM pg_constraint WHERE conrelid = 'public.consumos_vale'::regclass
            SQL));

        foreach (['consumos_litros_positivos' => 'cantidad_litros', 'consumos_precio_positivo' => 'precio_unitario'] as $nombre => $campo) {
            $coincide = fn ($r) => $r->contype === 'c' && $this->normalizar($r->expresion) === $campo.'>0';
            $actual = $restricciones->firstWhere('conname', $nombre);

            if ($actual !== null && !$coincide($actual)) {
                throw new RuntimeException("La restricción $nombre existe con una definición distinta.");
            }

            $actual ??= $restricciones->first($coincide);
            if ($actual === null) {
                DB::statement("ALTER TABLE public.consumos_vale ADD CONSTRAINT $nombre CHECK ($campo > 0)");
            } elseif (!$actual->convalidated) {
                $identificador = $this->identificador($actual->conname);
                DB::statement("ALTER TABLE public.consumos_vale VALIDATE CONSTRAINT $identificador");
            }
        }

        $referencias = $restricciones->filter(fn ($r) => $r->contype === 'f' && in_array(
            $this->normalizar($r->definicion),
            [
                'foreignkeyvale_idreferencesvales_emisionidondeletecascade',
                'foreignkeyvale_idreferencesvales_emisionidondeleterestrict',
            ],
            true
        ));
        if ($referencias->count() !== 1) {
            throw new RuntimeException('Revise la clave foránea de consumos_vale.vale_id antes de cambiar su política de borrado.');
        }

        $referencia = $referencias->first();
        $identificador = $this->identificador($referencia->conname);
        if ($referencia->confdeltype === 'c') {
            DB::statement(<<<SQL
                ALTER TABLE public.consumos_vale
                    DROP CONSTRAINT $identificador RESTRICT,
                    ADD CONSTRAINT $identificador FOREIGN KEY (vale_id) REFERENCES public.vales_emision(id) ON DELETE RESTRICT
                SQL);
        } elseif (!$referencia->convalidated) {
            DB::statement("ALTER TABLE public.consumos_vale VALIDATE CONSTRAINT $identificador");
        }
    }

    private function normalizar(string $definicion): string
    {
        return preg_replace('/[\s()]/', '', str_replace(
            ['::numeric', 'public.', 'not valid'],
            '',
            strtolower($definicion)
        ));
    }

    private function identificador(string $nombre): string
    {
        return '"'.str_replace('"', '""', $nombre).'"';
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión requiere revisar las restricciones que existían antes de proteger los consumos.');
    }
};
