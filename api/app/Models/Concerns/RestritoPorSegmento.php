<?php

namespace App\Models\Concerns;

use App\Enums\PublicoBrinde;
use App\Models\Segmento;
use App\Models\Usuario;

/** Regra com `publico` e `segmento_id` opcional (recomendação #121, brinde #122). */
trait RestritoPorSegmento
{
    public function segmento()
    {
        return $this->belongsTo(Segmento::class);
    }

    /** Público compatível com a identidade; com segmento, só membro de segmento ativo. */
    public function scopeParaUsuario($query, ?Usuario $usuario)
    {
        return $query->whereIn('publico', PublicoBrinde::para($usuario))
            ->where(fn ($w) => $w->whereNull('segmento_id')
                ->when($usuario, fn ($w) => $w->orWhereHas('segmento', fn ($s) => $s->where('ativo', true)
                    ->whereHas('clientes', fn ($c) => $c->where('usuarios.id', $usuario->id)))));
    }
}
