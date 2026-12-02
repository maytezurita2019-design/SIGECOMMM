<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Activación explícita: no reasigna usuarios ni altera roles existentes. */
class ActoresDefinitivosSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (['DIRECTOR_ADMINISTRATIVO' => 'Consulta y supervisión institucional', 'CONDUCTOR' => 'Bandeja personal de solicitudes y cargas GAMS'] as $nombre => $descripcion) {
                $existentes = DB::table('roles')->whereRaw('UPPER(TRIM(nombre)) = ?', [$nombre])->get();
                if ($existentes->count() > 1 || ($existentes->count() === 1 && $existentes->first()->nombre !== $nombre)) {
                    throw new \RuntimeException('Revise la identidad del rol '.$nombre.'. No se renombra ni elimina información.');
                }
                if ($existentes->isEmpty()) {
                    DB::table('roles')->insertOrIgnore(['nombre'=>$nombre,'descripcion'=>$descripcion,'estado'=>true,'created_at'=>now(),'updated_at'=>now()]);
                }
            }
        });
    }
}
