<?php

namespace App\Http\Controllers;

use App\Models\LoteVale;

use App\Models\NumeracionVale;

use App\Models\Periodo;

use App\Models\ValeCombustible;

use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;

use Illuminate\Validation\ValidationException;

class LoteValeController extends Controller

{

    /*

    |--------------------------------------------------------------------------

    | LISTADO DE LOTES

    |--------------------------------------------------------------------------

    */

    public function index(Request $request)

    {

        $filtros = $request->validate([

            'anio' => ['required_with:mes', 'nullable', 'integer', 'between:1,9999'],

            'mes' => ['nullable', \Illuminate\Validation\Rule::in([...range(1, 12), 'todo'])],

            'periodo_id' => ['nullable', 'integer', 'exists:periodos,id'],

            'estado_lote' => ['nullable', 'in:disponible,entregado'],

            'numero_vale' => [

                'nullable',

                'string',

                'regex:/\A[0-9]{1,6}[ \t]*[-–][ \t]*[0-9]{1,6}\z/u',

            ],

        ], [
            'numero_vale.regex' => 'Ingrese un rango de vales completo, por ejemplo 000001-000020.',
        ]);

        $consulta = LoteVale::with([

            'periodo',

            'serieCorrelativa',

            'usuario',

        ]);

        $periodos = Periodo::orderByDesc('anio')->orderByDesc('mes')->get();
        $mes = $filtros['mes'] ?? '';
        $periodoSolicitado = $periodos->find($filtros['periodo_id'] ?? null);
        $anioSolicitado = ($mes !== '' || $periodoSolicitado !== null) ? ($filtros['anio'] ?? null) : null;
        $anioSeleccionado = (int) ($anioSolicitado ?? $periodoSolicitado?->anio ?? now('America/La_Paz')->year);
        $periodosVisibles = $periodos->where('anio', $anioSeleccionado)->values();
        $mesSeleccionado = $mes !== '' && $mes !== 'todo' ? (int) $mes : null;
        if ($mesSeleccionado !== null) {
            $periodosVisibles = $periodosVisibles->where('mes', $mesSeleccionado)->values();
        }
        $periodoSeleccionado = $periodosVisibles->find($filtros['periodo_id'] ?? null)?->id;

        if ($periodoSeleccionado !== null) {
            $consulta->where('periodo_id', $periodoSeleccionado);
        } else {
            $consulta->whereHas('periodo', fn ($periodo) => $periodo
                ->where('anio', $anioSeleccionado)
                ->when($mesSeleccionado, fn ($periodo) => $periodo->where('mes', $mesSeleccionado)));
        }

        if (($filtros['estado_lote'] ?? null) === 'entregado') {

            $consulta->whereExists(function ($subconsulta) {

                $subconsulta->selectRaw('1')

                    ->from('entregas_policia')

                    ->whereColumn('entregas_policia.lote_vale_id', 'lotes_vales.id');

            });

        } elseif (($filtros['estado_lote'] ?? null) === 'disponible') {

            $consulta->whereNotExists(function ($subconsulta) {

                $subconsulta->selectRaw('1')

                    ->from('entregas_policia')

                    ->whereColumn('entregas_policia.lote_vale_id', 'lotes_vales.id');

            });

        }

        if (!empty($filtros['numero_vale'])) {

            [$inicio, $fin] = preg_split('/[ \t]*[-–][ \t]*/u', $filtros['numero_vale']);
            $numeroInicial = (int) $inicio;
            $numeroFinal = (int) $fin;

            if ($numeroInicial > $numeroFinal) {

                throw ValidationException::withMessages([

                    'numero_vale' => 'El inicio del rango no puede ser mayor que el final.',

                ]);

            }

            $consulta->where('numero_inicial', '<=', $numeroFinal)

                ->where('numero_final', '>=', $numeroInicial);

        }

        $lotes = $consulta

            ->orderByDesc('id')

            ->get();

        $entregasPorLote = collect();

        if ($lotes->isNotEmpty()) {

            $entregasPorLote = DB::table('entregas_policia')

                ->leftJoin(

                    'usuarios',

                    'usuarios.id',

                    '=',

                    'entregas_policia.usuario_id'

                )

                ->whereIn('entregas_policia.lote_vale_id', $lotes->modelKeys())

                ->orderByDesc('entregas_policia.id')

                ->get([

                    'entregas_policia.id',

                    'entregas_policia.lote_vale_id',

                    'usuarios.nombre as usuario_nombre',

                ])

                ->unique('lote_vale_id')

                ->keyBy('lote_vale_id');

        }

        return view(

            'lotes_vales.index',

            compact('lotes', 'periodos', 'periodosVisibles', 'anioSeleccionado', 'periodoSeleccionado', 'entregasPorLote', 'mes')

        );

    }

    /*

    |--------------------------------------------------------------------------

    | FORMULARIO NUEVO LOTE

    |--------------------------------------------------------------------------

    */

    public function create()

    {

        $periodos = Periodo::where('estado', true)

            ->orderByDesc('anio')

            ->orderByDesc('mes')

            ->get();

        $errorSerie = null;

        try {

            // Comprobar que la serie existe y sus contadores están sincronizados.
            $ultimoNumero = NumeracionVale::siguiente((int) now()->year, 'POL-GAS') - 1;

            // El contador persistido es la fuente de verdad para POL-GAS.
            // No buscar huecos desde 000001: la secuencia nunca retrocede.
            $numeroSugerido = $ultimoNumero + 1;
            if ($numeroSugerido > NumeracionVale::limite('POL-GAS', (int) now()->year)) {
                $numeroSugerido = null;
                $errorSerie = 'La numeración POL-GAS alcanzó el límite del relleno configurado.';
            }

            if (NumeracionVale::estado('POL-GAS', (int) now()->year) !== 'ACTIVA') {

                $errorSerie = 'La serie POL-GAS está EN_CONFIGURACION. TECNICO debe activarla antes de registrar lotes.';

            }

        } catch (\RuntimeException $exception) {

            $numeroSugerido = null;

            $ultimoNumero = null;

            $errorSerie = str_contains($exception->getMessage(), 'requiere configuración')

                || str_contains($exception->getMessage(), 'Falta la serie histórica')

                ? 'Las series correlativas del año seleccionado todavía no han sido configuradas. Solicite al TECNICO iniciar el nuevo año.'

                : $exception->getMessage();

        }

        return view(

            'lotes_vales.create',

            compact('periodos', 'ultimoNumero', 'numeroSugerido', 'errorSerie') + [

                'codigoSerie' => 'POL-GAS',

                'anioSerie' => (int) now()->year,

            ]

        );

    }

    /*

    |--------------------------------------------------------------------------

    | GUARDAR / ACTUALIZAR LOTE

    |--------------------------------------------------------------------------

    */

    private function guardar(

    Request $request,

    ?LoteVale $lote = null

): LoteVale {

    $datos = $request->validate([

        'fecha_recepcion' => 'required|date_format:Y-m-d|before_or_equal:today',

        'periodo_id' => 'required|exists:periodos,id',

        'cantidad_vales' => 'required|integer|min:1|max:999999',
            'numero_inicial' => ['prohibited'],
            'numero_final' => ['prohibited'],

    ]);

    $cantidad = (int) $datos['cantidad_vales'];

    if ($lote) {

        // Mantener los números originales durante la edición.

        $numeroInicial = (int) $lote->numero_inicial;

        $numeroFinal = (int) $lote->numero_final;

        if ($cantidad !== ($numeroFinal - $numeroInicial + 1)) {

            throw ValidationException::withMessages([

                'cantidad_vales' =>

                    'No se puede cambiar la cantidad de un lote existente.',

            ]);

        }

        $datos['numero_inicial'] = $numeroInicial;

        $datos['numero_final'] = $numeroFinal;

    }

        /*

        |--------------------------------------------------------------------------

        | TODO LOTE NUEVO SE REGISTRA COMO DISPONIBLE

        |--------------------------------------------------------------------------

        */

        $datos['estado'] = true;

        return DB::transaction(function () use ($datos, $lote,$cantidad) {

            /*

            |--------------------------------------------------------------------------

            | BLOQUEAR PERÍODO

            |--------------------------------------------------------------------------

            */

            $periodo = Periodo::lockForUpdate()

                ->findOrFail($datos['periodo_id']);

            if ($datos['fecha_recepcion'] < $periodo->fecha_inicio->format('Y-m-d')
                || $datos['fecha_recepcion'] > $periodo->fecha_fin->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'fecha_recepcion' => 'La fecha de recepción debe estar dentro del período seleccionado.',
                ]);
            }
            NumeracionVale::bloquearGestion((int) $periodo->anio);

// Validar el período actual al registrar un lote nuevo.

if (!$lote) {

    if (

        (int) $periodo->anio !== (int) now()->year ||

        (int) $periodo->mes !== (int) now()->month

    ) {

        throw ValidationException::withMessages([

            'periodo_id' =>

                'Solo se permite registrar lotes de vales correspondientes al mes y año actuales.',

        ]);

    }

}

            /*

            |--------------------------------------------------------------------------

            | VALIDAR EDICIÓN DEL LOTE

            |--------------------------------------------------------------------------

            */

            if ($lote) {

                $lote = LoteVale::lockForUpdate()

                    ->findOrFail($lote->id);

                if ($lote->serie_correlativa_id) {

                    $serieCorrelativaActual = DB::table('series_correlativas')

                        ->where('id', $lote->serie_correlativa_id)

                        ->first();

                    if (

                        !$serieCorrelativaActual

                        || (int) $serieCorrelativaActual->anio !== (int) $periodo->anio

                    ) {

                        throw ValidationException::withMessages([

                            'periodo_id' => 'No se puede asociar el lote a una gestión distinta de su serie correlativa.',

                        ]);

                    }

                }

                $tieneEntrega = DB::table('entregas_policia')

                    ->where('lote_vale_id', $lote->id)

                    ->exists();

                if (

                    ($lote->valesCombustible()->exists() || $tieneEntrega)

                    && (

                        $datos['periodo_id'] != $lote->periodo_id

                        || $datos['numero_inicial'] != $lote->numero_inicial

                        || $datos['numero_final'] != $lote->numero_final

                    )

                ) {

                    throw ValidationException::withMessages([

                        'numero_inicial' =>

                            'No se puede cambiar el período ni el rango de un lote con vales asociados o entregas registradas.',

                    ]);

                }

            }

            /*

            |--------------------------------------------------------------------------

            | VALIDAR PERÍODO

            |--------------------------------------------------------------------------

            */

            if (

                !$periodo->estado

                && (

                    !$lote

                    || $lote->periodo_id != $periodo->id

                    || $datos['estado']

                )

            ) {

                throw ValidationException::withMessages([

                    'periodo_id' =>

                        'Seleccione un período activo.',

                ]);

            }

            /*

            |--------------------------------------------------------------------------

            | DETERMINAR SERIE DEL LOTE

            |--------------------------------------------------------------------------

            |

            | Si estamos editando, se conserva la serie original del lote.

            | Si estamos creando, se utiliza la serie activa.

            |

            */

            $serieCorrelativa = null;

if (!$lote) {

    try {

        $serieCorrelativa = NumeracionVale::bloquear(

            (int) $periodo->anio,

            'POL-GAS'

        );

    } catch (\RuntimeException $exception) {

        if (

            str_contains($exception->getMessage(), 'no está configurada')

            || str_contains($exception->getMessage(), 'Falta la serie histórica')

            || str_contains($exception->getMessage(), 'EN_CONFIGURACION')

        ) {

            throw ValidationException::withMessages([

                'periodo_id' => 'Las series correlativas del año seleccionado todavía no han sido configuradas. Solicite al TECNICO iniciar el nuevo año.',

            ]);

        }

        throw $exception;

    }

    $numeroInicial = (int) $serieCorrelativa->ultimo_numero + 1;

    $numeroFinal = $numeroInicial + $cantidad - 1;

    if ($numeroFinal > NumeracionVale::limite('POL-GAS', (int) $periodo->anio)) {

        throw ValidationException::withMessages([

            'cantidad_vales' =>

                'El rango supera la capacidad numérica del sistema.',

        ]);

    }

    $datos['numero_inicial'] = $numeroInicial;

    $datos['numero_final'] = $numeroFinal;

} else {

    $serieCorrelativa = DB::table('series_correlativas')

        ->where('id', $lote->serie_correlativa_id)

        ->lockForUpdate()

        ->first();

    if (!$serieCorrelativa) {

        throw ValidationException::withMessages([

            'periodo_id' => 'El lote no tiene una serie correlativa válida.',

        ]);

    }

}

            /*

            |--------------------------------------------------------------------------

            | VALIDAR RANGO DENTRO DE LA MISMA SERIE

            |--------------------------------------------------------------------------

            |

            | El mismo número puede volver a existir en otra serie.

            |

            | Ejemplo:

            |

            | Serie 1 -> 000001

            | Serie 2 -> 000001

            |

            | Pero dentro de una misma serie los rangos no pueden

            | superponerse.

            |

            */

            $solapado = LoteVale::query()

                ->where('serie_correlativa_id', $serieCorrelativa->id)

                ->when(

                    $lote,

                    fn ($q) =>

                        $q->where(

                            'id',

                            '!=',

                            $lote->id

                        )

                )

                ->where(

                    'numero_inicial',

                    '<=',

                    $datos['numero_final']

                )

                ->where(

                    'numero_final',

                    '>=',

                    $datos['numero_inicial']

                )

                ->exists();

            if ($solapado) {

                throw ValidationException::withMessages([

                    'numero_inicial' =>

                        'El rango se superpone con otro lote de la misma serie.',

                ]);

            }

            $numeracionExistente = ValeCombustible::query()

                ->where('serie_correlativa_id', $serieCorrelativa->id)

                ->whereBetween('numero_vale', [

                    $datos['numero_inicial'],

                    $datos['numero_final'],

                ])

                ->when(

                    $lote,

                    fn ($q) => $q->fueraDelLote((int) $lote->id)

                )

                ->exists();

            if ($numeracionExistente) {

                throw ValidationException::withMessages([

                    'numero_inicial' =>

                        'El rango incluye números de vale que ya están registrados en esta serie.',

                ]);

            }

            /*

            |--------------------------------------------------------------------------

            | ACTUALIZAR LOTE

            |--------------------------------------------------------------------------

            */

            if ($lote) {

                $lote->update($datos);

                // Editar datos del lote no reserva nuevos números ni cambia el contador.

                return $lote;

            }

            /*

            |--------------------------------------------------------------------------

            | CREAR NUEVO LOTE

            |--------------------------------------------------------------------------

            */

           $datos['serie_correlativa_id'] = $serieCorrelativa->id;

// Guardar el usuario que creó el lote.

$datos['usuario_id'] = auth()->id();

// Registrar el lote.

$nuevoLote = LoteVale::create($datos);

            NumeracionVale::avanzar(

                $serieCorrelativa,

                (int) $datos['numero_final']

            );

            return $nuevoLote;

        }, 3);

    }

    public function store(Request $request)

    {

        $this->guardar($request);

        return redirect()

            ->route('lotes-vales.index')

            ->with(

                'success',

                'Lote registrado correctamente.'

            );

    }

    /*

    |--------------------------------------------------------------------------

    | VER LOTE

    |--------------------------------------------------------------------------

    */

    public function show(LoteVale $loteVale)

    {

        $loteVale->load([

            'periodo',

            'serieCorrelativa',

        ]);

        $total =

            $loteVale->numero_final

            - $loteVale->numero_inicial

            + 1;

        $cantidadVales = ValeCombustible::delLote((int) $loteVale->id)->count();

        $disponibles =

            $loteVale->disponibles;

        $entregaPolicia = DB::table('entregas_policia')

            ->where(

                'lote_vale_id',

                $loteVale->id

            )

            ->latest('id')

            ->first();

        return view(

            'lotes_vales.show',

            compact(

                'loteVale',

                'total',

                'cantidadVales',

                'disponibles',

                'entregaPolicia'

            )

        );

    }

    /*

    |--------------------------------------------------------------------------

    | EDITAR LOTE

    |--------------------------------------------------------------------------

    */

    public function edit(LoteVale $loteVale)

    {
        if (DB::table('entregas_policia')
    ->where('lote_vale_id', $loteVale->id)
    ->exists()) {
    return redirect()
        ->route('lotes-vales.index')
        ->with('error', 'Este lote ya fue entregado a la Policía y no puede modificarse.');
}

        $periodos = Periodo::where(

            'estado',

            true

        )

            ->orWhere(

                'id',

                $loteVale->periodo_id

            )

            ->orderByDesc('anio')

            ->orderByDesc('mes')

            ->get();

        return view(

            'lotes_vales.edit',

            compact(

                'loteVale',

                'periodos'

            )

        );

    }

    /*

    |--------------------------------------------------------------------------

    | ACTUALIZAR LOTE

    |--------------------------------------------------------------------------

    */

    public function update(

        Request $request,

        LoteVale $loteVale

    ) {

        $this->guardar(

            $request,

            $loteVale

        );

        return redirect()

            ->route(

                'lotes-vales.show',

                $loteVale

            )

            ->with(

                'success',

                'Lote actualizado correctamente.'

            );

    }

    /*

    |--------------------------------------------------------------------------

    | ELIMINAR LOTE

    |--------------------------------------------------------------------------

    */

    public function destroy(LoteVale $loteVale)

{
    NumeracionVale::exigirGestionActual((int) $loteVale->periodo->anio);


    /*

    |--------------------------------------------------------------------------

    | VERIFICAR ENTREGA A POLICÍA

    |--------------------------------------------------------------------------

    */

    $tieneEntregaPolicia = DB::table('entregas_policia')

        ->where('lote_vale_id', $loteVale->id)

        ->exists();

    if ($tieneEntregaPolicia) {

        return redirect()

            ->route('lotes-vales.index')

            ->with(

                'error',

                'No se puede eliminar este lote porque ya fue entregado a la Policía.'

            );

    }

    /*

    |--------------------------------------------------------------------------

    | VERIFICAR VALES RELACIONADOS

    |--------------------------------------------------------------------------

    */

    $tieneVales = $loteVale

        ->valesCombustible()

        ->exists();

    if ($tieneVales) {

        return redirect()

            ->route('lotes-vales.index')

            ->with(

                'error',

                'No se puede eliminar este lote porque ya tiene vales registrados.'

            );

    }

    /*

    |--------------------------------------------------------------------------

    | ELIMINAR LOTE

    |--------------------------------------------------------------------------

    */

    $loteVale->delete();

    return redirect()

        ->route('lotes-vales.index')

        ->with(

            'success',

            'Lote eliminado correctamente.'

        );

}

}
