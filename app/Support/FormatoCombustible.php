<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class FormatoCombustible
{
    public const EXCEL_LITROS = '#,##0.00" L"';
    public const EXCEL_PRECIO = '"Bs "#,##0.00"/L"';
    public const EXCEL_IMPORTE = '"Bs "#,##0.00';

    public static function litros(int|float|string|null $valor, string $sinDato = '—'): string
    {
        return $valor === null || $valor === '' ? $sinDato : self::decimal($valor).' L';
    }

    public static function precio(int|float|string|null $valor, string $sinDato = '—'): string
    {
        return $valor === null || $valor === '' ? $sinDato : 'Bs '.self::decimal($valor).'/L';
    }

    public static function importe(int|float|string|null $valor, string $sinDato = '—'): string
    {
        return $valor === null || $valor === '' ? $sinDato : 'Bs '.self::decimal($valor);
    }

    public static function paraEntrada(int|float|string|null $valor): string
    {
        return $valor === null || $valor === '' ? '' : (string) BigDecimal::of($valor)->stripTrailingZeros();
    }

    public static function decimal(int|float|string|null $valor, int $decimales = 2): string
    {
        if ($valor === null || $valor === '') {
            return 'No registrado';
        }

        $decimal = BigDecimal::of((string) $valor)->toScale($decimales, RoundingMode::HALF_UP);
        [$entero, $fraccion] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $entero)
            .($fraccion !== '' ? ','.$fraccion : '');
    }
}
