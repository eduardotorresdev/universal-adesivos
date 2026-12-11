<?php

namespace App\Models;

use App\Enums\AgendamentoCampanha;
use App\Enums\AlvoModoCampanha;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campanha extends Model
{
    use SoftDeletes;

    protected $table = 'campanhas';

    protected $fillable = [
        'titulo',
        'corpo',
        'imagem',
        'link_produto',
        'link_promocao',
        'cupom_id',
        'canais',
        'alvo_modo',
        'alvo_segmentos',
        'agendamento_tipo',
        'agendado_para',
        'cadencia',
        'janela_inicio',
        'janela_fim',
        'status',
    ];

    protected $casts = [
        'canais' => 'array',
        'alvo_segmentos' => 'array',
        'alvo_modo' => AlvoModoCampanha::class,
        'agendamento_tipo' => AgendamentoCampanha::class,
        'cupom_id' => 'integer',
        'agendado_para' => 'datetime',
        'janela_inicio' => 'datetime',
        'janela_fim' => 'datetime',
    ];

    public function cupom()
    {
        return $this->belongsTo(Cupom::class, 'cupom_id');
    }
}
