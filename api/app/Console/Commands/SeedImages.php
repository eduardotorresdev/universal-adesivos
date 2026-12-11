<?php

namespace App\Console\Commands;

use App\Models\Foto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use kornrunner\Blurhash\Blurhash;
use Throwable;

/**
 * Materialize placeholder images for every Foto in the seeded baseline.
 *
 * The baseline carries real storage-relative paths (e.g. produtos/<uuid>.jpg) but
 * the actual files don't exist in a fresh worktree, so FileUrl::getUrl() returns
 * null. This writes a placeholder to each path so getUrl() resolves to a real
 * /storage URL — no change to the Foto model needed.
 *
 * To avoid hundreds of downloads, it builds only a small pool of variations (once)
 * and reuses them across records by `id % poolSize`. Each foto's blurhash is set
 * from its assigned variation so the blur preview matches.
 *
 * Variations are generated LOCALLY by default (a solid color via GD/Intervention,
 * no network) so the setup never hangs on an external host. Pass --remote to fetch
 * photographic placeholders from picsum.photos instead.
 *
 * Idempotent (skips files already on disk) and fault-tolerant (a variation that
 * fails is skipped; those fotos just degrade to null, like today).
 */
class SeedImages extends Command
{
    protected $signature = 'seed:images
        {--pool=10 : Number of distinct placeholder variations to build and reuse}
        {--remote : Fetch photos from picsum.photos instead of generating locally}
        {--width=800 : Placeholder width}
        {--height=600 : Placeholder height}
        {--thumb-width=300 : Thumb width}
        {--thumb-height=225 : Thumb height}';

    protected $description = 'Fetch a small pool of placeholder images and reuse them across seeded fotos';

    /** Lazy cache of variations: idx => ['main' => jpgBytes, 'thumb' => jpgBytes, 'hash' => string]. */
    private array $variations = [];

    public function handle(): int
    {
        $fotos = Foto::all();
        if ($fotos->isEmpty()) {
            $this->info('Nenhuma foto para popular.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($fotos->count());
        $bar->start();

        $filled = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($fotos as $foto) {
            try {
                $changed = $this->fillForFoto($foto);
                $changed ? $filled++ : $skipped++;
            } catch (Throwable $e) {
                $failed++;
                $this->newLine();
                $this->warn("Foto #{$foto->id}: {$e->getMessage()}");
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $downloaded = count($this->variations);
        $this->info("Imagens: {$filled} preenchidas, {$skipped} já existiam, {$failed} falharam ({$downloaded} variações baixadas).");

        return self::SUCCESS;
    }

    /** Returns true if any file was written for this foto. */
    private function fillForFoto(Foto $foto): bool
    {
        $poolSize = max(1, (int) $this->option('pool'));
        $needsMain = $foto->path && ! Storage::exists($foto->path);
        $needsThumb = $foto->thumb_path && ! Storage::exists($foto->thumb_path);

        if (! $needsMain && ! $needsThumb) {
            return false;
        }

        $variation = $this->variation($foto->id % $poolSize);

        if ($needsMain) {
            Storage::put($foto->path, $variation['main']);
            $foto->hash = $variation['hash'];
        }

        if ($needsThumb) {
            Storage::put($foto->thumb_path, $variation['thumb']);
        }

        $foto->save();

        return true;
    }

    /** Lazily fetch + cache one variation (main jpg, thumb jpg, blurhash). */
    private function variation(int $idx): array
    {
        if (isset($this->variations[$idx])) {
            return $this->variations[$idx];
        }

        $main = $this->fetch($idx, (int) $this->option('width'), (int) $this->option('height'));
        $thumb = $this->fetch($idx, (int) $this->option('thumb-width'), (int) $this->option('thumb-height'));

        return $this->variations[$idx] = [
            'main' => (string) $main->encode('jpg', 90),
            'thumb' => (string) $thumb->encode('jpg', 90),
            'hash' => $this->blurhash($main),
        ];
    }

    /** Deterministic placeholder for a variation index (same idx => same image). */
    private function fetch(int $idx, int $width, int $height): \Intervention\Image\Image
    {
        return $this->option('remote')
            ? $this->fetchRemote($idx, $width, $height)
            : $this->generate($idx, $width, $height);
    }

    /** Build a solid-color placeholder locally — no network, never times out. */
    private function generate(int $idx, int $width, int $height): \Intervention\Image\Image
    {
        // Deterministic, well-spread hue per variation index (golden-angle).
        $hue = ($idx * 137) % 360;
        [$r, $g, $b] = $this->hsvToRgb($hue, 0.45, 0.85);

        return Image::canvas($width, $height, sprintf('#%02x%02x%02x', $r, $g, $b));
    }

    /** Deterministic photographic placeholder from picsum (opt-in via --remote). */
    private function fetchRemote(int $idx, int $width, int $height): \Intervention\Image\Image
    {
        $url = "https://picsum.photos/seed/ua{$idx}/{$width}/{$height}";
        $response = Http::timeout(20)->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException("download falhou ({$response->status()})");
        }

        return Image::make($response->body());
    }

    /** Minimal HSV→RGB (0-255) so local placeholders span distinct colors. */
    private function hsvToRgb(float $h, float $s, float $v): array
    {
        $c = $v * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $v - $c;

        [$r, $g, $b] = match (intdiv((int) $h, 60)) {
            0 => [$c, $x, 0],
            1 => [$x, $c, 0],
            2 => [0, $c, $x],
            3 => [0, $x, $c],
            4 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)];
    }

    /** Same approach as ProcessImages::generateHash. */
    private function blurhash(\Intervention\Image\Image $image): string
    {
        $canvas = Image::make($image);
        $canvas->resize(60, null, function ($constraint) {
            $constraint->aspectRatio();
        });

        $pixels = [];
        for ($y = 0; $y < $canvas->height(); $y++) {
            $row = [];
            for ($x = 0; $x < $canvas->width(); $x++) {
                $colors = $canvas->pickColor($x, $y);
                $row[] = [$colors[0], $colors[1], $colors[2]];
            }
            $pixels[] = $row;
        }

        return Blurhash::encode($pixels, 4, 3);
    }
}
