<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class Categoria extends Model
{
    use SoftDeletes;

    public const GRUPO_TIPO = 'tipo';

    /** Grupos de nós da árvore (ADR 0022); constante, sem tabela. Só `tipo` é categoria de navegação hoje. */
    public const GRUPOS = [self::GRUPO_TIPO, 'moto', 'cilindrada', 'ano', 'cor', 'acabamento', 'tema'];

    /** Todo leitor enxerga só `tipo`; a árvore completa exige `withoutGlobalScope('grupo')`. */
    protected static function booted(): void
    {
        static::addGlobalScope('grupo', fn (Builder $q) => $q->where($q->getModel()->getTable().'.grupo', self::GRUPO_TIPO));
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'title',
        'slug',
        'status_id',
        'parent_id',
        'ordem',
    ];

    protected $casts = ['metadata' => 'array'];

    /** Detalhes internos da árvore: fora do JSON público (o admin lê pelo `categorias/nos`). */
    protected $hidden = ['metadata', 'legado_ref'];

    /** `exists:` vai direto ao banco e ignora o escopo global: validadores de id de categoria usam esta regra. */
    public static function regraExiste(): Exists
    {
        return Rule::exists('categorias', 'id')->where('grupo', self::GRUPO_TIPO);
    }

    public function scopeAtivo($query)
    {
        return $query->where('status_id', 1);
    }

    /**
     * Esconde a categoria cujos produtos ativos são TODOS exclusivos de Segmentos
     * que o Cliente não tem (ADR 0015, #181) — senão ela aparece e abre vazia.
     * Categoria sem nenhum produto ativo continua listada, como sempre foi.
     */
    public function scopeVisivelPara(Builder $query, ?Usuario $cliente): Builder
    {
        return $query->where(function (Builder $q) use ($cliente) {
            $q->whereDoesntHave('Produtos', fn (Builder $p) => $p->ativo())
                ->orWhereHas('Produtos', fn (Builder $p) => $p->ativo()->visivelPara($cliente));
        });
    }

    /**
     * Categorias que a loja/site lista: tudo que já era listado, menos o 1º nível que só
     * agrupa filhas (o "tipo" da barra do app não é destino de navegação do site; ADR 0020).
     */
    public function scopeVitrine(Builder $query): Builder
    {
        // Só filha ativa agrupa: a subcategoria desativada pela migração (ADR 0022) não tira o pai da vitrine.
        return $query->whereDoesntHave('Filhas', fn (Builder $f) => $f->where('status_id', 1));
    }

    /**
     * Ids de `produtos.categoria_id` destas categorias: elas + filhas ativas (o produto mora
     * na filha, ADR 0021). Aceita vários ids porque o slug pode se repetir entre categorias.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $ids
     * @return int[]
     */
    public static function idsComFilhas(\Illuminate\Support\Collection $ids): array
    {
        return self::query()->whereIn('parent_id', $ids)->ativo()->pluck('id')->merge($ids)->all();
    }

    public function Parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function Filhas()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Segmentos donos da categoria inteira (#181): produto que entra nela herda o vínculo. */
    public function Segmentos()
    {
        return $this->belongsToMany(Segmento::class, 'categoria_segmento', 'categoria_id', 'segmento_id')
            ->withTimestamps();
    }

    public function Produtos()
    {
        return $this->hasMany(Produto::class);
    }

    public function Produto()
    {
        return $this->hasOne(Produto::class);
    }

    public function Status()
    {
        return $this->belongsTo(Status::class);
    }

    public function Foto()
    {
        return $this->morphOne(Foto::class, 'foto');
    }
}
