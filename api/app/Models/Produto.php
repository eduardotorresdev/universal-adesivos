<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produto extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $casts = [
        'variacoes' => 'array',
        'variantes' => 'array',
        'oculto_ios' => 'boolean',
    ];

    protected $fillable = [
        'id',
        'title',
        'description',
        'status_id',
        'categoria_id',
        'variacoes',
        'codigo',
        'variantes',
        'oculto_ios',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * `segmentos_count` (do withCount usado pelo gate de exclusividade) é detalhe
     * interno do accessor `exclusivo` — nunca serializa; o payload público expõe
     * só o booleano `exclusivo` (ADR 0015). Hidden não afeta a leitura via
     * $this->attributes dentro do accessor.
     *
     * `codigo` e `oculto_ios` são internos: só o admin (ProdutosController) os expõe, com makeVisible.
     *
     * @var array
     */
    protected $hidden = ['created_at', 'updated_at', 'deleted_at', 'segmentos_count', 'codigo', 'oculto_ios'];

    protected static function booted()
    {
        // Global de propósito: vale para lista, detalhe, relações, contagens, carrinho e brindes de uma vez.
        static::addGlobalScope('ios', function (Builder $query) {
            if (\App\Support\CatalogoIos::ativo()) {
                $query->where('produtos.oculto_ios', false);
            }
        });
    }

    public function scopeAtivo($query)
    {
        return $query->where('status_id', 1);
    }

    /**
     * Ordenação pública do catálogo (#106): `preco`/`-preco` pelo menor preço entre as embalagens
     * (as variantes não têm preço próprio), sem embalagem por último; `codigo` = id; senão título.
     * Um derived table agrupado (uma leitura de quantidade_produtos), não subquery correlacionada.
     */
    public function scopeOrdenado(Builder $query, ?string $sort): Builder
    {
        if ($sort === 'codigo') {
            return $query->orderBy('produtos.id');
        }
        if (($sort !== 'preco' && $sort !== '-preco') || \App\Support\Preco::oculto()) {
            return $query->orderBy('produtos.title');
        }
        if ($query->getQuery()->columns === null) {
            $query->select('produtos.*');
        }
        $precos = QuantidadeProduto::query()
            ->selectRaw('produto_id, MIN(price) AS preco_min')
            ->where('produto_type', $this->getMorphClass())
            ->groupBy('produto_id');

        return $query->leftJoinSub($precos, 'precos', 'precos.produto_id', '=', 'produtos.id')
            ->orderByRaw('precos.preco_min IS NULL')
            ->orderBy('precos.preco_min', $sort === 'preco' ? 'asc' : 'desc')
            ->orderBy('produtos.title')
            ->orderBy('produtos.id');
    }

    /** Ativo e com categoria ativa (não apagada): o mesmo critério da vitrine. */
    public function scopeVivo($query)
    {
        return $query->where('produtos.status_id', 1)
            ->whereHas('Categoria', fn ($b) => $b->where('status_id', 1));
    }

    /**
     * Gate de segurança central (ADR 0015): produto aberto (sem NENHUM vínculo de
     * Segmento, ativo ou não) é sempre visível; produto exclusivo (com vínculo) só
     * é visível se o Cliente compartilha ≥1 Segmento ATIVO com ele. Visitante
     * ($cliente null) nunca é elegível a exclusivo — só vê os abertos. Um Segmento
     * inativo não concede elegibilidade a ninguém, nem aos próprios membros, mas
     * não torna o produto "aberto" (ele some de todos, não some do gate).
     */
    public function scopeVisivelPara(Builder $query, ?Usuario $cliente): Builder
    {
        $segmentoIds = $cliente
            ? $cliente->segmentos()->where('segmentos.ativo', true)->pluck('segmentos.id')
            : collect();

        return $query->where(function (Builder $q) use ($segmentoIds) {
            $q->whereDoesntHave('Segmentos');

            if ($segmentoIds->isNotEmpty()) {
                $q->orWhereHas('Segmentos', function (Builder $s) use ($segmentoIds) {
                    $s->where('segmentos.ativo', true)->whereIn('segmentos.id', $segmentoIds);
                });
            }
        });
    }

    public function Categoria()
    {
        return $this->belongsTo(Categoria::class);
    }

    public function Fotos()
    {
        return $this->morphMany(Foto::class, 'foto');
    }

    public function Quantidades()
    {
        return $this->morphMany(QuantidadeProduto::class, 'produto');
    }

    public function Quantidade()
    {
        return $this->morphOne(QuantidadeProduto::class, 'produto');
    }

    /** Nós da árvore (qualquer grupo) ligados ao produto, além do tipo principal (ADR 0022). */
    public function Nos()
    {
        return $this->belongsToMany(Categoria::class, 'categoria_produto', 'produto_id', 'categoria_id')
            ->withoutGlobalScope('grupo')->withPivot('origem')->withTimestamps();
    }

    public function Segmentos()
    {
        return $this->belongsToMany(Segmento::class, 'produto_segmento', 'produto_id', 'segmento_id')
            ->withPivot('origem')->withTimestamps();
    }

    public function Status()
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * Sinal de exclusividade p/ o payload (ADR 0015 §4): true quando o produto tem
     * ≥1 vínculo de Segmento, independente de ativo/inativo — reflete a definição
     * de "exclusivo", não a de "elegível" (quem chega a ver o produto já passou
     * pelo gate `visivelPara`). Barato quando `withCount('Segmentos')` foi usado
     * na query (evita N+1); cai para uma query pontual caso contrário.
     */
    protected function exclusivo(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (array_key_exists('segmentos_count', $this->attributes)) {
                    return (int) $this->attributes['segmentos_count'] > 0;
                }

                return $this->relationLoaded('Segmentos')
                    ? $this->Segmentos->isNotEmpty()
                    : $this->Segmentos()->exists();
            },
        );
    }
}
