<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FotoRequest;
use App\Models\Foto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;
use kornrunner\Blurhash\Blurhash;

class FotosController extends Controller
{
    private $namespace = 'fotos';

    private $style = 'fill';

    private $width;

    private $height;

    private $width_thumb = null;

    private $height_thumb = null;

    public function store(FotoRequest $request)
    {
        $dados = $request->validated();
        $this->width = $dados['width'];
        $this->height = $dados['height'];

        if (isset($dados['style'])) {
            $this->style = $dados['style'];
        }

        if (isset($dados['namespace'])) {
            $this->namespace = $dados['namespace'];
        }

        if (isset($dados['width_thumb'])) {
            $this->width_thumb = $dados['width_thumb'];
            $this->height_thumb = $dados['height_thumb'];
        }

        $canvas = Image::canvas($this->width, $this->height, '#F2F2F2');
        $foto = Image::make($dados['foto']);

        $this->resize($foto);

        $canvas->insert($foto, 'center')->encode('jpg', 100);

        $model = new Foto();

        $fileName = Str::uuid();
        $path = "$this->namespace/$fileName.jpg";

        $model->path = $path;
        Storage::put($path, $canvas);

        if ($this->width_thumb) {
            $this->resizeThumb($canvas)->encode('jpg', 80);
            $thumb_path = "$this->namespace/thumbs/$fileName.jpg";

            $model->thumb_path = $thumb_path;
            Storage::put($thumb_path, $canvas);
        }

        $model->hash = $this->generateHash($canvas);
        $model->save();

        return response()->json([
            'message' => 'Imagem salva com sucesso',
            'id' => $model->id,
            'url' => $model->url,
            'thumb_url' => $model->thumb_url,
            'hash' => $model->hash,
        ]);
    }

    public function destroy($id)
    {
        $foto = Foto::find($id);

        if (! $foto->hasRelationship()) {
            Storage::delete($foto->path);

            if ($foto->thumb_path) {
                Storage::delete($foto->thumb_path);
            }

            $foto->delete();
        }

        return response()->json(['message' => 'Imagem removida com sucesso']);
    }

    private function resize($foto)
    {
        if ($this->style === 'fill') {
            $this->resizeFill($foto);
        } else {
            $this->resizeFit($foto);
        }
    }

    private function resizeFit($foto)
    {
        $foto->resize($this->width, $this->height, function ($constraint) {
            $constraint->aspectRatio();
        });
    }

    private function resizeFill($foto)
    {
        $foto->resize($this->width, null, function ($constraint) {
            $constraint->aspectRatio();
        });

        if ($foto->getHeight() < $this->height) {
            $foto->resize(null, $this->height, function ($constraint) {
                $constraint->aspectRatio();
            });
        }
    }

    private function resizeThumb(\Intervention\Image\Image $canvas)
    {
        $canvas_thumb = Image::make($canvas);

        $canvas_thumb->resize(
            $this->width_thumb,
            $this->height_thumb,
            function ($constraint) {
                $constraint->aspectRatio();
            }
        );

        return $canvas_thumb;
    }

    private function generateHash(\Intervention\Image\Image $foto)
    {
        $canvas = Image::make($foto);
        $canvas->resize(30, null, function ($constraint) {
            $constraint->aspectRatio();
        });

        $width = $canvas->width();
        $height = $canvas->height();

        $pixels = [];
        for ($y = 0; $y < $height; $y++) {
            $row = [];
            for ($x = 0; $x < $width; $x++) {
                $colors = $canvas->pickColor($x, $y);

                $row[] = [$colors[0], $colors[1], $colors[2]];
            }
            $pixels[] = $row;
        }

        $components_x = 4;
        $components_y = 3;

        return Blurhash::encode($pixels, $components_x, $components_y);
    }
}
