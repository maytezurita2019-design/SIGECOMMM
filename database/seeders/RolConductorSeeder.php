<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Rol;

class RolConductorSeeder extends Seeder
{
    public function run(): void
    {
        Rol::firstOrCreate(['nombre'=>'CONDUCTOR'],['descripcion'=>'Acceso personal a solicitudes y cargas GAMS','estado'=>true]);
    }
}
