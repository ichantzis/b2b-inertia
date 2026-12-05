<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\HomepageSections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dashboard > Settings > Homepage Design: the shop's trust icons and client logos
 * (see App\Services\HomepageSections).
 *
 * An item keeps its image only if it is a built-in icon or one this shop already has, so no
 * image from elsewhere can be put on the homepage. Replaced uploads are not deleted: new shops
 * start with the platform's trust icons by path.
 */
class HomepageSectionsController extends Controller
{
    /** No SVG: it can carry scripts and is served from our domain. */
    private const IMAGE_RULES = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'];

    public function __construct(private HomepageSections $sections)
    {
    }

    public function updateTrustIcons(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['sometimes', 'array', 'max:' . HomepageSections::MAX_TRUST_ICONS],
            'items.*.text' => ['required', 'string', 'max:60'],
            'items.*.image' => ['nullable', 'string', 'max:255'],
            'items.*.upload' => self::IMAGE_RULES,
        ], [
            'items.max' => 'At most :max icons.',
            'items.*.text.required' => 'Enter the text.',
        ]);

        $items = $this->withImages($validated['items'] ?? [], HomepageSections::TRUST_ICONS, 'trust');

        $this->sections->saveTrustIcons(array_map(fn (array $item) => [
            'image' => $item['image'],
            'text' => $item['text'],
        ], $items));

        return back()->with('success', 'Trust icons saved.');
    }

    public function updateClients(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:100'],
            'items' => ['sometimes', 'array', 'max:' . HomepageSections::MAX_CLIENT_LOGOS],
            'items.*.name' => ['required', 'string', 'max:100'],
            'items.*.url' => ['nullable', 'url:http,https', 'max:255'],
            'items.*.image' => ['nullable', 'string', 'max:255'],
            'items.*.upload' => self::IMAGE_RULES,
        ], [
            'items.max' => 'At most :max logos.',
            'items.*.name.required' => 'Enter the client\'s name.',
            'items.*.url.url' => 'Use a full address, like https://example.com.',
        ]);

        $items = $this->withImages($validated['items'] ?? [], HomepageSections::CLIENT_LOGOS, 'client');

        $this->sections->saveClients($validated['title'] ?? null, array_map(fn (array $item) => [
            'image' => $item['image'],
            'name' => $item['name'],
            'url' => $item['url'] ?? null,
        ], $items));

        return back()->with('success', 'Client logos saved.');
    }

    /**
     * Give each item its image: a new upload, or the image it keeps (which must be allowed).
     * Every item is checked before anything is stored.
     */
    private function withImages(array $items, string $section, string $prefix): array
    {
        $allowed = $this->sections->allowedImages($section);
        $errors = [];

        foreach ($items as $key => $item) {
            $hasUpload = ($item['upload'] ?? null) instanceof UploadedFile;

            if (! $hasUpload && ! in_array($item['image'] ?? null, $allowed, true)) {
                $errors["items.{$key}.image"] = 'Choose an image.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return array_values(array_map(function (array $item) use ($prefix) {
            $upload = $item['upload'] ?? null;

            if ($upload instanceof UploadedFile) {
                $path = $upload->storeAs(
                    HomepageSections::UPLOAD_DIR . '/' . Shop::currentId(),
                    $prefix . '-' . Str::random(12) . '.' . $upload->guessExtension(),
                    'public',
                );
                $item['image'] = '/storage/' . $path;
            }

            return $item;
        }, $items));
    }
}
