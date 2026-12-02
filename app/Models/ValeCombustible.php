<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Models\NumeracionVale;

class ValeCombustible extends Model
{
    protected $hidden = ['qr_token', 'consumo_clave_hash', 'comprobante_consumo'];
    protected $table = 'vales_proyectados';

    public function tablaEmision(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql' ? 'vales_emision' : $this->getTable();
    }

    public function tablaConsumo(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql' ? 'consumos_vale' : $this->getTable();
    }

    public function newModelQuery()
    {
        $query = parent::newModelQuery();
        if ($this->getConnection()->getDriverName() !== 'pgsql') {
            return $query;
        }

        $lectura = $this->getConnection()->table('vales_emision as emision')
            ->leftJoin('consumos_vale as consumo', 'consumo.vale_id', '=', 'emision.id')
            ->leftJoin('entregas_policia as entrega', 'entrega.id', '=', 'emision.entrega_policia_id')
            ->leftJoin('lotes_vales as lote', 'lote.id', '=', 'entrega.lote_vale_id')
            ->leftJoin('series_correlativas as serie', 'serie.id', '=', $this->getConnection()->raw(
                'CASE WHEN emision.entrega_policia_id IS NULL THEN emision.serie_correlativa_id ELSE lote.serie_correlativa_id END'
            ))
            ->leftJoin('tipos_serie_correlativa as tipo', 'tipo.codigo_serie', '=', 'serie.codigo_serie')
            ->select(array_merge(
                array_map(fn ($campo) => "emision.$campo", ValeEmision::CAMPOS),
                array_map(fn ($campo) => "consumo.$campo", ConsumoVale::CAMPOS),
            ))
            ->addSelect('serie.id as serie_correlativa_id', 'tipo.tipo_combustible_id')
            ->selectRaw('ROUND(consumo.cantidad_litros * consumo.precio_unitario, 2)::numeric(14,2) AS total');

        return $query->fromSub($lectura, $this->getTable());
    }

    public function save(array $options = [])
    {
        return $this->getConnection()->transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return $this->getConnection()->transaction(fn () => parent::delete());
    }

    protected function insertAndSetId(Builder $query, $attributes)
    {
        if ($this->getConnection()->getDriverName() !== 'pgsql') {
            parent::insertAndSetId($query, $attributes);
            return;
        }

        $this->validarCombustibleDeSerie();
        $id = $this->getConnection()->table('vales_emision')->insertGetId($this->atributosEmision($attributes));
        $this->setAttribute($this->getKeyName(), $id);
        $this->guardarConsumo($attributes);
    }

    protected function performUpdate(Builder $query)
    {
        if ($this->getConnection()->getDriverName() !== 'pgsql') {
            return parent::performUpdate($query);
        }
        if ($this->fireModelEvent('updating') === false) {
            return false;
        }
        if ($this->usesTimestamps()) {
            $this->updateTimestamps();
        }

        $cambios = $this->getDirtyForUpdate();
        if ($cambios !== []) {
            $actual = static::buscarParaActualizar($this->getRawOriginal('id'));
            foreach (array_keys($cambios) as $campo) {
                if ($campo !== 'updated_at' && $actual->getRawOriginal($campo) != $this->getRawOriginal($campo)) {
                    throw ValidationException::withMessages(['vale' => 'El vale cambió durante la operación. Actualice la página e intente nuevamente.']);
                }
            }
            if (array_key_exists('id', $cambios)) {
                throw ValidationException::withMessages(['vale' => 'El identificador del vale es inmutable.']);
            }

            if ($this->isDirty(['serie_correlativa_id', 'entrega_policia_id', 'tipo_combustible_id'])) {
                $this->validarCombustibleDeSerie();
            }

            $emision = $this->atributosEmision($cambios);
            if ($emision !== []) {
                $this->getConnection()->table('vales_emision')->where('id', $this->getKey())->update($emision);
            }
            $this->guardarConsumo($cambios);
            $this->syncChanges();
            $this->fireModelEvent('updated', false);
        }

        return true;
    }

    protected function performDeleteOnModel()
    {
        if ($this->getConnection()->getDriverName() !== 'pgsql') {
            parent::performDeleteOnModel();
            return;
        }

        static::buscarParaActualizar($this->getKey());
        $this->getConnection()->table('vales_emision')->where('id', $this->getKey())->delete();
        $this->exists = false;
    }

    private function atributosEmision(array $atributos): array
    {
        $emision = Arr::only($atributos, ValeEmision::CAMPOS);
        if ($this->entrega_policia_id === null) {
            return $emision + Arr::only($atributos, ['serie_correlativa_id']);
        }
        if (array_key_exists('entrega_policia_id', $atributos) || array_key_exists('serie_correlativa_id', $atributos)) {
            $emision['serie_correlativa_id'] = null;
        }

        return $emision;
    }

    private function validarCombustibleDeSerie(): void
    {
        $policial = $this->entrega_policia_id !== null;
        $serie = $policial
            ? $this->getConnection()->table('entregas_policia as entrega')
                ->join('lotes_vales as lote', 'lote.id', '=', 'entrega.lote_vale_id')
                ->where('entrega.id', $this->entrega_policia_id)
                ->value('lote.serie_correlativa_id')
            : $this->serie_correlativa_id;

        $tipo = $this->getConnection()->table('series_correlativas as serie')
            ->join('tipos_serie_correlativa as tipo', 'tipo.codigo_serie', '=', 'serie.codigo_serie')
            ->where('serie.id', $serie)
            ->whereIn('serie.codigo_serie', $policial ? ['POL-GAS'] : ['GAMS-GAS', 'GAMS-DIE'])
            ->value('tipo.tipo_combustible_id');

        if ($tipo === null || ($this->serie_correlativa_id !== null && $this->serie_correlativa_id != $serie)) {
            throw ValidationException::withMessages(['serie_correlativa_id' => 'El vale requiere una serie autorizada para su emisión.']);
        }

        if ($this->tipo_combustible_id !== null && (int) $tipo !== (int) $this->tipo_combustible_id) {
            throw ValidationException::withMessages(['tipo_combustible_id' => 'El combustible no corresponde a la serie correlativa del vale.']);
        }

        $this->setAttribute('serie_correlativa_id', $serie);
        $this->setAttribute('tipo_combustible_id', $tipo);
    }

    private function guardarConsumo(array $cambios): void
    {
        $consumo = Arr::only($cambios, ConsumoVale::CAMPOS);
        if ($consumo === []) {
            return;
        }

        $modelo = (new ConsumoVale())->setConnection($this->getConnectionName());
        $anterior = $modelo->newQuery()->find($this->getKey());
        $datos = $consumo + Arr::only($anterior?->getAttributes() ?? [], ConsumoVale::CAMPOS);
        if (array_filter($datos, fn ($valor) => $valor !== null) === []) {
            if ($anterior !== null) {
                $anterior->delete();
            }
        } else {
            $modelo->newQuery()->upsert([['vale_id' => $this->getKey()] + $datos], ['vale_id'], array_keys($consumo));
        }
    }

    public static function buscarParaActualizar(int $id): self
    {
        $conexion = (new static)->getConnection();

        if ($conexion->getDriverName() !== 'pgsql') {
            return static::lockForUpdate()->findOrFail($id);
        }

        // El bloqueo de la emisión serializa también las escrituras del consumo.
        $emision = $conexion->table('vales_emision')->where('id', $id)->lockForUpdate()->first(['id']);
        if ($emision === null) {
            throw (new ModelNotFoundException)->setModel(static::class, [$id]);
        }

        return static::findOrFail($id);
    }

    protected $fillable = [
        'conductor_nombre',
        'conductor_ci',
        'conductor_cargo',
        'serie_correlativa_id',
        'entrega_policia_id',
        'numero_vale',
        'anio',
        'fecha',
        'lote_vale_id',
        'vehiculo_id',
        'apertura_programatica_id',
        'usuario_id',
        'numero_factura',
        'cantidad_litros',
        'precio_unitario',
        'total',
        'kilometraje',
        'observacion',
        'detalle_asignacion',
        'estacion_servicio_id',
        'lugar_entrega',
        'tipo_combustible_id',
        'periodo_id',
        'estado',
        'motivo_anulacion',
        'fecha_anulacion',
        'uso_registrado_por',
'uso_registrado_en',
    ];

    public function setNumeroValeAttribute($value): void
    {
        $numero = (int) $value;

        if ($numero < 1) {
            throw new \InvalidArgumentException(
                'El número de vale debe ser mayor a cero.'
            );
        }

        $this->attributes['numero_vale'] = $numero;
    }

    public static function generarDatosQr(): array
    {
        return [
            'qr_token' => bin2hex(random_bytes(32)),
            'codigo_verificacion' => 'VC-'.strtoupper(bin2hex(random_bytes(4))),
        ];
    }

    public function getNumeroValeFormateadoAttribute(): string
    {
        $serie = $this->serieCorrelativa?->codigo_serie;
        if ($serie === null) {
            $serie = $this->entrega_policia_id
                ? 'POL-GAS'
                : NumeracionVale::codigoSerie(
                    null,
                    'GAMS',
                    $this->tipoCombustible?->nombre
                );
        }

        $anio = (int) $this->anio;
        if ($serie === null || $anio < 2000 || $anio > 9999) {
            return (string) $this->numero_vale;
        }

        // La relación ya cargada contiene el relleno: evita una consulta adicional por vale.
        $relleno = $this->serieCorrelativa?->relleno ?? NumeracionVale::relleno($serie, $anio);
        return str_pad((string) $this->numero_vale, (int) $relleno, '0', STR_PAD_LEFT);
    }

    public function getNumeroValeCompletoAttribute(): string
    {
        $codigo = $this->serieCorrelativa?->codigo_serie
            ?? NumeracionVale::codigoSerie(null, $this->entrega_policia_id ? 'POL' : 'GAMS', $this->tipoCombustible?->nombre);
        $anio = (int) $this->anio;
        return $codigo && $anio >= 2000 && $anio <= 9999
            ? $codigo.'-'.$anio.'-'.$this->numero_vale_formateado
            : $this->numero_vale_formateado;
    }

    public function getNumeroValeVisibleAttribute(): string
    {
        $oficial = $this->numero_vale_completo;
        if (!preg_match('/^(GAMS-GAS|GAMS-DIE|POL-GAS)-[0-9]{4}-([0-9]+)$/D', $oficial, $partes)) {
            return $oficial;
        }

        $digitos = $partes[1] === 'GAMS-DIE' ? 7 : 6;
        return str_replace('-', '_', $partes[1]).'-'.str_pad((string) $this->numero_vale, $digitos, '0', STR_PAD_LEFT);
    }

    protected $casts = [
        'fecha_carga' => 'date',
        'total_factura' => 'decimal:2',
        'consumo_enviado_en' => 'datetime',
        'consumo_revisado_en' => 'datetime',
        'fecha' => 'date',
        'cantidad_litros' => 'decimal:13',
        'precio_unitario' => 'decimal:4',
        'total' => 'decimal:2',
        'kilometraje' => 'string',
        'fecha_anulacion' => 'datetime',
        'uso_registrado_en' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Auditoría de vales (un registro por operación)
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::updating(function (ValeCombustible $vale): void {
            if($vale->getRawOriginal('entrega_policia_id')&&$vale->getRawOriginal('estado')==='ANULADO') {
                $protegidos=['estado','entrega_policia_id','lote_vale_id','serie_correlativa_id','numero_vale','anio','fecha_anulacion','motivo_anulacion','cantidad_litros','precio_unitario','total','numero_factura','consumo_verificacion'];
                if($vale->isDirty($protegidos))throw \Illuminate\Validation\ValidationException::withMessages(['vale'=>'Un vale policial anulado definitivamente no puede reutilizarse ni cambiar su numeración o consumo.']);
            }
        });
        static::creating(function (ValeCombustible $vale): void {
            if (!$vale->entrega_policia_id && $vale->getConnection()->getSchemaBuilder()->hasColumn($vale->tablaEmision(), 'qr_token')) {
                $vale->forceFill(static::generarDatosQr());
            }
        });
        static::created(function (ValeCombustible $vale): void {
            if (!\Illuminate\Support\Facades\Schema::hasTable('auditorias')) {
                return;
            }

            Auditoria::create([
                'usuario_id' => Auth::id(),
                'accion' => 'EMITIR',
                'tabla' => 'vales_combustible',
                'registro_id' => $vale->getKey(),
                'datos_nuevos' => ['anio' => $vale->anio]
                    + array_diff_key($vale->getAttributes(), array_flip(['qr_token', 'consumo_clave_hash'])),
                'ip' => request()?->ip(),
                'descripcion' => 'Se emitió el vale N.º ' . $vale->numero_vale_formateado,
            ]);
        });

        static::updated(function (ValeCombustible $vale): void {
            if (!\Illuminate\Support\Facades\Schema::hasTable('auditorias')) {
                return;
            }

            $cambios = $vale->getChanges();
            unset($cambios['qr_token'], $cambios['consumo_clave_hash']);
            unset($cambios['updated_at']);
            if (!$cambios) {
                return;
            }

            $anteriores = [];
            foreach (array_keys($cambios) as $campo) {
                $anteriores[$campo] = $vale->getRawOriginal($campo);
            }

            $estado = strtoupper((string) ($cambios['estado'] ?? ''));
            $accion = 'MODIFICAR';
            if ($estado === 'ANULADO') {
                $accion = 'ANULAR';
                if ($vale->consumoInvalidado()) {
                    $anteriores['consumo'] = $vale->only([
                        'consumo_verificacion', 'consumo_reportado_por', 'consumo_enviado_en',
                        'fecha_carga', 'numero_factura', 'cantidad_litros', 'precio_unitario', 'total', 'total_factura',
                    ]);
                    $cambios['consumo_invalidado'] = true;
                }
            } elseif (array_key_exists('uso_registrado_en', $cambios) && $cambios['uso_registrado_en']) {
                $accion = 'REGISTRAR USO';
            } elseif (in_array($estado, ['UTILIZADO', 'COMPLETADO'], true)) {
                $accion = 'REGISTRAR USO';
            }

            Auditoria::create([
                'usuario_id' => Auth::id(),
                'accion' => $accion,
                'tabla' => 'vales_combustible',
                'registro_id' => $vale->getKey(),
                'datos_anteriores' => $anteriores,
                'datos_nuevos' => $cambios,
                'ip' => request()?->ip(),
                'descripcion' => $accion . ' - vale N.º ' . $vale->numero_vale_formateado,
            ]);
        });

        static::deleted(function (ValeCombustible $vale): void {
            if (!\Illuminate\Support\Facades\Schema::hasTable('auditorias')) {
                return;
            }

            Auditoria::create([
                'usuario_id' => Auth::id(),
                'accion' => 'ELIMINAR',
                'tabla' => 'vales_combustible',
                'registro_id' => $vale->getKey(),
                'datos_anteriores' => array_diff_key($vale->getRawOriginal(), array_flip(['qr_token', 'consumo_clave_hash'])),
                'ip' => request()?->ip(),
                'descripcion' => 'Se eliminó el vale N.º ' . $vale->numero_vale_formateado,
            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function loteVale(): BelongsTo
    {
        return $this->belongsTo(LoteVale::class, 'lote_vale_id');
    }

    public function getLoteEfectivoAttribute(): ?LoteVale
    {
        return $this->entrega_policia_id === null
            ? $this->loteVale
            : $this->entregaPolicia?->loteVale;
    }

    public function getPeriodoEfectivoAttribute(): ?Periodo
    {
        return $this->entrega_policia_id === null
            ? $this->periodo
            : $this->lote_efectivo?->periodo;
    }

    public function scopeDelLote(Builder $query, int $loteId): Builder
    {
        return $query->where(fn (Builder $vales) => $vales
            ->where(fn (Builder $directos) => $directos
                ->whereNull('entrega_policia_id')
                ->where('vales_proyectados.lote_vale_id', $loteId))
            ->orWhereHas('entregaPolicia', fn (Builder $entrega) => $entrega
                ->where('entregas_policia.lote_vale_id', $loteId)));
    }

    public function scopeFueraDelLote(Builder $query, int $loteId): Builder
    {
        return $query->where(fn (Builder $vales) => $vales
            ->where(fn (Builder $directos) => $directos
                ->whereNull('entrega_policia_id')
                ->where(fn (Builder $lotes) => $lotes
                    ->whereNull('vales_proyectados.lote_vale_id')
                    ->orWhere('vales_proyectados.lote_vale_id', '!=', $loteId)))
            ->orWhereHas('entregaPolicia', fn (Builder $entrega) => $entrega
                ->where('entregas_policia.lote_vale_id', '!=', $loteId)));
    }

    public function serieCorrelativa(): BelongsTo
    {
        return $this->belongsTo(SerieCorrelativa::class, 'serie_correlativa_id');
    }

    public function getAnioAttribute($anio): ?int
    {
        $anio = $this->serieCorrelativa?->anio ?? $anio;

        return $anio === null ? null : (int) $anio;
    }

    public function scopeDeGestion(Builder $query, int $anio): Builder
    {
        return $query->where(fn (Builder $vales) => $vales
            ->whereHas('serieCorrelativa', fn (Builder $serie) => $serie->where('anio', $anio))
            ->orWhere(fn (Builder $historicos) => $historicos
                ->whereNull('vales_proyectados.serie_correlativa_id')
                ->where('vales_proyectados.anio', $anio)));
    }

    public function entregaPolicia(): BelongsTo
    {
        return $this->belongsTo(EntregaPolicia::class);
    }


    public function solicitudGams() { return $this->hasOne(SolicitudVale::class,'vale_id'); }

    public function scopeMunicipales($query)
    {
        return $query->whereNull('entrega_policia_id')
            ->whereHas('serieCorrelativa', fn ($serie) => $serie->whereIn('codigo_serie', ['GAMS-GAS', 'GAMS-DIE']));
    }

    public function getEstadoFuncionalAttribute(): string
    {
        if (!$this->esMunicipal() || $this->estado !== 'EMITIDO') return $this->estado;
        return match ($this->consumo_verificacion) {
            'PENDIENTE' => 'REPORTADO', 'OBSERVADO' => 'OBSERVADO', default => 'PENDIENTE',
        };
    }

    public function getEstadoVerificacionCargaAttribute(): string
    {
        if ($this->consumoInvalidado()) return 'INVALIDADO';
        if(!$this->consumo_verificacion && !$this->consumo_enviado_en && !$this->cantidad_litros && $this->estado!=='COMPLETADO')return 'SIN REPORTE';
        if($this->consumo_verificacion==='VERIFICADO' && $this->consumo_revisado_por && $this->consumo_revisado_en)return 'VERIFICADO';
        if($this->consumo_verificacion==='OBSERVADO')return 'OBSERVADO';
        return 'PENDIENTE DE VERIFICACIÓN';
    }

    public function cargaPendienteDeVerificacion(): bool
    {
        return in_array($this->estado, ['EMITIDO', 'COMPLETADO'], true)
            && !($this->consumo_verificacion === 'VERIFICADO' && $this->consumo_revisado_por && $this->consumo_revisado_en);
    }

    public function tieneReporteCarga(): bool
    {
        return $this->consumo_reportado_por !== null || $this->consumo_enviado_en !== null
            || $this->consumo_verificacion !== null || $this->cantidad_litros > 0
            || trim((string)$this->numero_factura) !== '' || $this->fecha_carga !== null;
    }

    public function consumoInvalidado(): bool
    {
        return $this->estado === 'ANULADO' && $this->esMunicipal() && $this->tieneReporteCarga();
    }

    public function admiteAnulacionOrdinariaGams(): bool
    {
        return $this->esMunicipal() && $this->estado === 'EMITIDO' && !$this->uso_registrado_en
            && (!$this->tieneReporteCarga() || in_array($this->consumo_verificacion, ['PENDIENTE', 'OBSERVADO'], true));
    }

    public function scopeConReporteCarga($query)
    {
        return $query->where(function($q){
            $q->whereNotNull('consumo_reportado_por')->orWhereNotNull('consumo_enviado_en')
                ->orWhereNotNull('consumo_verificacion')->orWhere('cantidad_litros','>',0)
                ->orWhereRaw("TRIM(COALESCE(numero_factura, '')) <> ''")->orWhereNotNull('fecha_carga');
        });
    }

    public function scopeCargaVerificada($query)
    {
        return $query->where('consumo_verificacion','VERIFICADO')->whereNotNull('consumo_revisado_por')->whereNotNull('consumo_revisado_en');
    }

    public function getEstadoCargaUnificadaAttribute(): string
    {
        if ($this->consumoInvalidado()) return 'INVALIDADO';
        if(!$this->tieneReporteCarga())return 'SIN_REPORTE';
        if($this->consumo_verificacion==='VERIFICADO' && $this->consumo_revisado_por !== null && $this->consumo_revisado_en !== null)return 'VERIFICADO';
        return 'PENDIENTE';
    }

    public function reporteCompletoParaVerificar(): bool
    {
        return $this->tieneReporteCarga() && $this->cargaPendienteDeVerificacion()
            && $this->consumo_verificacion!=='OBSERVADO' && trim((string)$this->numero_factura)!==''
            && $this->fecha_carga && ($this->consumo_enviado_en || $this->estado==='COMPLETADO')
            && $this->cantidad_litros>0 && $this->precio_unitario>0 && $this->total>0;
    }

    public function versionCarga(): string
    {
        return hash('sha256',json_encode($this->only(['estado','consumo_verificacion','numero_factura','fecha_carga','cantidad_litros','precio_unitario','total','total_factura','kilometraje','updated_at']),JSON_THROW_ON_ERROR));
    }

    public function esMunicipal(): bool
    {
        return $this->entrega_policia_id === null
            && in_array($this->serieCorrelativa?->codigo_serie, ['GAMS-GAS', 'GAMS-DIE'], true);
    }

    public function exigirMunicipal(): void
    {
        abort_unless($this->esMunicipal(), 403, 'Este vale no admite operaciones GAMS. Utilice Control de Policía para los vales policiales.');
    }

    public function scopeConConsumo($query, string $ambito = 'todos')
    {
        return $query->where(function ($consumos) use ($ambito) {
            if ($ambito === 'gams') {
                $consumos
                    ->whereNull('entrega_policia_id')
                    ->where('estado', 'COMPLETADO');

                return;
            }

            if ($ambito === 'policia') {
                $consumos
                    ->whereNotNull('entrega_policia_id')
                    ->where('estado', 'UTILIZADO');

                return;
            }

            $consumos
                ->where(function ($gams) {
                    $gams
                        ->whereNull('entrega_policia_id')
                        ->where('estado', 'COMPLETADO');
                })
                ->orWhere(function ($policia) {
                    $policia
                        ->whereNotNull('entrega_policia_id')
                        ->where('estado', 'UTILIZADO');
                });
        });
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class, 'vehiculo_id');
    }

    public function aperturaProgramatica(): BelongsTo
    {
        return $this->belongsTo(
            AperturaProgramatica::class,
            'apertura_programatica_id'
        );
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
    public function usuarioRegistroUso(): BelongsTo
{
    return $this->belongsTo(
        Usuario::class,
        'uso_registrado_por'
    );
}

    public function revisorConsumo(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'consumo_revisado_por');
    }

    public function estacionServicio(): BelongsTo
    {
        return $this->belongsTo(
            EstacionServicio::class,
            'estacion_servicio_id'
        );
    }

    public function tipoCombustible(): BelongsTo
    {
        return $this->belongsTo(
            TipoCombustible::class,
            'tipo_combustible_id'
        );
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(
            Periodo::class,
            'periodo_id'
        );
    }
}
