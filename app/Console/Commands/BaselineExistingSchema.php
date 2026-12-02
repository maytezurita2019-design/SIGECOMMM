<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BaselineExistingSchema extends Command
{
    protected $signature = 'sigecom:baseline-existing-schema';

    protected $description = 'Registra la estructura existente de SIGECOM como base para las migraciones';

    private const MIGRACIONES_BASE = [
        '2026_01_01_000001_create_aperturas_programaticas_table',
        '2026_01_01_000002_create_auditorias_table',
        '2026_01_01_000003_create_conductor_vehiculo_table',
        '2026_01_01_000004_create_conductores_table',
        '2026_01_01_000005_create_entregas_policia_table',
        '2026_01_01_000006_create_estaciones_servicio_table',
        '2026_01_01_000007_create_fuentes_financiamiento_table',
        '2026_01_01_000008_create_lotes_vales_table',
        '2026_01_01_000009_create_notifications_table',
        '2026_01_01_000010_create_organismos_financiadores_table',
        '2026_01_01_000011_create_partes_diarios_table',
        '2026_01_01_000012_create_password_reset_tokens_table',
        '2026_01_01_000013_create_periodos_table',
        '2026_01_01_000014_create_precios_combustible_table',
        '2026_01_01_000015_create_roles_table',
        '2026_01_01_000016_create_series_correlativas_table',
        '2026_01_01_000017_create_series_vales_table',
        '2026_01_01_000018_create_solicitudes_vales_table',
        '2026_01_01_000019_create_tipos_combustible_table',
        '2026_01_01_000020_create_unidades_table',
        '2026_01_01_000021_create_usuarios_table',
        '2026_01_01_000022_create_vales_combustible_table',
        '2026_01_01_000023_create_vehiculos_table',
        '2026_01_01_999999_add_constraints_indexes_and_triggers',
    ];

    private const TABLAS_BASE = [
        'aperturas_programaticas',
        'auditorias',
        'conductor_vehiculo',
        'conductores',
        'entregas_policia',
        'estaciones_servicio',
        'fuentes_financiamiento',
        'lotes_vales',
        'notifications',
        'organismos_financiadores',
        'partes_diarios',
        'password_reset_tokens',
        'periodos',
        'precios_combustible',
        'roles',
        'series_correlativas',
        'solicitudes_vales',
        'tipos_combustible',
        'unidades',
        'usuarios',
        'vales_emision',
        'consumos_vale',
        'vehiculos',
    ];

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Este comando solo puede usarse con PostgreSQL.');

            return self::FAILURE;
        }

        if (!Schema::hasTable('migrations')) {
            $this->error('No existe el registro de migraciones. No se modificó la base de datos.');

            return self::FAILURE;
        }

        $relacionesFaltantes = array_values(array_filter(
            self::TABLAS_BASE,
            fn (string $tabla): bool => !DB::selectOne(
                'SELECT to_regclass(?) IS NOT NULL AS existe',
                ['public.' . $tabla]
            )->existe
        ));

        if ($relacionesFaltantes !== []) {
            $this->error(
                'El esquema no coincide con una instalación existente completa. '
                . 'No se modificó la base. Faltan: ' . implode(', ', $relacionesFaltantes)
            );

            return self::FAILURE;
        }

        $restricciones = (int) DB::selectOne(
            "SELECT COUNT(*) AS total FROM pg_constraint WHERE connamespace = 'public'::regnamespace"
        )->total;

        if ($restricciones < 25) {
            $this->error(
                'El esquema no contiene suficientes restricciones para reconocer una base SIGECOM existente. '
                . 'No se modificó la base.'
            );

            return self::FAILURE;
        }

        $pendientes = array_values(array_diff(
            self::MIGRACIONES_BASE,
            DB::table('migrations')->whereIn('migration', self::MIGRACIONES_BASE)->pluck('migration')->all()
        ));

        if ($pendientes === []) {
            $this->info('La estructura base ya está registrada; no se hicieron cambios.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($pendientes): void {
            DB::table('migrations')->insert(array_map(
                fn (string $migration): array => [
                    'migration' => $migration,
                    'batch' => -1,
                ],
                $pendientes
            ));
        });

        $this->info('Se registraron ' . count($pendientes) . ' migraciones base como ya aplicadas.');
        $this->line('No se crearon, alteraron ni borraron tablas o datos.');
        $this->line('Ahora puede ejecutar php artisan migrate --force para aplicar las migraciones pendientes.');

        return self::SUCCESS;
    }
}
