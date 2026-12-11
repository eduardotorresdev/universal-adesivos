<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UsuarioEndereco extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'cep',
        'logradouro',
        'bairro',
        'numero',
        'complemento',
        'cidade_id',
        'usuario_id',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function Cidade()
    {
        return $this->belongsTo(Cidade::class);
    }
}
