<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UsuarioDado extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tipo_pessoa',
        'cpf_cnpj',
        'rg_ie',
        'contato',
        'telefone',
        'whatsapp',
        'usuario_id',
    ];
}
