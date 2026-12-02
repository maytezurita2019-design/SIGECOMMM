<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EntregaPolicia extends Model
{
    protected $table = 'entregas_policia';
    protected $guarded = ['id'];
    protected $casts = ['fecha_entrega' => 'date'];

    public function loteVale() { return $this->belongsTo(LoteVale::class); }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function getCantidadAttribute(): ?int
    {
        $inicio = $this->loteVale?->numero_inicial;
        $fin = $this->loteVale?->numero_final;

        return $inicio === null || $fin === null ? null : (int) $fin - (int) $inicio + 1;
    }

    public function vales() { return $this->hasMany(ValeCombustible::class, 'entrega_policia_id'); }
}
