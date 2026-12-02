<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Rol;
use App\Models\Auditoria;
use App\Models\Conductor;
use App\Services\CredencialesUsuario;
use App\Support\ActoresSistema;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    public function index()
    {
        $this->exigirAdministrador();
        $usuarios = Usuario::with(['rol', 'conductor'])
            ->orderBy('nombre')
            ->get();

        return view('usuarios.index', compact('usuarios'));
    }

    public function create()
    {
        $this->exigirAdministrador();
        $roles = Rol::seleccionables();

        $fichasConductor = $this->fichasConductor();

        return view('usuarios.create', compact('roles', 'fichasConductor'));
    }

    public function store(Request $request)
    {
        $this->exigirAdministrador();
        $roles = Rol::seleccionables();
        $rol = $request->validate(['rol_id' => ['required', 'integer', Rule::in($roles->pluck('id')->all())]]);
        $esConductor = $roles->firstWhere('id', $rol['rol_id'])->nombre === 'CONDUCTOR';
        $datos = $request->validate([
            ...$this->reglasFicha($esConductor),
            'correo' => ['required', 'email', 'max:150', new \App\Rules\TextoUnicoNormalizado('usuarios', 'correo')],
            'contrasena' => 'required|string|min:8|confirmed',
            'estado' => $esConductor ? 'exclude' : 'required|boolean',
        ], [
            'telefono.required' => 'El teléfono es obligatorio.',
            'telefono.max' => 'El teléfono no puede tener más de 20 caracteres.',
            'telefono.regex' => 'El teléfono solo puede contener números, espacios, + y -.',
        ]);

        DB::transaction(function () use ($datos, $rol, $esConductor): void {
            $conductorId = \Illuminate\Support\Arr::pull($datos, 'conductor_id');
            $ficha = null;
            if ($esConductor) {
                $ficha = $this->bloquearFicha($conductorId);
                $datos += $this->nombresDeCuenta($ficha) + ['telefono' => null, 'estado' => false];
            }

            $rolDestino = Rol::lockForUpdate()->findOrFail($rol['rol_id']);
            if (!$rolDestino->estado) {
                throw ValidationException::withMessages(['rol_id' => 'Seleccione un rol activo.']);
            }

            $usuario = Usuario::create($datos + $rol);
            $ficha?->update(['usuario_id' => $usuario->id]);
        }, 3);

        return redirect()
            ->route('usuarios.index')
            ->with('success', $esConductor
                ? 'Cuenta vinculada. La activación requiere autorización del Técnico I.'
                : 'Usuario registrado correctamente.');
    }

    public function perfil(Request $request)
    {
        $usuario = $request->user();
        if ($usuario->esConductor() && $usuario->conductor?->estado_cuenta) {
            return redirect()->route('conductor.inicio', ['vista' => 'perfil']);
        }

        return view('usuarios.show', ['usuario' => $usuario, 'esPerfilPropio' => true]);
    }

    public function editarPerfil(Request $request)
    {
        $this->exigirAdministrador();

        return view('usuarios.edit', ['usuario' => $request->user(), 'esPerfilPropio' => true]);
    }

    public function actualizarPerfil(Request $request)
    {
        $this->exigirAdministrador();

        $usuario = $request->user();
        $esConductor = $usuario->esConductor();
        $reglas = [
            'correo' => ['required', 'email', 'max:150', new \App\Rules\TextoUnicoNormalizado('usuarios', 'correo', $usuario->id)],
            'telefono' => ['nullable', 'string', $esConductor ? 'max:8' : 'max:20', $esConductor ? 'regex:/\A[0-9]{8}\z/' : 'regex:/\A(?=.*[0-9])[0-9+\-\s]+\z/'],
        ];
        if (!$esConductor) {
            $reglas['nombre'] = ['required', 'string', 'max:100'];
            $reglas['apellido'] = ['required', 'string', 'max:100'];
        }

        $usuario->update($request->validate($reglas));

        return redirect()->route('perfil.show')->with('success', 'Perfil actualizado correctamente.');
    }

    public function show(Usuario $usuario)
    {
        $this->exigirAdministrador();
        $usuario->load(['rol', 'conductor']);
        $esPerfilPropio = (int) auth()->id() === (int) $usuario->id;

        return view('usuarios.show', compact('usuario', 'esPerfilPropio'));
    }

    public function edit(Usuario $usuario, CredencialesUsuario $credenciales)
    {
        $this->exigirAdministrador();
        $esPerfilPropio = (int) auth()->id() === (int) $usuario->id;
        $roles = $esPerfilPropio ? collect() : Rol::seleccionables();
        if ($usuario->rol && \App\Support\ActoresSistema::normalizarRol($usuario->rol->nombre) !== 'TECNICO'
            && !$roles->contains('id', $usuario->rol_id)) {
            $roles->push($usuario->rol);
        }

        $restablecimientoDisponible = $credenciales->disponible();

        $fichasConductor = $esPerfilPropio ? collect() : $this->fichasConductor($usuario);

        $requiereAutorizacion = $usuario->esConductor() && $usuario->conductor !== null;
        $autorizacionAcceso = $requiereAutorizacion ? $usuario->autorizacionEstadoConductor() : null;

        return view('usuarios.edit', compact('usuario', 'roles', 'restablecimientoDisponible', 'esPerfilPropio',
            'fichasConductor', 'requiereAutorizacion', 'autorizacionAcceso'));
    }

    public function update(Request $request, Usuario $usuario, CredencialesUsuario $credenciales)
{
    $actor = $request->user();
    $this->exigirAdministrador();

    if ((int) $actor->id === (int) $usuario->id) {
        if ($request->has('estado') && !$request->boolean('estado')) {
            throw ValidationException::withMessages(['estado' => 'No puede desactivar su propia cuenta.']);
        }
        return $this->actualizarPerfil($request);
    }

    foreach (['contrasena', 'contrasena_confirmation'] as $campo) {
        $valor = $request->input($campo);
        if (is_string($valor) && trim($valor) === '') {
            $request->merge([$campo => null]);
        }
    }

    $rolesPermitidos = Rol::seleccionables()->pluck('id')->push($usuario->rol_id)->all();
    $rol = $request->validate(['rol_id' => ['required', 'integer', Rule::in($rolesPermitidos)]]);
    $rolElegido = Rol::findOrFail($rol['rol_id']);
    $esConductor = ActoresSistema::normalizarRol($rolElegido->nombre) === 'CONDUCTOR';
    $datos = $request->validate([
        ...$this->reglasFicha($esConductor),

        'correo' => [
            'required',
            'email',
            'max:150',
            new \App\Rules\TextoUnicoNormalizado('usuarios', 'correo', $usuario->id),
        ],

        'estado' => 'required|boolean',

        'contrasena' => [
            'bail', 'nullable', 'required_with:contrasena_confirmation', 'string', 'min:8',
            'regex:/\A[^\x00]{1,72}\z/', 'confirmed',
        ],
        'contrasena_confirmation' => ['nullable', 'string'],
    ], [
        'telefono.required' =>
            'El teléfono es obligatorio.',

        'telefono.max' =>
            'El teléfono no puede tener más de 20 caracteres.',

        'telefono.regex' =>
            'El teléfono solo puede contener números, espacios, + y -.',
        'contrasena.required_with' => 'Ingrese la nueva contraseña.',
        'contrasena.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
        'contrasena.regex' => 'La nueva contraseña no puede superar 72 bytes ni contener caracteres nulos.',
        'contrasena.confirmed' => 'Las contraseñas no coinciden.',

    ]);

    // Editar una cuenta técnica heredada no reasigna silenciosamente su FK de rol.
    $datos += $rol;
    if (\App\Support\ActoresSistema::normalizarRol($usuario->rol?->nombre) === 'TECNICO'
        && \App\Support\ActoresSistema::normalizarRol($rolElegido?->nombre) === 'TECNICO') {
        $datos['rol_id'] = $usuario->rol_id;
    }

    $temporal = \Illuminate\Support\Arr::pull($datos, 'contrasena');
    $conductorId = \Illuminate\Support\Arr::pull($datos, 'conductor_id');
    unset($datos['contrasena_confirmation']);

    DB::transaction(function () use ($usuario, $datos, $request, $credenciales, $actor, $temporal, $esConductor, $conductorId) {
        $cuenta = $this->bloquearCuenta($usuario, $actor);
        $vinculada = $cuenta->esConductor() || $esConductor
            ? $cuenta->conductor()->lockForUpdate()->first()
            : null;
        $ficha = null;
        if ($vinculada && !$esConductor) {
            throw ValidationException::withMessages(['rol_id' => 'Una cuenta vinculada a un conductor debe conservar el rol Conductor.']);
        }
        if ($esConductor) {
            if ($vinculada && (int) $vinculada->id !== (int) $conductorId) {
                throw ValidationException::withMessages(['conductor_id' => 'La cuenta ya está vinculada a otro conductor.']);
            }
            if (!$vinculada && $cuenta->estado !== (bool) $datos['estado']) {
                throw ValidationException::withMessages(['estado' => 'Vincule la cuenta conservando su estado actual y después solicite la autorización.']);
            }
            $ficha = $vinculada ?? $this->bloquearFicha($conductorId);
            $datos += $this->nombresDeCuenta($ficha, $cuenta);
            if (!$vinculada) {
                $datos['telefono'] = null;
            }
        }

        $this->guardarCuenta($cuenta, $datos, $actor, $request->ip());
        if ($ficha && !$vinculada) {
            $ficha->update(['usuario_id' => $cuenta->id]);
        }
        if ($temporal !== null) {
            $credenciales->restablecer($cuenta, $actor, $request->ip(), $temporal);
        }
    },3);

    return redirect()
        ->route('usuarios.index')
        ->with('success', 'Usuario actualizado correctamente.');
}

    private function reglasFicha(bool $esConductor): array
    {
        return $esConductor
            ? ['conductor_id' => ['required', 'integer']]
            : [
                'conductor_id' => 'prohibited',
                'nombre' => 'required|string|max:100',
                'apellido' => 'required|string|max:100',
                'telefono' => ['required', 'string', 'max:20', 'regex:/\A(?=.*[0-9])[0-9+\-\s]+\z/'],
            ];
    }

    private function fichasConductor(?Usuario $cuenta = null): \Illuminate\Support\Collection
    {
        $vinculada = $cuenta?->conductor;
        $fichas = $vinculada
            ? collect([$vinculada])
            : Conductor::whereNull('usuario_id')->orderBy('nombre_completo')->get();

        return $fichas->map(fn (Conductor $ficha) => $this->nombresFicha($ficha, $vinculada ? $cuenta : null) + [
            'id' => $ficha->id,
            'ci' => $ficha->ci,
            'telefono' => $ficha->telefono_contacto,
        ]);
    }

    private function nombresFicha(Conductor $ficha, ?Usuario $cuenta = null): array
    {
        $completo = trim((string) $ficha->nombre_completo);
        if ($completo === '') {
            return ['nombre' => $cuenta?->nombre, 'apellido' => $cuenta?->apellido];
        }

        $partes = preg_split('/\s+/u', $completo);
        $apellido = count($partes) > 1 ? array_pop($partes) : null;

        return ['nombre' => implode(' ', $partes), 'apellido' => $apellido];
    }

    private function nombresDeCuenta(Conductor $ficha, ?Usuario $cuenta = null): array
    {
        $nombres = $this->nombresFicha($ficha, $ficha->usuario_id === null ? null : $cuenta);
        if (!filled($nombres['nombre']) || mb_strlen($nombres['nombre']) > 100 || mb_strlen($nombres['apellido'] ?? '') > 100) {
            throw ValidationException::withMessages(['conductor_id' => 'Revise el nombre en la ficha del conductor. La cuenta admite hasta 100 caracteres por campo.']);
        }

        return $nombres;
    }

    private function bloquearFicha(int $id): Conductor
    {
        $ficha = Conductor::lockForUpdate()->find($id);
        if (!$ficha || $ficha->usuario_id !== null) {
            throw ValidationException::withMessages(['conductor_id' => 'Seleccione un conductor sin cuenta vinculada.']);
        }

        return $ficha;
    }

    private function bloquearCuenta(Usuario $usuario, Usuario $actor): Usuario
    {
        // Serializa las modificaciones de cuentas realizadas por administradores.
        Rol::lockForUpdate()->findOrFail($actor->rol_id);
        abort_unless(ActoresSistema::permite($actor->fresh(['rol']), ['ADMINISTRADOR']), 403);

        return Usuario::lockForUpdate()->findOrFail($usuario->id);
    }

    private function guardarCuenta(Usuario $cuenta, array $datos, Usuario $actor, ?string $ip): void
    {
        $anterior = $cuenta->estado;
        $activo = (bool) $datos['estado'];
        $rolId = (int) $datos['rol_id'];
        $rolDestino = Rol::lockForUpdate()->findOrFail($rolId);

        if (!$rolDestino->estado && $rolId !== (int) $cuenta->rol_id) {
            throw ValidationException::withMessages(['rol_id' => 'Seleccione un rol activo.']);
        }
        if (!$activo && $cuenta->is($actor)) {
            throw ValidationException::withMessages(['estado' => 'No puede desactivar su propia cuenta.']);
        }
        if ($activo && (!$rolDestino->estado || !in_array(ActoresSistema::normalizarRol($rolDestino->nombre), ActoresSistema::ROLES, true))) {
            throw ValidationException::withMessages(['estado' => 'La cuenta requiere un rol institucional activo.']);
        }
        if ($anterior && (int) $cuenta->rol_id === (int) $actor->rol_id
            && (!$activo || $rolId !== (int) $actor->rol_id)
            && !Usuario::where('rol_id', $actor->rol_id)->where('estado', true)->whereKeyNot($cuenta->id)->exists()) {
            throw ValidationException::withMessages(['estado' => 'Debe conservar al menos un administrador activo.']);
        }

        $datos['estado'] = $activo;
        $cambio = $anterior !== $activo;
        if ($cambio && $cuenta->esConductor() && $cuenta->conductor()->exists()
            && ($cuenta->autorizacionEstadoConductor()?->datos_nuevos['estado'] ?? null) !== $activo) {
            throw ValidationException::withMessages(['estado' => 'El cambio requiere autorización del Técnico I desde la ficha del conductor.']);
        }

        $cuenta->fill($datos);
        if ($cambio && !$activo) {
            $cuenta->invalidarSesiones();
        }
        $datosEditados = array_diff_key($cuenta->getDirty(), array_flip(['estado', 'version_credenciales', 'remember_token']));
        if ($cambio && !$datosEditados) {
            $cuenta->saveQuietly();
        } else {
            $cuenta->save();
        }

        if ($cambio) {
            Auditoria::create([
                'usuario_id' => $actor->id,
                'accion' => $activo ? 'ACTIVAR USUARIO' : 'DESACTIVAR USUARIO',
                'tabla' => 'usuarios',
                'registro_id' => $cuenta->id,
                'datos_anteriores' => ['estado' => $anterior],
                'datos_nuevos' => ['estado' => $activo],
                'ip' => $ip,
            ]);
        }
    }

    public function mostrarRestablecerContrasena(Usuario $usuario, CredencialesUsuario $credenciales)
    {
        $this->exigirAdministrador();
        return view(
            'usuarios.restablecer-contrasena',
            ['usuario' => $usuario, 'restablecimientoDisponible' => $credenciales->disponible()]
        );
    }

    public function restablecerContrasena(Request $request, Usuario $usuario, CredencialesUsuario $credenciales)
    {
        $this->exigirAdministrador();
        $temporal = $credenciales->restablecer($usuario, $request->user(), $request->ip());

        return response()->view('usuarios.restablecer-contrasena', compact('usuario', 'temporal'))
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Usuario $usuario)
{
    $this->exigirAdministrador();
    // No permitir que el administrador elimine su propia cuenta.
    if ((int) auth()->id() === (int) $usuario->id) {
        return redirect()
            ->route('usuarios.index')
            ->with(
                'error',
                'No puede eliminar su propia cuenta.'
            );
    }

    // Las fichas de conductor se conservan incluso antes de su primera solicitud.
    if (\Illuminate\Support\Facades\Schema::hasTable('conductores') && $usuario->conductor()->exists()) {
        return redirect()->route('usuarios.index')->with('error','No se puede eliminar una cuenta vinculada a un conductor. Puede desactivar su acceso.');
    }
    // Verificar si el usuario tiene registros históricos.
    $tieneRegistros =
        \App\Models\ValeCombustible::query()
            ->where('usuario_id', $usuario->id)
            ->orWhere('uso_registrado_por', $usuario->id)
            ->exists()

        || DB::table('entregas_policia')
            ->where('usuario_id', $usuario->id)
            ->exists()

        || $usuario->notifications()->exists()

        || DB::table('auditorias')
            ->where('usuario_id', $usuario->id)
            ->exists()

        || DB::table('precios_combustible')->where('usuario_id', $usuario->id)->exists()

        || DB::table('series_correlativas')->where('creado_por', $usuario->id)->exists();

    if ($tieneRegistros) {
        return redirect()
            ->route('usuarios.index')
            ->with(
                'error',
                'No se puede eliminar este usuario porque tiene registros asociados. Puede desactivarlo desde Editar usuario.'
            );
    }

    $nombre = trim(
        $usuario->nombre . ' ' . $usuario->apellido
    );

    $usuario->delete();

    return redirect()
        ->route('usuarios.index')
        ->with(
            'success',
            'El usuario '.$nombre.' fue eliminado correctamente.'
        );
}

    private function exigirAdministrador(): void
    {
        abort_unless(\App\Support\ActoresSistema::permite(auth()->user(), ['ADMINISTRADOR']), 403);
    }
}
