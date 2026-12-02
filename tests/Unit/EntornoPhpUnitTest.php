<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;

final class EntornoPhpUnitTest extends TestCase
{
    public function test_conexion_predeterminada_usa_sqlite_en_memoria(): void
    {
        $conexion = DB::connection();

        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('sqlite', $conexion->getDriverName());
        $this->assertSame(':memory:', $conexion->getDatabaseName());
        $this->assertSame(1, (int) $conexion->selectOne('select 1 as valor')->valor);
    }

    public function test_postgresql_se_bloquea_antes_de_abrir_la_conexion(): void
    {
        config(['database.connections.postgres_verificacion' => [
            'driver' => 'pgsql',
            'database' => 'combustible_gams',
        ]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('El entorno PHPUnit de SIGECOM bloquea las conexiones PostgreSQL.');

        DB::connection('postgres_verificacion');
    }
}
