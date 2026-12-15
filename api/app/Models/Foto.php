<?php

namespace App\Models;

use App\Models\Traits\FileUrl;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use kornrunner\Blurhash\Blurhash;

class Foto extends Model
{
    use FileUrl, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'hash',
        'path',
        'thumb_path',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = ['produto_id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['url', 'thumb_url'];

    /**
     * Get the url for path.
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getUrl($this->path),
        );
    }

    /**
     * Get the url for thumb path.
     */
    protected function thumbUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->getUrl($this->thumb_path),
        );
    }

    /**
     * Placeholder (JPEG em base64) do blurhash. Decodificar custa ~9 ms por foto e o card da lista mostra uma por
     * foto: o mesmo hash dá sempre a mesma imagem, então decodifica uma vez e guarda no cache.
     */
    protected function hashImage(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->hash ? Cache::rememberForever('blurhash:'.sha1($this->hash), fn () => self::placeholder($this->hash)) : null,
        );
    }

    private static function placeholder(string $blurhash): string
    {
        $width = 60;
        $height = 50;

        $pixels = Blurhash::decode($blurhash, $width, $height);
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                [$r, $g, $b] = $pixels[$y][$x];
                imagesetpixel($image, $x, $y, imagecolorallocate($image, $r, $g, $b));
            }
        }

        ob_start();
        imagejpeg($image);
        $buffer = ob_get_contents();
        ob_end_clean();

        return base64_encode($buffer);
    }

    public function hasRelationship()
    {
        $produto = $this->Produto;
        $pedidoProduto = $this->PedidoProduto;
        $banner = $this->Banner;

        return $produto || $pedidoProduto || $banner !== null;
    }

    public function Produto()
    {
        return $this->morphTo(Produto::class);
    }

    public function PedidoProduto()
    {
        return $this->morphTo(PedidoProduto::class);
    }

    public function Banner()
    {
        return $this->morphTo(Banner::class);
    }
}
