<?php

namespace App\Http\Controllers;

use App\Models\ValeCombustible;
use App\Services\RevisionConsumoVale;
use Illuminate\Http\Request;

class RevisionConsumoValeController extends Controller
{
    public function verificar(Request $request, ValeCombustible $valeCombustible, RevisionConsumoVale $revision)
    {
        try {
            $revision->revisar($valeCombustible->id, $request->user()->id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if($request->expectsJson())throw $e;
            if(!$valeCombustible->tieneReporteCarga())return back(303)->withErrors($e->errors());
            return redirect()->route('cargas-conductores.edit', [
                'vale' => $valeCombustible,
                ...CargaConductorController::contextoConsulta($request),
            ], 303)->withErrors($e->errors());
        }
        return back()->with('success', 'Consumo verificado.');
    }

    public function observar(Request $request, ValeCombustible $valeCombustible, RevisionConsumoVale $revision)
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:1000', 'regex:/\S/u']]);
        $revision->observar($valeCombustible->id, $request->user()->id, $datos['motivo'] ?? null);
        return back()->with('success', 'Consumo observado. Debe corregirse antes de verificarlo.');
    }
}
