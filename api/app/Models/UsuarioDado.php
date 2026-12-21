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
        'nome_loja',
        'cpf_cnpj',
        'rg_ie',
        'contato',
        'telefone',
        'whatsapp',
        'cidade_id',
        'usuario_id',
    ];

    /** Cidade informada no autocadastro (o endereço completo vem no primeiro pedido). */
    public function Cidade()
    {
        return $this->belongsTo(Cidade::class);
    }
}
