<?php

namespace App\Console\Commands;

use App\Models\Foto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;
use kornrunner\Blurhash\Blurhash;

class ProcessImages extends Command
{
    private $namespace = 'fotos';

    private $style = 'fill';

    private $width;

    private $height;

    private $width_thumb = null;

    private $height_thumb = null;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'process:images {--width=} {--height=} {--width_thumb=} {--height_thumb=} {--namespace=} {--style=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process images generating final image, thumb and hash';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->namespace = $this->option('namespace', 'fotos');
        $this->style = $this->option('style', 'fill');
        $this->width = $this->option('width');
        $this->height = $this->option('height');
        $this->width_thumb = $this->option('width_thumb');
        $this->height_thumb = $this->option('height_thumb');

        $path = storage_path('app/public/arquivos');
        $files = File::allFiles($path);

        $bar = $this->output->createProgressBar(count($files));

        $bar->start();

        foreach ($files as $file) {
            $foto = Foto::where('path', $file->getFilename())->first();

            if (! $foto) {
                continue;
            }

            $this->processImage($file, $foto);
            $bar->advance();
        }

        $bar->finish();
    }

    private function processImage($file, $model)
    {
        $canvas = Image::canvas($this->width, $this->height, '#F2F2F2');
        $foto = Image::make($file);

        $this->resize($foto);

        $canvas->insert($foto, 'center')->encode('jpg', 90);

        $fileName = Str::uuid();
        $path = "$this->namespace/$fileName.jpg";

        $model->path = $path;
        Storage::put($path, $canvas);

        if ($this->width_thumb) {
            $this->resizeThumb($canvas)->encode('jpg', 90);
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
        $canvas->resize(60, null, function ($constraint) {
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
