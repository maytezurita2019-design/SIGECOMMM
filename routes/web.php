<?php

use Illuminate\Support\Facades\Route;
use App\Support\ActoresSistema;

use App\Http\Controllers\RolController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PeriodoController;
use App\Http\Controllers\TipoCombustibleController;
use App\Http\Controllers\UnidadController;
use App\Http\Controllers\FuenteFinanciamientoController;
use App\Http\Controllers\OrganismoFinanciadorController;
use App\Http\Controllers\AperturaProgramaticaController;
use App\Http\Controllers\VehiculoController;
use App\Http\Controllers\EstacionServicioController;
use App\Http\Controllers\LoteValeController;
use App\Http\Controllers\ValeCombustibleController;
use App\Http\Controllers\AutenticacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\ParteDiarioController;
use App\Http\Controllers\PrecioCombustibleController;

/*
|--------------------------------------------------------------------------
| Inicio
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| Autenticación
|--------------------------------------------------------------------------
*/

// Login
Route::get('/login', [AutenticacionController::class, 'mostrarLogin'])
    ->name('login');

Route::post('/login', [AutenticacionController::class, 'login'])
    ->name('login.procesar');

// Cerrar sesión
Route::post('/logout', [AutenticacionController::class, 'logout'])
    ->name('logout');

Route::get('policia/consulta-vale/{token}',[\App\Http\Controllers\EntregaPoliciaController::class,'consultaQr'])->where('token','[a-f0-9]{64}')->middleware('throttle:60,1')->name('entregas-policia.consulta-qr');
Route::get('consumo-qr/{token}', [\App\Http\Controllers\ConsumoQrController::class, 'mostrar'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1')->name('consumo-qr.mostrar');
Route::post('consumo-qr/{token}', [\App\Http\Controllers\ConsumoQrController::class, 'enviar'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('consumo-qr.enviar');

// Sin autorregistro público: las cuentas se crean desde usuarios.store,
// protegido por autenticación, usuario activo y rol ADMINISTRADOR.

/*
|--------------------------------------------------------------------------
| Olvidé mi contraseña
|--------------------------------------------------------------------------
*/

Route::get(
    '/olvide-contrasena',
    [AutenticacionController::class, 'mostrarContactoRecuperacion']
)->name('password.request');

/*
|--------------------------------------------------------------------------
| Módulos protegidos
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', \App\Http\Middleware\UsuarioActivo::class])->group(function () {
    Route::get('/mi-perfil', [UsuarioController::class, 'perfil'])->name('perfil.show');
    Route::get('/mi-perfil/editar', [UsuarioController::class, 'editarPerfil'])->middleware('rol:ADMINISTRADOR')->name('perfil.edit');
    Route::put('/mi-perfil', [UsuarioController::class, 'actualizarPerfil'])->middleware('rol:ADMINISTRADOR')->name('perfil.update');

    Route::get('/cambiar-contrasena', [AutenticacionController::class, 'mostrarCambioContrasena'])
        ->name('password.cambio.mostrar');
    Route::put('/cambiar-contrasena', [AutenticacionController::class, 'cambiarContrasena'])
        ->middleware('throttle:10,1')->name('password.cambio.actualizar');

    $consultaGams = 'rol:'.implode(',', ActoresSistema::CONSULTA_GAMS);
    $operacionGams = 'rol:'.implode(',', ActoresSistema::OPERACION_GAMS);
    $cargasGams = 'rol:'.implode(',', ActoresSistema::CARGAS_GAMS);
    $gestionSeries = 'rol:'.implode(',', ActoresSistema::GESTION_SERIES);

    Route::get('notificaciones', [\App\Http\Controllers\NotificacionController::class,'index'])->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO,CONDUCTOR')->name('notificaciones.index');
    Route::post('notificaciones/{id}/leer', [\App\Http\Controllers\NotificacionController::class,'leer'])->whereUuid('id')->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO,CONDUCTOR')->name('notificaciones.leer');
    Route::post('notificaciones/{id}/abrir', [\App\Http\Controllers\NotificacionController::class,'abrir'])->whereUuid('id')->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO,CONDUCTOR')->name('notificaciones.abrir');

    Route::get('mi-conductor', [\App\Http\Controllers\ConductorController::class,'portal'])
        ->middleware(['rol:CONDUCTOR',\App\Http\Middleware\ConductorActivo::class])->name('conductor.inicio');
    Route::middleware(['rol:CONDUCTOR',\App\Http\Middleware\ConductorActivo::class])->group(function(){
        Route::get('mis-solicitudes',[\App\Http\Controllers\SolicitudValeController::class,'index'])->name('conductor.solicitudes');
        Route::post('mis-solicitudes',[\App\Http\Controllers\SolicitudValeController::class,'store'])->name('conductor.solicitar');
        Route::post('mis-cargas/{vale}',[\App\Http\Controllers\CargaConductorController::class,'store'])->name('conductor.cargar');
        Route::get('mis-cargas/{vale}/precio',[\App\Http\Controllers\CargaConductorController::class,'precio'])->name('conductor.cargas.precio');
    });
    Route::get('solicitudes-vales',[\App\Http\Controllers\SolicitudValeController::class,'index'])->middleware($consultaGams)->name('solicitudes-vales.index');
    Route::get('solicitudes-vales/vales/{valeCombustible}', [ValeCombustibleController::class, 'showDesdeSolicitudes'])
        ->middleware($consultaGams)->name('solicitudes-vales.vale');
    Route::patch('solicitudes-vales/{solicitud}',[\App\Http\Controllers\SolicitudValeController::class,'revisar'])->middleware('rol:TECNICO')->name('solicitudes-vales.revisar');
    Route::get('cargas-conductores',[\App\Http\Controllers\CargaConductorController::class,'index'])->middleware($consultaGams)->name('cargas-conductores.index');
    Route::get('cargas-conductores/{vale}/editar',[\App\Http\Controllers\CargaConductorController::class,'edit'])->middleware($operacionGams)->name('cargas-conductores.edit');
    Route::put('cargas-conductores/{vale}',[\App\Http\Controllers\CargaConductorController::class,'update'])->middleware($operacionGams)->name('cargas-conductores.update');
    Route::post('cargas-conductores/{vale}/excepcion', [\App\Http\Controllers\CargaConductorController::class, 'registrarPorExcepcion'])
        ->middleware($operacionGams)->name('cargas-conductores.excepcion');
    Route::get('cargas-conductores/{vale}',[\App\Http\Controllers\CargaConductorController::class,'show'])->middleware($cargasGams)->name('cargas-conductores.show');
    Route::get('cargas-conductores/{vale}/imprimir-comprobante', [\App\Http\Controllers\CargaConductorController::class, 'imprimirComprobante'])
        ->middleware($consultaGams)->name('cargas-conductores.imprimir-comprobante');
    Route::get('cargas-conductores/{vale}/comprobante',[\App\Http\Controllers\CargaConductorController::class,'comprobante'])->middleware($cargasGams)->name('cargas-conductores.comprobante');

    Route::post('vales-combustible/{valeCombustible}/consumo/habilitar', [\App\Http\Controllers\ConsumoQrController::class, 'habilitar'])
        ->middleware(['rol:TECNICO', 'throttle:10,1'])->name('vales-combustible.consumo.habilitar');

    Route::post('vales-combustible/{valeCombustible}/consumo/verificar', [\App\Http\Controllers\RevisionConsumoValeController::class, 'verificar'])
        ->middleware($operacionGams)->name('vales-combustible.consumo.verificar');
    Route::post('vales-combustible/{valeCombustible}/consumo/observar', [\App\Http\Controllers\RevisionConsumoValeController::class, 'observar'])
        ->middleware($operacionGams)->name('vales-combustible.consumo.observar');

    // Partes diarios. TECNICO y DIRECTOR_ADMINISTRATIVO pueden consultar.
    // Solo TECNICO puede registrar y actualizar.
    Route::get('/partes-diarios', [ParteDiarioController::class, 'index'])
        ->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO')->name('partes-diarios.index');
    Route::post('/partes-diarios', [ParteDiarioController::class, 'store'])
        ->middleware('rol:TECNICO')->name('partes-diarios.store');
    Route::put('/partes-diarios/{parteDiario}', [ParteDiarioController::class, 'update'])
        ->middleware('rol:TECNICO')->name('partes-diarios.update');

    /*
    |--------------------------------------------------------------------------
    | Panel principal y consultas API
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('rol:ADMINISTRADOR,TECNICO,DIRECTOR_ADMINISTRATIVO')->name('dashboard');

    Route::prefix('api/v1')->middleware(['rol:TECNICO,DIRECTOR_ADMINISTRATIVO', 'throttle:60,1'])->group(function () {
        Route::get('vehiculos', [\App\Http\Controllers\ConsultaApiController::class, 'vehiculos'])->name('api.consulta.vehiculos');
        Route::get('series', [\App\Http\Controllers\ConsultaApiController::class, 'series'])->name('api.consulta.series');
        Route::get('consumos', [\App\Http\Controllers\ConsultaApiController::class, 'consumos'])->name('api.consulta.consumos');
    });

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    */

    Route::resource('roles', RolController::class)
        ->except(['destroy'])
        ->middleware('rol:ADMINISTRADOR')
        ->parameters(['roles' => 'rol']);

    /*
    |--------------------------------------------------------------------------
    | Usuarios
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/usuarios/{usuario}/restablecer-contrasena',
        [UsuarioController::class, 'mostrarRestablecerContrasena']
    )->middleware('rol:ADMINISTRADOR')->name('usuarios.restablecer-contrasena');

    Route::put(
        '/usuarios/{usuario}/restablecer-contrasena',
        [UsuarioController::class, 'restablecerContrasena']
    )->middleware('rol:ADMINISTRADOR')->name('usuarios.actualizar-contrasena');

    Route::resource('usuarios', UsuarioController::class)
        ->except(['destroy'])
        ->middleware('rol:ADMINISTRADOR')
        ->parameters(['usuarios' => 'usuario']);

    /*
    |--------------------------------------------------------------------------
    | Vehículos y unidades
    |--------------------------------------------------------------------------
    */

    Route::get('vehiculos/{vehiculo}/asignacion', [VehiculoController::class,'asignacion'])->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO')->name('vehiculos.asignacion');
    Route::post('vehiculos/{vehiculo}/asignacion', [VehiculoController::class,'guardarAsignacion'])->middleware('rol:TECNICO')->name('vehiculos.asignacion.guardar');
    Route::resource('conductores', \App\Http\Controllers\ConductorController::class)
        ->except('destroy')
        ->parameters(['conductores' => 'conductor'])
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO');
    Route::post('conductores/{conductor}/vehiculos', [\App\Http\Controllers\ConductorController::class,'autorizar'])
        ->middleware('rol:TECNICO')->name('conductores.autorizar');
    Route::post('conductores/{conductor}/autorizar-acceso', [\App\Http\Controllers\ConductorController::class, 'autorizarAcceso'])
        ->middleware('rol:TECNICO')->name('conductores.autorizar-acceso');
    Route::patch('conductores/{conductor}/vehiculos/{autorizacion}', [\App\Http\Controllers\ConductorController::class,'revocar'])
        ->middleware('rol:TECNICO')->name('conductores.revocar');

    // Vehículos y unidades conservan sus bloques para mantener el orden de registro.
    Route::resource('vehiculos', VehiculoController::class)
        ->only(['create', 'store', 'edit', 'update'])
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->parameters(['vehiculos' => 'vehiculo']);
    Route::resource('vehiculos', VehiculoController::class)
        ->only(['index', 'show'])
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->parameters(['vehiculos' => 'vehiculo']);

    Route::resource('unidades', UnidadController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'rol:TECNICO')
        ->parameters(['unidades' => 'unidad']);

    Route::resource('unidades', UnidadController::class)
        ->only(['index', 'show'])
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->parameters(['unidades' => 'unidad']);

    /*
    |--------------------------------------------------------------------------
    | Gestión de vales
    |--------------------------------------------------------------------------
    */

    Route::get('entregas-policia/{entregaPolicia}/vales/{valeCombustible}',[\App\Http\Controllers\EntregaPoliciaController::class,'vale'])->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO')->name('entregas-policia.vale');
    Route::get('entregas-policia/{entregaPolicia}/imprimir', [\App\Http\Controllers\EntregaPoliciaController::class, 'imprimir'])->middleware('rol:TECNICO,DIRECTOR_ADMINISTRATIVO')->name('entregas-policia.imprimir');
    Route::post('vales-combustible/{valeCombustible}/cerrar-entrega', [\App\Http\Controllers\EntregaPoliciaController::class, 'cerrar'])->middleware('rol:TECNICO')->name('entregas-policia.cerrar');
    Route::resource('entregas-policia', \App\Http\Controllers\EntregaPoliciaController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store'], 'rol:TECNICO')
        ->parameters(['entregas-policia' => 'entregaPolicia']);

    Route::delete('lotes-vales/{loteVale}', [LoteValeController::class, 'destroy'])
        ->middleware('rol:TECNICO')
        ->name('lotes-vales.destroy');

    Route::resource('lotes-vales', LoteValeController::class)
        ->except(['destroy'])
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->parameters(['lotes-vales' => 'loteVale']);

    Route::get('/series-correlativas', [\App\Http\Controllers\SerieCorrelativaController::class, 'index'])
        ->middleware($consultaGams)
        ->name('series-correlativas.index');
    Route::post('/series-correlativas/iniciar-anio', [\App\Http\Controllers\SerieCorrelativaController::class, 'iniciarAnio'])
        ->middleware($gestionSeries)
        ->name('series-correlativas.iniciar-anio');
    Route::post('/series-correlativas/{codigo}/activar', [\App\Http\Controllers\SerieCorrelativaController::class, 'activar'])
        ->where('codigo', 'POL-GAS|GAMS-GAS|GAMS-DIE')
        ->middleware($gestionSeries)
        ->name('series-correlativas.activar');
    Route::post('/series-correlativas/{codigo}', [\App\Http\Controllers\SerieCorrelativaController::class, 'configurar'])
        ->where('codigo', 'POL-GAS|GAMS-GAS|GAMS-DIE')
        ->middleware($gestionSeries)
        ->name('series-correlativas.update');

    Route::get('/vales-combustible/{valeCombustible}/imprimir', [ValeCombustibleController::class, 'imprimir'])->middleware($consultaGams)
        ->name('vales-combustible.imprimir');
    Route::get('/vales-combustible/series/siguiente', [ValeCombustibleController::class, 'previsualizarSerie'])
        ->middleware($operacionGams)
        ->name('vales-combustible.series.siguiente');

    Route::get('vales-combustible/{valeCombustible}/lecturas-policia', [ValeCombustibleController::class, 'lecturasPolicia'])
        ->middleware('rol:TECNICO')->name('vales-combustible.lecturas-policia');
    // Mantener /create antes de la ruta de detalle del vale.
    Route::resource('vales-combustible', ValeCombustibleController::class)
        ->only(['create', 'store', 'edit', 'update'])
        ->middlewareFor(['create', 'store'], $operacionGams)
        ->middlewareFor(['edit', 'update'], 'rol:TECNICO')
        ->parameters(['vales-combustible' => 'valeCombustible']);
    Route::resource('vales-combustible', ValeCombustibleController::class)
        ->only(['index', 'show'])
        ->middlewareFor(['index', 'show'], $consultaGams)
        ->parameters(['vales-combustible' => 'valeCombustible']);
    Route::get('/vales-combustible/{valeCombustible}/completar', [ValeCombustibleController::class, 'completarFormulario'])
        ->middleware($operacionGams)
        ->name('vales-combustible.completar.formulario');
    Route::post('/vales-combustible/{valeCombustible}/completar', [ValeCombustibleController::class, 'completar'])
        ->middleware($operacionGams)
        ->name('vales-combustible.completar');
    Route::post('/vales-combustible/{valeCombustible}/anular', [ValeCombustibleController::class, 'anular'])
        ->middleware($operacionGams)
        ->name('vales-combustible.anular');

    /*
    |--------------------------------------------------------------------------
    | Configuración de combustible
    |--------------------------------------------------------------------------
    */

    Route::resource('periodos', PeriodoController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'rol:TECNICO')
        ->parameters(['periodos' => 'periodo']);

    Route::resource('tipos-combustible', TipoCombustibleController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'rol:TECNICO')
        ->parameters(['tipos-combustible' => 'tipoCombustible']);

    Route::resource('precios-combustible', PrecioCombustibleController::class)
        ->middlewareFor(['index'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['store'], 'rol:TECNICO')
        ->only(['index', 'store'])
        ->parameters(['precios-combustible' => 'precioCombustible']);
    Route::patch(
        'precios-combustible/{precioCombustible}/estado',
        [PrecioCombustibleController::class, 'cambiarEstado']
    )->middleware('rol:TECNICO')->name('precios-combustible.estado');

    Route::resource('estaciones-servicio', EstacionServicioController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->except(['destroy'])
        ->parameters(['estaciones-servicio' => 'estacionServicio']);

    /*
    |--------------------------------------------------------------------------
    | Aperturas y financiamiento
    |--------------------------------------------------------------------------
    */

    Route::resource('aperturas-programaticas', AperturaProgramaticaController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->except(['destroy'])
        ->parameters(['aperturas-programaticas' => 'aperturaProgramatica']);

    Route::resource('fuentes-financiamiento', FuenteFinanciamientoController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->except(['destroy'])
        ->parameters(['fuentes-financiamiento' => 'fuenteFinanciamiento']);

    Route::resource('organismos-financiadores', OrganismoFinanciadorController::class)
        ->middlewareFor(['index', 'show'], 'rol:TECNICO,DIRECTOR_ADMINISTRATIVO')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'rol:TECNICO')
        ->except(['destroy'])
        ->parameters(['organismos-financiadores' => 'organismoFinanciador']);

    // Auditoría
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->middleware('rol:ADMINISTRADOR,DIRECTOR_ADMINISTRATIVO')->name('auditoria.index');

    // Reportes
    Route::middleware($consultaGams)->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/vehiculo-individual/opciones', [ReporteController::class, 'opcionesVehiculoIndividual'])
            ->name('reportes.vehiculo-individual.opciones');

        Route::get('/reportes/consumo/excel', [ReporteController::class, 'consumoExcel'])->name('reportes.consumo.excel');
        Route::get('/reportes/vehiculos/excel', [ReporteController::class, 'vehiculosExcel'])->name('reportes.vehiculos.excel');
        Route::get('/reportes/aperturas/excel', [ReporteController::class, 'aperturasExcel'])->name('reportes.aperturas.excel');

        Route::get('/reportes/consumo', [ReporteController::class, 'consumo'])
            ->name('reportes.consumo');

        Route::get('/reportes/vehiculos', [ReporteController::class, 'porVehiculo'])
            ->name('reportes.vehiculos');

        Route::get('/reportes/aperturas', [ReporteController::class, 'porApertura'])
            ->name('reportes.aperturas');

        Route::get('/reportes/aperturas/pdf', [ReporteController::class, 'aperturasPdf'])
            ->name('reportes.aperturas.pdf');

        Route::get(
            '/reportes/vehiculos/pdf',
            [ReporteController::class, 'vehiculosPdf']
        )->name('reportes.vehiculos.pdf');

        Route::get(
            '/reportes/vehiculo-individual',
            [ReporteController::class, 'vehiculoIndividual']
        )->name('reportes.vehiculo-individual');

        Route::get(
            '/reportes/vehiculo-individual/pdf',
            [ReporteController::class, 'vehiculoIndividualPdf']
        )->name('reportes.vehiculo-individual.pdf');
        Route::get(
            '/reportes/vehiculo-individual/excel',
            [ReporteController::class, 'vehiculoIndividualExcel']
        )->name('reportes.vehiculo-individual.excel');

        Route::get('/reportes/consumo/pdf', [ReporteController::class, 'consumoPdf'])
            ->name('reportes.consumo.pdf');
    });

});
