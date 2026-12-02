<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class LegacySchemaBaseline
{
    public static function preserve(string $migrationFile): bool
    {
        $migration = pathinfo($migrationFile, PATHINFO_FILENAME);

        return DB::table('migrations')
            ->where('migration', $migration)
            ->where('batch', -1)
            ->exists();
    }
}
