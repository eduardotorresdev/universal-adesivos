<?php

namespace App\Models;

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
    protected $appends = ['label'];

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

    private function getHumanLabel()
    {
        if ($this->quantidade === 1) {
            return $this->QuantidadeTipo->template;
        }

        return Str::replace('{n}', $this->quantidade, $this->QuantidadeTipo->template_plural);
    }
}
