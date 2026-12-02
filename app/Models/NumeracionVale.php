<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class NumeracionVale
{
    public static function codigoSerie(?string $codigoSerie = null, ?string $institucion = null, ?string $combustible = null): ?string
    {
        if ($codigoSerie !== null && trim($codigoSerie) !== '') {
            $codigo = strtoupper(trim($codigoSerie));
            return in_array($codigo, ['POL-GAS', 'GAMS-GAS', 'GAMS-DIE'], true) ? $codigo : null;
        }
        $institucion = mb_strtoupper(trim((string) $institucion));
        $combustible = mb_strtoupper(trim((string) $combustible));
        $gasolina = str_contains($combustible, 'GASOLINA');
        $diesel = str_contains($combustible, 'DIESEL') || str_contains($combustible, 'DIÉSEL');
        if (in_array($institucion, ['POLICIA', 'POL'], true)) {
            return $gasolina ? 'POL-GAS' : null;
        }
        return $institucion === 'GAMS' ? ($gasolina ? 'GAMS-GAS' : ($diesel ? 'GAMS-DIE' : null)) : null;
    }

    public static function bloquear(?int $anio = null, ?string $codigoSerie = null, ?string $institucion = null, ?string $combustible = null): object
    {
        $anio ??= (int) now()->year;
        $codigo = static::codigoSerie($codigoSerie, $institucion, $combustible);
        if ($codigo === null) {
            throw new RuntimeException('Serie o combinación institución/combustible no permitida.');
        }
        // El bloqueo dura hasta guardar el vale o reservar el rango del lote.
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('La emisión debe ejecutarse dentro de DB::transaction().');
        }
        static::bloquearGestion($anio);
        $serie = DB::table('series_correlativas')->where('codigo_serie', $codigo)->where('anio', $anio)->lockForUpdate()->first();
        if (!$serie) {
            throw new RuntimeException("La serie {$codigo} para {$anio} no está configurada. Un usuario autorizado debe configurar la numeración.");
        }
        if (($serie->estado ?? 'ACTIVA') !== 'ACTIVA') {
            throw new RuntimeException("La serie {$codigo} de {$anio} está EN_CONFIGURACION y no permite emisión oficial.");
        }
        static::validarLimite($codigo, (int) $serie->ultimo_numero, static::relleno($codigo, $anio));
        if ((int) $serie->ultimo_numero < static::maximoUsado((int) $serie->id)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_vale' => 'El contador es menor que un número emitido o reservado. Revise la integridad antes de continuar.',
            ]);
        }
        return $serie;
    }

    public static function siguiente(?int $anio = null, ?string $codigoSerie = null, ?string $institucion = null, ?string $combustible = null): int
    {
        // Vista previa: no reserva ni modifica números.
        $anio ??= (int) now()->year;
        $codigo = static::codigoSerie($codigoSerie, $institucion, $combustible);
        if ($codigo === null) {
            throw new RuntimeException('Serie no permitida.');
        }
        $serie = DB::table('series_correlativas')->where('codigo_serie', $codigo)->where('anio', $anio)->first();
        if (!$serie) {
            throw new RuntimeException("La serie {$codigo} de {$anio} requiere configuración.");
        }
        $siguiente = (int) $serie->ultimo_numero + 1;
        static::validarLimite($codigo, $siguiente, static::relleno($codigo, $anio));
        return $siguiente;
    }

    public static function estado(string $codigoSerie, int $anio): ?string
    {
        $codigo = static::codigoSerie($codigoSerie);
        if ($codigo === null) {
            throw new RuntimeException('Serie no permitida.');
        }
        $estado = DB::table('series_correlativas')->where('codigo_serie', $codigo)->where('anio', $anio)->value('estado');
        return $estado === null ? null : (string) $estado;
    }

    public static function avanzar(object $serie, int $ultimoNumero): void
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('El avance del correlativo requiere una transacción activa.');
        }
        $codigo = (string) $serie->codigo_serie;
        static::bloquearGestion((int) $serie->anio);
        static::validarLimite($codigo, $ultimoNumero, static::relleno($codigo, (int) $serie->anio));
        $actual = DB::table('series_correlativas')->where('id', $serie->id)
            ->where('codigo_serie', $codigo)->where('anio', (int) $serie->anio)->lockForUpdate()->first();
        if (!$actual) {
            throw new RuntimeException('No existe la serie seleccionada.');
        }
        if (($actual->estado ?? 'ACTIVA') !== 'ACTIVA') {
            throw new RuntimeException('Solo se puede avanzar una serie ACTIVA mediante una operación autorizada.');
        }
        if ($ultimoNumero <= (int) $actual->ultimo_numero) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'numero_vale' => 'El nuevo correlativo debe ser mayor al último utilizado; no puede repetirse ni retroceder.',
            ]);
        }
        DB::table('series_correlativas')->where('id', $actual->id)->update(['ultimo_numero' => $ultimoNumero, 'updated_at' => now()]);
        DB::table('series_correlativas')->where('anio', $actual->anio)->whereNull('bloqueada_en')->update(['bloqueada_en' => now()]);
    }

    public static function bloquearGestion(int $anio): void
    {
        static::exigirGestionActual($anio);
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('La gestión requiere una transacción activa.');
        }
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?), ?)', ['sigecom_series_correlativas_anio', $anio]);
        }
        DB::table('series_correlativas')->where('anio', $anio)->orderBy('codigo_serie')->lockForUpdate()->get();
    }

    public static function exigirGestionActual(int $anio): void
    {
        if ($anio !== (int) now()->year) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'anio' => 'La gestión anterior es solo de consulta. Solo se pueden registrar movimientos en el año actual.',
            ]);
        }
    }

    public static function relleno(string $codigo, int $anio): int
    {
        $app = \Illuminate\Support\Facades\Facade::getFacadeApplication();
        if ($app && $app->bound('db') && \Illuminate\Support\Facades\Schema::hasTable('series_correlativas')) {
            $serie = DB::table('series_correlativas')->where('codigo_serie', $codigo)->where('anio', $anio)->first();
            if (isset($serie->relleno)) {
                return (int) $serie->relleno;
            }
        }
        // Solo para registros anteriores a la configuración anual.
        return $codigo === 'GAMS-DIE' ? 7 : 6;
    }

    public static function limite(string $codigo, int $anio): int
    {
        // El relleno es un ancho mínimo de presentación, no limita el inicio.
        return 999999999999999;
    }

    public static function maximoUsado(int $serieId): int
    {
        $vales = ValeCombustible::query()->where('serie_correlativa_id', $serieId)->max('numero_vale');
        $lotes = \Illuminate\Support\Facades\Schema::hasTable('lotes_vales')
            ? DB::table('lotes_vales')->where('serie_correlativa_id', $serieId)->max('numero_final') : 0;
        return max((int) $vales, (int) $lotes);
    }

    public static function formatear(string $codigoSerie, int $anio, int $numero): string
    {
        $codigoSerie = strtoupper(trim($codigoSerie));
        if ($anio < 2000 || $anio > 9999) {
            throw new RuntimeException('Gestión no válida.');
        }
        $relleno = static::relleno($codigoSerie, $anio);
        static::validarLimite($codigoSerie, $numero, $relleno);
        return sprintf('%s-%d-%s', $codigoSerie, $anio, str_pad((string) $numero, $relleno, '0', STR_PAD_LEFT));
    }

    public static function formatearNumero(string $codigoSerie, int $anio, int $numero): string
    {
        $formateado = static::formatear($codigoSerie, $anio, $numero);
        return substr($formateado, strrpos($formateado, '-') + 1);
    }

    private static function validarLimite(string $codigo, int $numero, ?int $relleno = null): void
    {
        if (!in_array($codigo, ['POL-GAS', 'GAMS-GAS', 'GAMS-DIE'], true)) {
            throw new RuntimeException('Serie correlativa no permitida.');
        }
        $relleno ??= $codigo === 'GAMS-DIE' ? 7 : 6;
        if ($relleno < 1 || $relleno > 15 || $numero < 0 || $numero > 999999999999999) {
            throw new RuntimeException("El correlativo de {$codigo} excede su longitud permitida.");
        }
    }
}
