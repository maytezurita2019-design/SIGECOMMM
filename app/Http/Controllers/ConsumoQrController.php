<?php

namespace App\Http\Controllers;

use App\Models\ValeCombustible;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ConsumoQrController extends Controller
{
    private function disponible(): void
    {
        abort_unless(Schema::hasColumn((new ValeCombustible())->tablaEmision(), 'qr_token'), 503, 'La verificación QR todavía no está habilitada.');
    }

    public function mostrar(string $token)
    {
        $this->disponible();
        $vale = ValeCombustible::where('qr_token', $token)->whereNull('entrega_policia_id')->firstOrFail();
        $vale->load(['vehiculo', 'tipoCombustible', 'serieCorrelativa']);
        return response()->view('vales_combustible.verificacion_qr', compact('vale'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function enviar(Request $request, string $token)
    {
        abort(410, 'El QR es exclusivamente de verificación. Registre la carga desde su cuenta de conductor.');
    }

    public function habilitar(Request $request, ValeCombustible $valeCombustible)
    {
        abort(410, 'El envío de consumos por QR fue retirado. Se conserva la verificación del vale.');
    }
}
