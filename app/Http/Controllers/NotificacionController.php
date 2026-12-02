<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificacionController extends Controller
{
    public function index(Request $r)
    {
        $bandeja=app(\App\Services\AvisosSistema::class)->bandeja($r->user(), !$r->expectsJson());
        $noLeidas=$bandeja['no_leidas'];
        if ($r->expectsJson()) {
            $avisos=$bandeja['avisos'];
            return response()->json([
                'no_leidas' => $noLeidas,
                'avisos' => $avisos,
                'avisos_sonoros' => $bandeja['avisos_sonoros'],
            ])->header('Cache-Control', 'private,no-store');
        }

        $r->validate(['page'=>'nullable|integer|min:1']);$pagina=(int)$r->input('page',1);
        $notificaciones=new \Illuminate\Pagination\LengthAwarePaginator(array_slice($bandeja['historial'],($pagina-1)*25,25),count($bandeja['historial']),25,$pagina,['path'=>$r->url(),'query'=>$r->query()]);
        return view('notificaciones.index', compact('notificaciones', 'noLeidas'));
    }

    public function leer(Request $r, string $id)
    {
        $n = $r->user()->notifications()->whereKey($id)->firstOrFail();
        abort_unless(app(\App\Services\AvisosSistema::class)->presentar($n,$r->user()),404);
        $n->markAsRead();

        return back()->with('success', 'Notificación marcada como leída.');
    }

    public function abrir(Request $r, string $id)
    {
        $n = $r->user()->notifications()->whereKey($id)->firstOrFail();
        $aviso=app(\App\Services\AvisosSistema::class)->presentar($n,$r->user());
        abort_unless($aviso,404);
        $n->markAsRead();

        return redirect($aviso['destino']);
    }
}
