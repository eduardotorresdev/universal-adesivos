<?php

namespace App\Models;

use App\Support\Preco;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class QuantidadeProduto extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'prev_price',
        'price',
        'quantidade_tipo_id',
        'quantidade',
        'produto_id',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'produto_id',
        'created_at',
        'updated_at',
        'deleted_at',
        'QuantidadeTipo',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['label', 'unidade'];

    /** Preço fora do JSON para quem não vê preço (trava `aprovacao.preco`): cobre todo endpoint que serializa embalagem. */
    public function getHidden()
    {
        return Preco::oculto() ? [...parent::getHidden(), 'price', 'prev_price'] : parent::getHidden();
    }

    public function QuantidadeTipo()
    {
        return $this->belongsTo(QuantidadeTipo::class);
    }

    /**
     * Get the url for path.
     */
    protected function label(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getHumanLabel(),
        );
    }

    /**
     * O que a `quantidade` conta (#156): `par` nos tipos "… com {n} pares", `un` nos demais.
     * Preço por unidade e economia só comparam embalagens da mesma unidade.
     */
    protected function unidade(): Attribute
    {
        return Attribute::make(
            get: fn () => self::unidadeDoTemplate($this->QuantidadeTipo?->template),
        );
    }

    public static function unidadeDoTemplate(?string $template): string
    {
        return preg_match('/\bpar(es)?\b/i', (string) $template) ? 'par' : 'un';
    }

    private function getHumanLabel()
    {
        if ($this->quantidade === 1) {
            return $this->QuantidadeTipo->template;
        }

        return Str::replace('{n}', $this->quantidade, $this->QuantidadeTipo->template_plural);
    }
}
