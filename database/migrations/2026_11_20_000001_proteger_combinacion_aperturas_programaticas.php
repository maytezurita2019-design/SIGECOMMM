<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('LOCK TABLE aperturas_programaticas IN SHARE ROW EXCLUSIVE MODE');

        $duplicados = DB::select(<<<'SQL'
            SELECT upper(regexp_replace(codigo COLLATE "C", '[[:space:]]+', '', 'g')) AS codigo,
                   fuente_financiamiento_id, organismo_financiador_id, array_agg(id ORDER BY id) AS ids
            FROM aperturas_programaticas
            GROUP BY 1, 2, 3
            HAVING count(*) > 1
            ORDER BY 1, 2, 3
            SQL);

        if ($duplicados !== []) {
            throw new RuntimeException('Combinaciones duplicadas en aperturas_programaticas: '.json_encode($duplicados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX aperturas_programaticas_codigo_ff_of_unique
            ON aperturas_programaticas (
                upper(regexp_replace(codigo COLLATE "C", '[[:space:]]+', '', 'g')),
                fuente_financiamiento_id,
                organismo_financiador_id
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX aperturas_programaticas_codigo_ff_of_unique');
    }
};
