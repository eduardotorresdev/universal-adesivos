<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'link',
        'status_id',
    ];

    public function scopeAtivo($query)
    {
        return $query->where('status_id', 1);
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
