<?php

namespace App\Services;

/**
 * The fonts a shop may choose for its body text and headings (Dashboard > Settings > Branding),
 * all from Google Fonts, loaded with one stylesheet per page.
 *
 * Every family here has Greek letters, and its "axes" string is exactly what Google Fonts serves
 * (a weight or italic the family lacks makes the whole request fail). Before adding a font, fetch
 * https://fonts.googleapis.com/css2?family=<Family>:<axes>&display=swap with a browser User-Agent:
 * it must answer 200 and contain a "greek" block. Many popular fonts (Montserrat, Lora, Playfair
 * Display, Cormorant Garamond) have no Greek, so Greek text would fall back to another font.
 *
 * Only keys of this list are stored, and CSS is built from this list alone.
 */
class ShopFonts
{
    public const DEFAULT = 'inter';

    /**
     * key => family, fallback (generic CSS family), axes (Google Fonts CSS2 axis tuple, '' for the
     * one regular weight) and body (whether it reads well as body text: display fonts are headings only).
     */
    public const FONTS = [
        // Sans-serif
        'inter' => ['family' => 'Inter', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,100..900;1,100..900', 'body' => true],
        'manrope' => ['family' => 'Manrope', 'fallback' => 'sans-serif', 'axes' => 'wght@300..800', 'body' => true],
        'commissioner' => ['family' => 'Commissioner', 'fallback' => 'sans-serif', 'axes' => 'wght@300..800', 'body' => true],
        'open-sans' => ['family' => 'Open Sans', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'noto-sans' => ['family' => 'Noto Sans', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'roboto' => ['family' => 'Roboto', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'ibm-plex-sans' => ['family' => 'IBM Plex Sans', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,300..700;1,300..700', 'body' => true],
        'fira-sans' => ['family' => 'Fira Sans', 'fallback' => 'sans-serif', 'axes' => 'ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,300;1,400;1,500;1,600;1,700', 'body' => true],
        // Serif
        'eb-garamond' => ['family' => 'EB Garamond', 'fallback' => 'serif', 'axes' => 'ital,wght@0,400..800;1,400..800', 'body' => true],
        'literata' => ['family' => 'Literata', 'fallback' => 'serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'noto-serif' => ['family' => 'Noto Serif', 'fallback' => 'serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'source-serif-4' => ['family' => 'Source Serif 4', 'fallback' => 'serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => true],
        'alegreya' => ['family' => 'Alegreya', 'fallback' => 'serif', 'axes' => 'ital,wght@0,400..800;1,400..800', 'body' => true],
        'roboto-slab' => ['family' => 'Roboto Slab', 'fallback' => 'serif', 'axes' => 'wght@300..800', 'body' => true],
        // Display: headings only
        'gfs-didot' => ['family' => 'GFS Didot', 'fallback' => 'serif', 'axes' => '', 'body' => false],
        'noto-serif-display' => ['family' => 'Noto Serif Display', 'fallback' => 'serif', 'axes' => 'ital,wght@0,300..800;1,300..800', 'body' => false],
        'comfortaa' => ['family' => 'Comfortaa', 'fallback' => 'sans-serif', 'axes' => 'wght@300..700', 'body' => false],
    ];

    /** Keys that may be used for body text. */
    public static function bodyKeys(): array
    {
        return array_keys(array_filter(self::FONTS, fn (array $font) => $font['body']));
    }

    /** A stored key if it is still in the list, else null. */
    public static function known(?string $key): ?string
    {
        return $key !== null && isset(self::FONTS[$key]) ? $key : null;
    }

    /** CSS font-family value, e.g. 'EB Garamond', serif. */
    public static function stack(string $key): string
    {
        $font = self::FONTS[$key] ?? self::FONTS[self::DEFAULT];

        return "'{$font['family']}', {$font['fallback']}";
    }

    /** One Google Fonts stylesheet for every distinct font among $keys (Inter alone: the original URL). */
    public static function stylesheetUrl(array $keys): string
    {
        $families = collect($keys)
            ->map(fn (?string $key) => self::known($key) ?? self::DEFAULT)
            ->unique()
            ->map(function (string $key) {
                $font = self::FONTS[$key];
                $family = str_replace(' ', '+', $font['family']);

                return 'family=' . $family . ($font['axes'] !== '' ? ':' . $font['axes'] : '');
            });

        return 'https://fonts.googleapis.com/css2?' . $families->implode('&') . '&display=swap';
    }

    /** For the dashboard pickers. */
    public static function options(): array
    {
        return collect(self::FONTS)->map(fn (array $font, string $key) => [
            'key' => $key,
            'family' => $font['family'],
            'fallback' => $font['fallback'],
            'axes' => $font['axes'],
            'body' => $font['body'],
        ])->values()->all();
    }
}
