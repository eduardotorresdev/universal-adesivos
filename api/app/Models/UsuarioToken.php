<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UsuarioToken extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'status_id',
        'tipo',
        'token',
        'data_validade',
        'usuario_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'data_validade' => 'datetime:Y-m-d H:i:s',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    protected function isValid(): Attribute
    {
        $now = Carbon::now();
        $isValid = $this->status_id === 1 && $this->data_validade->greaterThan($now);

        return Attribute::make(
            get: fn () => $isValid,
        );
    }
}
