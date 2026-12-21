<?php

namespace App\Rules;

use App\Support\Documento;
use Illuminate\Contracts\Validation\Rule;

/** CPF ou CNPJ, pela quantidade de dígitos, com dígito verificador (o app e o site também checam, mas vale o servidor). */
class CpfCnpj implements Rule
{
    public function passes($attribute, $value): bool
    {
        return is_string($value) && Documento::valido($value);
    }

    public function message(): string
    {
        return 'CPF ou CNPJ inválido.';
    }
}
