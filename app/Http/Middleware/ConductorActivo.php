<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
class ConductorActivo
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Schema::hasTable('conductores'),503,'La bandeja de conductores está pendiente de habilitación.');
        if(!$request->user()?->conductor?->estado_cuenta){
            return response()->view('conductores.pendiente',[],403);
        }
        return $next($request);
    }
}
