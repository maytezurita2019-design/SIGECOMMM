<?php

namespace App\Http\Controllers;

use App\Http\Middleware\UsuarioActivo;
use App\Models\Rol;
use App\Models\Usuario;
use App\Rules\TextoUnicoNormalizado;
use App\Support\ActoresSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

class RolController extends Controller
{
    public function index()
    {
        Gate::authorize('administrador');
        $roles = Rol::orderBy('nombre')->get();

        return view('roles.index', compact('roles'));
    }

    public function create()
    {
        Gate::authorize('administrador');

        return view('roles.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('administrador');
        $datos = $this->validar($request);
        $this->exigirNombreDisponible($datos['nombre']);

        DB::transaction(fn () => Rol::create($datos));

        return redirect()->route('roles.index')->with('success', 'Rol registrado correctamente.');
    }

    public function show(Rol $rol)
    {
        Gate::authorize('administrador');
        $nombre = ActoresSistema::normalizarRol($rol->nombre);
        $accesos = [];

        if ($rol->estado && in_array($nombre, ActoresSistema::ROLES, true)) {
            foreach (Route::getRoutes() as $ruta) {
                $middleware = $ruta->gatherMiddleware();
                if (!in_array(UsuarioActivo::class, $middleware, true)) {
                    continue;
                }

                $restricciones = array_filter($middleware, fn ($regla) => str_starts_with($regla, 'rol:'));
                foreach ($restricciones as $regla) {
                    if (!in_array($nombre, explode(',', substr($regla, 4)), true)) {
                        continue 2;
                    }
                }

                $metodos = array_diff($ruta->methods(), ['HEAD']);
                $accesos[] = implode(' / ', $metodos).' /'.$ruta->uri();
            }
        }

        sort($accesos);

        return view('roles.show', compact('rol', 'accesos'));
    }

    public function edit(Rol $rol)
    {
        Gate::authorize('administrador');
        return view('roles.edit', compact('rol'));
    }

    public function update(Request $request, Rol $rol)
    {
        Gate::authorize('administrador');
        $actor = $request->user();

        DB::transaction(function () use ($request, $rol, $actor) {
            Rol::lockForUpdate()->findOrFail($actor->rol_id);
            abort_unless(ActoresSistema::permite($actor->fresh(['rol']), ['ADMINISTRADOR']), 403);
            $actual = Rol::lockForUpdate()->findOrFail($rol->id);
            $datos = $this->validar($request, $actual);

            if ($actual->estado && array_key_exists('estado', $datos) && !(bool) $datos['estado']) {
                if (ActoresSistema::normalizarRol($actual->nombre) === 'ADMINISTRADOR'
                    && !Usuario::where('estado', true)->where('rol_id', '<>', $actual->id)
                        ->whereHas('rol', fn ($rol) => $rol->where('estado', true)
                            ->whereRaw('UPPER(TRIM(nombre)) = ?', ['ADMINISTRADOR']))
                        ->exists()) {
                    throw ValidationException::withMessages(['estado' => 'Debe conservar al menos un administrador activo.']);
                }
                if ($actual->tieneUsuariosActivos()) {
                    throw ValidationException::withMessages(['estado' => 'No se puede desactivar este rol porque tiene usuarios activos.']);
                }
            }

            $actual->fill($datos);
            if ($actual->isDirty()) {
                $actual->save();
            }
        }, 3);

        return redirect()->route('roles.index')->with('success', 'Rol actualizado correctamente.');
    }

    private function validar(Request $request, ?Rol $rol = null): array
    {
        // Las actualizaciones parciales pueden omitir el estado.
        $presencia = $rol ? 'sometimes' : 'required';

        return $request->validate([
            'nombre' => $rol
                ? ['missing']
                : ['required', 'string', 'max:50', new TextoUnicoNormalizado('roles', 'nombre')],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'estado' => [$presencia, 'required', 'boolean'],
            'permisos' => ['missing'],
        ]);
    }

    private function exigirNombreDisponible(string $nombre): void
    {
        if ((new Rol(['nombre' => $nombre]))->nombreProtegido()) {
            throw ValidationException::withMessages(['nombre' => 'Este nombre está reservado para un rol del sistema.']);
        }
    }
}
