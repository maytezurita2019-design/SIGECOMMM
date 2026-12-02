<?php
namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class TextoUnicoNormalizado implements ValidationRule
{
    public function __construct(private string $tabla, private string $columna, private ?int $excluirId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) { return; }
        $columna = DB::connection()->getQueryGrammar()->wrap($this->columna);
        $duplicado = DB::table($this->tabla)->whereRaw('LOWER(TRIM(' . $columna . ')) = ?', [mb_strtolower(trim($value))])
            ->when($this->excluirId !== null, fn ($q) => $q->where('id', '<>', $this->excluirId))->exists();
        if ($duplicado) { $fail('Ya existe un registro con este :attribute.'); }
    }
}
