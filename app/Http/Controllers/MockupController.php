<?php

namespace App\Http\Controllers;

use App\Models\Artwork;
use App\Services\MockupService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class MockupController extends Controller
{
    /**
     * Room mockup with the artwork composited in (generated on first request, then served from storage).
     */
    public function show(MockupService $mockups, string $pictufyId, string $mockup, string $size): BinaryFileResponse
    {
        $definition = $mockups->find($mockup) ?? abort(404);
        $artwork = Artwork::where('pictufy_id', $pictufyId)->firstOrFail();

        // Only the mockups offered for this artwork's geometry
        abort_unless($definition['geometry'] === $mockups->geometryFor($artwork), 404);

        try {
            $path = $mockups->getOrCreate($artwork, $definition, $size);
        } catch (LockTimeoutException) {
            abort(503);
        } catch (Throwable $e) {
            Log::warning("Mockup {$mockup} for artwork {$pictufyId} failed: {$e->getMessage()}");
            abort(404);
        }

        // The URL carries the mockups version (?v=), so the image can be cached indefinitely.
        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
