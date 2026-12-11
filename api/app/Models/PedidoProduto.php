<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PedidoProduto extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'title',
        'quantidade',
        'categoria_id',
        'pedido_id',
        'original_id',
        'brinde',
        'brinde_id',
        'recomendacao_id',
        'variacoes',
        'codigo',
    ];

    protected $casts = [
        'brinde' => 'boolean',
        'variacoes' => 'array',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['price', 'variacoes_resumo'];

    /** "2× KS / Azul, 1× ES / Preto" — snapshot legível das variações (#180). */
    public function getVariacoesResumoAttribute(): ?string
    {
        $resumo = \App\Support\Variacoes::resumo($this->variacoes);

        // Quantidade editada no admin depois do pedido: o detalhamento congelado
        // deixa de somar o total — avisa em vez de esconder a divergência.
        if ($resumo !== null && \App\Support\Variacoes::total($this->variacoes) !== (int) $this->quantidade) {
            $resumo .= " (total ajustado para {$this->quantidade})";
        }

        return $resumo;
    }

    public function Pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function Categoria()
    {
        return $this->belongsTo(Categoria::class);
    }

    public function Fotos()
    {
        return $this->morphOne(Foto::class, 'foto');
    }

    public function Quantidades()
    {
        return $this->morphOne(QuantidadeProduto::class, 'produto');
    }

    /**
     * Get the valor.
     */
    protected function price(): Attribute
    {
        $quantidade = $this->Quantidades()->first();

        return Attribute::make(
            get: fn () => round(($quantidade?->price ?? 0) * $this->quantidade, 2),
        );
    }

    protected function humanId(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->original['original_id'] ?? $this->original['id'],
        );
    }
}
