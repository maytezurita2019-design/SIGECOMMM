<?php

namespace App\Http\Controllers;

use App\Models\AperturaProgramatica;
use App\Models\FuenteFinanciamiento;
use App\Models\OrganismoFinanciador;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AperturaProgramaticaController extends Controller
{
    private const MENSAJE_DUPLICADO = 'Ya existe una apertura programática con el mismo código, fuente de financiamiento y organismo financiador';

    private const INDICE_UNICO = 'aperturas_programaticas_codigo_ff_of_unique';

    public function index()
    {
        $aperturas = AperturaProgramatica::with([
            'fuenteFinanciamiento',
            'organismoFinanciador'
        ])->orderBy('codigo')->get();

        return view('aperturas_programaticas.index', compact('aperturas'));
    }

    public function create()
    {
        $fuentes = FuenteFinanciamiento::where('estado', true)
            ->orderBy('codigo')
            ->get();

        $organismos = OrganismoFinanciador::where('estado', true)
            ->orderBy('codigo')
            ->get();

        return view(
            'aperturas_programaticas.create',
            compact('fuentes', 'organismos')
        );
    }

    public function store(Request $request)
    {
        $this->guardar($request, new AperturaProgramatica());

        return redirect()->route('aperturas-programaticas.index')
            ->with('success', 'Apertura programática registrada correctamente.');
    }

    public function show(AperturaProgramatica $aperturaProgramatica)
    {
        $aperturaProgramatica->load([
            'fuenteFinanciamiento',
            'organismoFinanciador'
        ]);

        return view(
            'aperturas_programaticas.show',
            compact('aperturaProgramatica')
        );
    }

    public function edit(AperturaProgramatica $aperturaProgramatica)
    {
        $fuentes = FuenteFinanciamiento::where('estado', true)->orWhere('id', $aperturaProgramatica->fuente_financiamiento_id)->get();
        $organismos = OrganismoFinanciador::where('estado', true)->orWhere('id', $aperturaProgramatica->organismo_financiador_id)->get();

        return view(
            'aperturas_programaticas.edit',
            compact('aperturaProgramatica', 'fuentes', 'organismos')
        );
    }

    public function update(
        Request $request,
        AperturaProgramatica $aperturaProgramatica
    ) {
        $this->guardar($request, $aperturaProgramatica);

        return redirect()->route('aperturas-programaticas.index')
            ->with('success', 'Apertura programática actualizada correctamente.');
    }

    private function guardar(Request $request, AperturaProgramatica $apertura): void
    {
        $codigo = $request->input('codigo');
        if (is_string($codigo)) {
            $request->merge(['codigo' => strtoupper(preg_replace('/[ \t\r\n\f\x0B]+/', '', $codigo))]);
        }

        $datos = $request->validate([
            'codigo' => 'required|string|max:50',
            'fuente_financiamiento_id' => ['required', 'integer', Rule::exists('fuentes_financiamiento', 'id')->where(fn ($q) => $q->where('estado', true)->when($apertura->exists, fn ($q) => $q->orWhere('id', $apertura->fuente_financiamiento_id)))],
            'organismo_financiador_id' => ['required', 'integer', Rule::exists('organismos_financiadores', 'id')->where(fn ($q) => $q->where('estado', true)->when($apertura->exists, fn ($q) => $q->orWhere('id', $apertura->organismo_financiador_id)))],
            'estado' => 'required|boolean',
        ]);

        $codigoNormalizado = "upper(regexp_replace(codigo COLLATE \"C\", '[[:space:]]+', '', 'g'))";
        if ($apertura->getConnection()->getDriverName() === 'sqlite') {
            $codigoNormalizado = 'codigo';
            foreach ([9, 10, 11, 12, 13, 32] as $espacio) {
                $codigoNormalizado = "replace($codigoNormalizado, char($espacio), '')";
            }
            $codigoNormalizado = "upper($codigoNormalizado)";
        }

        $duplicado = $apertura->newQuery()
            ->whereRaw("$codigoNormalizado = ?", [$datos['codigo']])
            ->where('fuente_financiamiento_id', $datos['fuente_financiamiento_id'])
            ->where('organismo_financiador_id', $datos['organismo_financiador_id'])
            ->when($apertura->exists, fn ($query) => $query->whereKeyNot($apertura->getKey()))
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages(['codigo' => self::MENSAJE_DUPLICADO]);
        }

        try {
            $apertura->fill($datos)->save();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->errorInfo[2] ?? '', '"'.self::INDICE_UNICO.'"')) {
                throw $e;
            }

            throw ValidationException::withMessages(['codigo' => self::MENSAJE_DUPLICADO]);
        }
    }
}
