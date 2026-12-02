<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\CredencialesUsuario;
use App\Support\ActoresSistema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AutenticacionController extends Controller
{
    public function mostrarContactoRecuperacion()
    {
        $contactoId = config('auth.contacto_recuperacion_usuario_id');
        $administradores = Usuario::query()
            ->where('estado', true)
            ->whereHas('rol', fn (Builder $rol) => $rol
                ->where('estado', true)
                ->whereRaw('UPPER(TRIM(nombre)) = ?', ['ADMINISTRADOR']))
            ->when($contactoId !== null, fn (Builder $usuarios) => $usuarios->whereKey($contactoId))
            ->limit(2)
            ->get(['nombre', 'apellido', 'telefono']);

        $contacto = $administradores->count() === 1 ? $administradores->first() : null;
        $nombre = trim((string) $contacto?->nombre);
        $apellido = trim((string) $contacto?->apellido);
        $telefono = trim((string) $contacto?->telefono);
        $disponible = $nombre !== '' && $apellido !== '' && $telefono !== '';

        return response()
            ->view('auth.olvide-contrasena', [
                'responsable' => $disponible ? "$nombre $apellido" : null,
                'telefono' => $disponible ? $telefono : null,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function mostrarLogin()
    {
        if (Auth::check()) {
            return redirect()->route(ActoresSistema::rutaInicio(Auth::user()));
        }

        return response()->view('auth.login')->header('Cache-Control', 'no-store');
    }

    public function login(Request $request)
    {
        $datos = $request->validate(
            [
                'correo' => ['required', 'email', 'max:150'],
                'contrasena' => ['required', 'string'],
                'recordarme' => ['nullable', 'boolean'],
            ],
            [
                'correo.required' => 'El correo es obligatorio.',
                'correo.email' => 'Ingrese un correo válido.',
                'contrasena.required' => 'La contraseña es obligatoria.',
            ]
        );

        $clave = 'login:' . hash('sha256', Str::lower($datos['correo']) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            throw ValidationException::withMessages(['correo' => 'Demasiados intentos. Vuelve a intentar en ' . RateLimiter::availableIn($clave) . ' segundos.']);
        }
        $autenticado = DB::transaction(fn () => Auth::attemptWhen([
            'correo' => fn ($q) => $q->whereRaw('LOWER(TRIM(correo)) = ?', [mb_strtolower(trim($datos['correo']))])->lockForUpdate(),
            'password' => $datos['contrasena'],
            'estado' => true,
        ], fn (Usuario $usuario) => ActoresSistema::puedeAutenticarse($usuario), $request->boolean('recordarme')));
        if ($autenticado) {
            RateLimiter::clear($clave);
            $request->session()->regenerate();
            $usuario = Auth::user();
            $request->session()->put('version_credenciales', (int) $usuario->version_credenciales);
            $request->session()->forget('url.intended');
            return redirect()->route(ActoresSistema::rutaInicio($usuario));
        }
        RateLimiter::hit($clave, 60);
        $usuario = Usuario::with('rol')
            ->whereRaw('LOWER(TRIM(correo)) = ?', [mb_strtolower(trim($datos['correo']))])
            ->first();

        if (! $usuario || ! ActoresSistema::puedeAutenticarse($usuario)) {
            return back()
                ->withErrors(['correo' => 'Correo incorrecto.'])
                ->onlyInput('correo');
        }

        return back()
            ->withErrors(['contrasena' => 'Contraseña incorrecta.'])
            ->onlyInput('correo');
    }

    public function mostrarCambioContrasena(Request $request)
    {
        $volver = $this->urlPerfil($request->user());

        return response()->view('auth.cambiar-contrasena', compact('volver'))
            ->header('Cache-Control', 'no-store');
    }

    public function cambiarContrasena(Request $request, CredencialesUsuario $credenciales)
    {
        $datos = $request->validate([
            'current_password' => ['required', 'string', 'regex:/\A[^\x00]+\z/'],
            'password' => ['bail', 'required', 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
        ], [
            'password.regex' => 'La nueva contraseña no puede superar 72 bytes ni contener caracteres nulos.',
        ], [
            'current_password' => 'contraseña actual',
            'password' => 'nueva contraseña',
        ]);

        $usuario = $credenciales->completarCambio(
            $request->user(), $datos['current_password'], $datos['password'], $request->ip(),
        );
        $request->session()->regenerate(true);
        $request->session()->put('version_credenciales', $usuario->version_credenciales);
        $request->session()->forget('url.intended');

        return redirect()->to($this->urlPerfil($usuario))->with('password_success', 'Contraseña actualizada.');
    }

    private function urlPerfil(Usuario $usuario): string
    {
        return $usuario->esConductor()
            ? route('conductor.inicio', ['vista' => 'perfil'])
            : route('perfil.show');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
