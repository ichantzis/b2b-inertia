<?php

namespace App\Http\Controllers\Concerns;

use App\Services\PictufyService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The high-res production file of an artwork, streamed from Pictufy (platform admins only).
 */
trait StreamsArtworkDownloads
{
    protected function streamArtwork(?string $artworkId, PictufyService $pictufy): StreamedResponse|RedirectResponse
    {
        if (! $artworkId) {
            return back()->with('error', 'No artwork ID associated with this item.');
        }

        $downloadData = $pictufy->getDownloadUrl($artworkId);

        if (! $downloadData || empty($downloadData['url'])) {
            return back()->with('error', 'Could not retrieve download URL from provider.');
        }

        $remoteUrl = $downloadData['url'];
        $filename = basename($downloadData['filename'] ?? $artworkId . '.jpg');

        // Streamed in 8KB chunks, never loaded into memory whole.
        return response()->streamDownload(function () use ($remoteUrl) {
            $stream = fopen($remoteUrl, 'rb');

            if ($stream) {
                while (! feof($stream)) {
                    echo fread($stream, 8192);
                    flush();
                }
                fclose($stream);
            }
        }, $filename);
    }
}
