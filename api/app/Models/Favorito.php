<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Favorito extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'usuario_id', 'produto_id', 'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function Produto()
    {
        return $this->belongsTo(Produto::class);
    }
}
