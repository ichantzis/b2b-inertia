<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\ShopBranding;
use App\Services\ShopFonts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard > Settings > Branding and Pages: each shop admin edits their own shop's identity
 * and content pages (see App\Services\ShopBranding).
 */
class BrandingController extends Controller
{
    /** Uploads go to the public disk under this folder + the shop id. */
    private const UPLOAD_DIR = 'branding';

    public function __construct(private ShopBranding $branding)
    {
    }

    public function edit(): Response
    {
        $branding = $this->branding->raw();

        return Inertia::render('dashboard/settings/Branding', [
            'branding' => [
                ...$branding,
                'name' => $this->branding->name(),
                'logo' => $branding['logo'] ? asset($branding['logo']) : null,
                'favicon' => $branding['favicon'] ? asset($branding['favicon']) : null,
            ],
            'fontOptions' => ShopFonts::options(),
            'typography' => [
                'weights' => ShopFonts::WEIGHTS,
                'bodyWeights' => ShopFonts::BODY_WEIGHTS,
                'headingWeights' => ShopFonts::HEADING_WEIGHTS,
                'defaultBodyWeight' => ShopFonts::DEFAULT_BODY_WEIGHT,
                'defaultHeadingWeight' => ShopFonts::DEFAULT_HEADING_WEIGHT,
                'textSizes' => ShopFonts::TEXT_SIZES,
                'defaultTextSize' => ShopFonts::DEFAULT_TEXT_SIZE,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // No SVG: it can carry scripts and is served from our domain.
        $image = fn (int $maxKb) => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', "max:{$maxKb}"];
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tagline' => $text(500),
            'topbar_text' => $text(150),
            'header_text' => $text(60),
            'header_logo' => ['boolean'],
            'logo' => $image(2048),
            'favicon' => $image(512),
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'font_body' => ['nullable', 'string', Rule::in(ShopFonts::bodyKeys())],
            'font_heading' => ['nullable', 'string', Rule::in(array_keys(ShopFonts::FONTS))],
            'font_body_weight' => ['nullable', 'integer', Rule::in(ShopFonts::BODY_WEIGHTS)],
            'font_heading_weight' => ['nullable', 'integer', Rule::in(ShopFonts::HEADING_WEIGHTS)],
            'text_size' => ['nullable', 'string', Rule::in(array_keys(ShopFonts::TEXT_SIZES))],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => $text(50),
            'contact_address' => $text(255),
            ...collect(ShopBranding::SOCIAL_NETWORKS)
                ->mapWithKeys(fn ($network) => ["social.{$network}" => ['nullable', 'url:http,https', 'max:255']])
                ->all(),
            ...collect(ShopBranding::LEGAL_FIELDS)
                ->mapWithKeys(fn ($field) => ["legal.{$field}" => $text(255)])
                ->all(),
        ], [
            'primary_color.regex' => 'Use a colour like #1a2b3c.',
            'font_body.in' => 'Choose a body font from the list.',
            'font_heading.in' => 'Choose a heading font from the list.',
            'font_body_weight.in' => 'Choose Light, Regular or Medium.',
            'font_heading_weight.in' => 'Choose a weight from Light to Bold.',
            'text_size.in' => 'Choose Standard or Larger.',
        ]);

        $current = $this->branding->raw();

        $branding = [
            ...$current,
            ...collect($validated)->only([
                'tagline', 'topbar_text', 'header_text', 'contact_email', 'contact_phone', 'contact_address',
            ])->all(),
            'header_logo' => $request->boolean('header_logo'),
            'primary_color' => isset($validated['primary_color']) ? strtolower($validated['primary_color']) : null,
            'font_body' => $validated['font_body'] ?? null,
            'font_heading' => $validated['font_heading'] ?? null,
            // Stored as asked; ShopBranding shows the nearest weight the chosen font has.
            'font_body_weight' => isset($validated['font_body_weight']) ? (int) $validated['font_body_weight'] : null,
            'font_heading_weight' => isset($validated['font_heading_weight']) ? (int) $validated['font_heading_weight'] : null,
            'text_size' => $validated['text_size'] ?? null,
            'social' => collect(ShopBranding::SOCIAL_NETWORKS)
                ->mapWithKeys(fn ($network) => [$network => $validated['social'][$network] ?? null])
                ->all(),
            'legal' => collect(ShopBranding::LEGAL_FIELDS)
                ->mapWithKeys(fn ($field) => [$field => $validated['legal'][$field] ?? null])
                ->all(),
            'logo' => $this->image($request, 'logo', $current['logo']),
            'favicon' => $this->image($request, 'favicon', $current['favicon']),
        ];

        $this->branding->save($branding);
        Shop::current()->update(['name' => $validated['name']]);

        return back()->with('success', 'Branding saved.');
    }

    public function pages(): Response
    {
        $isOriginalShop = Shop::currentId() === Shop::DEFAULT_ID;

        return Inertia::render('dashboard/settings/Pages', [
            'pages' => collect(ShopBranding::PAGES)->map(fn ($title, $key) => [
                'key' => $key,
                'title' => $title,
                'text' => $this->branding->pageText($key) ?? '',
                'template' => ShopBranding::pageTemplate($key),
                'url' => route(ShopBranding::PAGE_ROUTES[$key]),
                // What visitors see while the text is empty.
                'fallback' => $isOriginalShop ? 'original' : (ShopBranding::pageTemplate($key) ? 'template' : 'none'),
            ])->values(),
            'placeholders' => $this->branding->placeholderValues(),
            'maxLength' => ShopBranding::PAGE_MAX_LENGTH,
        ]);
    }

    public function updatePage(Request $request, string $page): RedirectResponse
    {
        $validated = $request->validate([
            'text' => ['nullable', 'string', 'max:' . ShopBranding::PAGE_MAX_LENGTH],
        ]);

        $this->branding->setPageText($page, $validated['text'] ?? null);

        return back()->with('success', ShopBranding::PAGES[$page] . ' saved.');
    }

    /**
     * The stored path for an image field after this request: a new upload replaces it,
     * "remove_*" clears it, otherwise it stays. Our old upload is deleted when replaced.
     */
    private function image(Request $request, string $field, ?string $current): ?string
    {
        $file = $request->file($field);
        $remove = $request->boolean("remove_{$field}");

        if (! $file instanceof UploadedFile && ! $remove) {
            return $current;
        }

        $this->deleteUpload($current);

        if (! $file instanceof UploadedFile) {
            return null;
        }

        $path = $file->storeAs(
            self::UPLOAD_DIR . '/' . Shop::currentId(),
            $field . '-' . Str::random(12) . '.' . $file->guessExtension(),
            'public',
        );

        return '/storage/' . $path;
    }

    /** Only files this controller uploaded for this shop (never e.g. shop 1's /images/ logo). */
    private function deleteUpload(?string $publicPath): void
    {
        $prefix = '/storage/' . self::UPLOAD_DIR . '/' . Shop::currentId() . '/';

        if ($publicPath && str_starts_with($publicPath, $prefix)) {
            Storage::disk('public')->delete(Str::after($publicPath, '/storage/'));
        }
    }
}
