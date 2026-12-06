<?php

namespace App\Services;

use App\Models\Artwork;
use GdImage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Composites a Pictufy artwork into the client's room mockups (config/mockups.php).
 *
 * Generated on first request and stored as WebP (main + thumb) per artwork/mockup/version.
 * Realism comes from a per-mockup lighting map taken from the blank canvas itself:
 * every canvas pixel divided by the canvas' median colour gives a light factor around 1.0
 * (< 1 for shadows, the frame's inner-edge shadow and the canvas weave, > 1 for light streaks).
 * Factors < 1 are multiplied into the artwork, factors > 1 are applied as a screen, so the
 * print picks up the room's light without being dulled overall or colour-shifted.
 */
class MockupService
{
    public const SIZES = ['main', 'thumb'];

    public function find(string $id): ?array
    {
        return collect(config('mockups.items'))->firstWhere('id', $id);
    }

    /**
     * Same rules as the product page's frame preview (ArtworkDetails.vue → primaryArtworkGeometryType).
     */
    public function geometryFor(Artwork $artwork): string
    {
        $geometry = strtolower(trim(explode(',', (string) $artwork->geometry)[0]));

        if (in_array($geometry, ['vertical', 'horizontal', 'square'], true)) {
            return $geometry;
        }
        if ($geometry === 'panorama') {
            return 'horizontal';
        }
        if ($artwork->width && $artwork->height) {
            $ratio = $artwork->width / $artwork->height;

            return $ratio > 1.1 ? 'horizontal' : ($ratio < 0.9 ? 'vertical' : 'square');
        }

        return 'vertical';
    }

    /**
     * Gallery entries for the product page: [['id', 'src', 'thumb'], ...]
     */
    public function forArtwork(Artwork $artwork): array
    {
        $geometry = $this->geometryFor($artwork);

        return collect(config('mockups.items'))
            ->where('geometry', $geometry)
            ->map(fn (array $mockup) => [
                'id' => $mockup['id'],
                'src' => $this->url($artwork->pictufy_id, $mockup['id'], 'main'),
                'thumb' => $this->url($artwork->pictufy_id, $mockup['id'], 'thumb'),
            ])
            ->values()
            ->all();
    }

    public function url(int|string $pictufyId, string $mockupId, string $size): string
    {
        return route('mockups.show', [
            'pictufyId' => $pictufyId,
            'mockup' => $mockupId,
            'size' => $size,
            'v' => config('mockups.version'),
        ]); // absolute: also correct when the app is served from a sub-folder

    }

    /**
     * Absolute path of the composite, generating it first if needed.
     *
     * @throws LockTimeoutException when another request is still generating it, or no generation slot frees up
     */
    public function getOrCreate(Artwork $artwork, array $mockup, string $size): string
    {
        $disk = $this->disk();
        $relative = $this->compositePath($artwork->pictufy_id, $mockup['id'], $size);

        if (! $disk->exists($relative)) {
            $lockKey = 'mockup-generate:'.config('mockups.version').":{$artwork->pictufy_id}:{$mockup['id']}";

            Cache::lock($lockKey, 120)->block(60, function () use ($disk, $relative, $artwork, $mockup) {
                if (! $disk->exists($relative)) {
                    $this->withGenerationSlot(fn () => $this->generate($artwork, $mockup));
                }
            });
        }

        return $disk->path($relative);
    }

    /**
     * Runs $callback in one of the site-wide generation slots (config mockups.max_concurrent),
     * so however many visitors open new artworks, only that many composites are built at once.
     *
     * @throws LockTimeoutException when no slot frees up within mockups.slot_wait_seconds
     */
    protected function withGenerationSlot(callable $callback): void
    {
        $slots = max(1, (int) config('mockups.max_concurrent'));
        $deadline = microtime(true) + max(0, (int) config('mockups.slot_wait_seconds'));

        while (true) {
            for ($slot = 1; $slot <= $slots; $slot++) {
                $lock = Cache::lock("mockup-generate-slot:{$slot}", 120);

                if ($lock->get()) {
                    try {
                        $callback();
                    } finally {
                        $lock->release();
                    }

                    return;
                }
            }

            if (microtime(true) >= $deadline) {
                throw new LockTimeoutException();
            }

            usleep(200_000);
        }
    }

    public function compositePath(int|string $pictufyId, string $mockupId, string $size): string
    {
        return $this->versionDir()."/{$pictufyId}/{$mockupId}_{$size}.webp";
    }

    public function versionDir(): string
    {
        return config('mockups.storage_dir').'/v'.config('mockups.version');
    }

    /**
     * Builds main + thumb composites for one artwork/mockup pair.
     */
    protected function generate(Artwork $artwork, array $mockup): void
    {
        $sourceFile = config('mockups.source_path')."/{$mockup['geometry']}/{$mockup['id']}.webp";
        $room = @imagecreatefromwebp($sourceFile);
        if (! $room) {
            throw new RuntimeException("Mockup source not readable: {$sourceFile}");
        }

        [$x, $y, $width, $height] = $this->canvasRect($mockup, imagesx($room), imagesy($room));

        $art = $this->fitArtwork($this->fetchArtwork($artwork, max($width, $height)), $width, $height);
        $this->applyLighting($art, $this->lightingMaps($mockup, $room, [$x, $y, $width, $height]));

        imagealphablending($room, false);
        imagecopy($room, $art, $x, $y, 0, 0, $width, $height);

        $this->writeWebp($room, $this->compositePath($artwork->pictufy_id, $mockup['id'], 'main'));
        $this->writeWebp($this->resize($room, config('mockups.thumb_size')), $this->compositePath($artwork->pictufy_id, $mockup['id'], 'thumb'));
    }

    /**
     * Canvas rectangle in source pixels: [x, y, width, height].
     */
    protected function canvasRect(array $mockup, int $imageWidth, int $imageHeight): array
    {
        [$tl, $tr, $br, $bl] = $mockup['corners'];
        $tolerance = 0.002;
        $axisAligned = abs($tl[1] - $tr[1]) <= $tolerance && abs($bl[1] - $br[1]) <= $tolerance
            && abs($tl[0] - $bl[0]) <= $tolerance && abs($tr[0] - $br[0]) <= $tolerance;

        if (! $axisAligned) {
            throw new RuntimeException("Mockup {$mockup['id']} is angled; perspective compositing needs Imagick.");
        }

        $x0 = (int) round($tl[0] * $imageWidth);
        $y0 = (int) round($tl[1] * $imageHeight);
        $x1 = (int) round($br[0] * $imageWidth);
        $y1 = (int) round($br[1] * $imageHeight);

        return [$x0, $y0, $x1 - $x0, $y1 - $y0];
    }

    protected function fetchArtwork(Artwork $artwork, int $neededSide): GdImage
    {
        $useHigh = $neededSide > config('mockups.medium_max_side') && $artwork->img_high;
        $url = $useHigh ? $artwork->img_high : ($artwork->img_medium ?: $artwork->img_high);

        if (! $url) {
            throw new RuntimeException("Artwork {$artwork->pictufy_id} has no image URL.");
        }

        // Kept next to the composites so the other mockups of this artwork skip the download
        // (pruned together with them by `mockups:prune`).
        $disk = $this->disk();
        $cachePath = $this->versionDir()."/{$artwork->pictufy_id}/_source_".($useHigh ? 'high' : 'medium');

        if ($disk->exists($cachePath)) {
            $body = $disk->get($cachePath);
        } else {
            $body = Http::timeout(config('mockups.http_timeout'))
                ->withOptions(['verify' => config('mockups.verify_ssl')])
                ->get($url)
                ->throw()
                ->body();
            $disk->put($cachePath, $body);
        }

        $image = @imagecreatefromstring($body);
        if (! $image) {
            throw new RuntimeException("Artwork {$artwork->pictufy_id}: image could not be decoded ({$url}).");
        }

        return $image;
    }

    /**
     * Crop to the canvas ratio (object-fit: cover, centred) and resize to the canvas size.
     */
    protected function fitArtwork(GdImage $source, int $width, int $height): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = max($width / $sourceWidth, $height / $sourceHeight);
        $cropWidth = $width / $scale;
        $cropHeight = $height / $scale;

        $fitted = imagecreatetruecolor($width, $height);
        imagecopyresampled(
            $fitted,
            $source,
            0,
            0,
            (int) round(($sourceWidth - $cropWidth) / 2),
            (int) round(($sourceHeight - $cropHeight) / 2),
            $width,
            $height,
            (int) round($cropWidth),
            (int) round($cropHeight)
        );

        return $fitted;
    }

    /**
     * result = multiply(artwork, shadow), then screen(result, highlight).
     * Screen is done as negate → multiply(1 - highlight) → negate, since GD only has multiply.
     *
     * @param  array{0: GdImage, 1: GdImage}  $maps  [shadow, inverted highlight]
     */
    protected function applyLighting(GdImage $art, array $maps): void
    {
        [$shadow, $invertedHighlight] = $maps;
        $width = imagesx($art);
        $height = imagesy($art);

        // The layer effect applies to every pixel write (filters included), so switch it per step.
        imagelayereffect($art, IMG_EFFECT_MULTIPLY);
        imagecopy($art, $shadow, 0, 0, 0, 0, $width, $height);

        imagelayereffect($art, IMG_EFFECT_REPLACE);
        imagefilter($art, IMG_FILTER_NEGATE);
        imagelayereffect($art, IMG_EFFECT_MULTIPLY);
        imagecopy($art, $invertedHighlight, 0, 0, 0, 0, $width, $height);
        imagelayereffect($art, IMG_EFFECT_REPLACE);
        imagefilter($art, IMG_FILTER_NEGATE);
    }

    /**
     * Lighting maps for a mockup's canvas, computed once per mockup/version/strength and cached as PNG.
     *
     * @return array{0: GdImage, 1: GdImage} [shadow (factor ≤ 1), inverted highlight (1 - (factor - 1))]
     */
    protected function lightingMaps(array $mockup, GdImage $room, array $rect): array
    {
        $disk = $this->disk();
        $strength = max(0.0, min(1.0, (float) config('mockups.shading')));
        $base = $this->versionDir().'/_maps/'.$mockup['id'].'_'.(int) round($strength * 100);
        $shadowPath = "{$base}_shadow.png";
        $highlightPath = "{$base}_highlight.png";

        if ($disk->exists($shadowPath) && $disk->exists($highlightPath)) {
            return [imagecreatefrompng($disk->path($shadowPath)), imagecreatefrompng($disk->path($highlightPath))];
        }

        [$x, $y, $width, $height] = $rect;

        $canvas = imagecreatetruecolor($width, $height);
        imagecopy($canvas, $room, 0, 0, $x, $y, $width, $height);

        if (($mockup['texture'] ?? true) === false) {
            // Keep only broad light/shadow: downscale ×8 and back up (removes grid lines / weave).
            $small = $this->resizeExact($canvas, max(1, intdiv($width, 8)), max(1, intdiv($height, 8)));
            $canvas = $this->resizeExact($small, $width, $height);
        }

        $median = $this->medianColor($canvas);

        $shadow = imagecreatetruecolor($width, $height);
        $invertedHighlight = imagecreatetruecolor($width, $height);

        for ($py = 0; $py < $height; $py++) {
            for ($px = 0; $px < $width; $px++) {
                $rgb = imagecolorat($canvas, $px, $py);
                $shadowRgb = 0;
                $highlightRgb = 0;

                foreach ([16, 8, 0] as $i => $shift) {
                    $factor = 1 + $strength * (((($rgb >> $shift) & 255) / $median[$i]) - 1);
                    $shadowRgb |= (int) round(255 * min(1, $factor)) << $shift;
                    $highlightRgb |= (int) round(255 * max(0, 1 - max(0, $factor - 1))) << $shift;
                }

                imagesetpixel($shadow, $px, $py, $shadowRgb);
                imagesetpixel($invertedHighlight, $px, $py, $highlightRgb);
            }
        }

        $disk->makeDirectory(dirname($shadowPath));
        imagepng($shadow, $disk->path($shadowPath), 6);
        imagepng($invertedHighlight, $disk->path($highlightPath), 6);

        return [$shadow, $invertedHighlight];
    }

    /**
     * Per-channel median of the canvas interior (5% inset so the frame-edge shadow doesn't count).
     *
     * @return array{0: float, 1: float, 2: float} [r, g, b], each ≥ 1
     */
    protected function medianColor(GdImage $canvas): array
    {
        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $insetX = (int) ($width * 0.05);
        $insetY = (int) ($height * 0.05);
        $histograms = [array_fill(0, 256, 0), array_fill(0, 256, 0), array_fill(0, 256, 0)];
        $count = 0;

        for ($y = $insetY; $y < $height - $insetY; $y += 2) {
            for ($x = $insetX; $x < $width - $insetX; $x += 2) {
                $rgb = imagecolorat($canvas, $x, $y);
                $histograms[0][($rgb >> 16) & 255]++;
                $histograms[1][($rgb >> 8) & 255]++;
                $histograms[2][$rgb & 255]++;
                $count++;
            }
        }

        return array_map(function (array $histogram) use ($count) {
            $cumulative = 0;
            foreach ($histogram as $value => $frequency) {
                $cumulative += $frequency;
                if ($cumulative >= $count / 2) {
                    return (float) max(1, $value);
                }
            }

            return 255.0;
        }, $histograms);
    }

    protected function resize(GdImage $image, int $maxSide): GdImage
    {
        $scale = min(1, $maxSide / max(imagesx($image), imagesy($image)));

        return $this->resizeExact($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale));
    }

    protected function resizeExact(GdImage $image, int $width, int $height): GdImage
    {
        $resized = imagecreatetruecolor($width, $height);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $resized;
    }

    /**
     * Write via a temp file + rename so a half-written image is never served.
     */
    protected function writeWebp(GdImage $image, string $relativePath): void
    {
        $disk = $this->disk();
        $disk->makeDirectory(dirname($relativePath));
        $target = $disk->path($relativePath);
        $temp = $target.'.'.uniqid('', true).'.tmp';

        if (! imagewebp($image, $temp, (int) config('mockups.quality'))) {
            @unlink($temp);
            throw new RuntimeException("Could not write {$relativePath}");
        }

        rename($temp, $target);
    }

    protected function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('mockups.storage_disk'));
    }
}
