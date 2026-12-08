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

    public const WEIGHTS = [300 => 'Light', 400 => 'Regular', 500 => 'Medium', 600 => 'Semibold', 700 => 'Bold'];

    public const BODY_WEIGHTS = [300, 400, 500];

    public const HEADING_WEIGHTS = [300, 400, 500, 600, 700];

    /** Today's site-wide weights (--body-font-weight / --heading-font-weight in custom-preflight.css). */
    public const DEFAULT_BODY_WEIGHT = 300;

    public const DEFAULT_HEADING_WEIGHT = 400;

    /**
     * Root font size in px (--root-font-size in app.css). Everything is sized in rem, so this
     * scales the whole site evenly, spacing included.
     */
    public const TEXT_SIZES = ['standard' => 14, 'large' => 15];

    public const DEFAULT_TEXT_SIZE = 'standard';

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

    /**
     * [lightest, boldest] weight the font is loaded with, read from its axes string: every
     * 3-digit weight after "@" (ranges like 300..800 and lists like 300;0,400 alike).
     * No axes: the one regular weight.
     */
    public static function weightRange(string $key): array
    {
        $axes = (self::FONTS[$key] ?? self::FONTS[self::DEFAULT])['axes'];

        preg_match_all('/\b\d{3}\b/', (string) strstr($axes, '@'), $matches);
        $weights = array_map('intval', $matches[0]);

        return $weights ? [min($weights), max($weights)] : [400, 400];
    }

    /**
     * The weight the font can show: a font without Light shows Regular, and a font without Bold
     * is not given one (the browser would fake it).
     */
    public static function effectiveWeight(string $key, int $weight): int
    {
        [$min, $max] = self::weightRange($key);

        return max($min, min($max, $weight));
    }

    /** Root font size, e.g. "15px"; an unknown size is the standard one. */
    public static function rootSize(?string $size): string
    {
        return (self::TEXT_SIZES[$size] ?? self::TEXT_SIZES[self::DEFAULT_TEXT_SIZE]) . 'px';
    }

    /**
     * CSS variables app.blade.php prints for resolved fonts (ShopBranding::current()['fonts']):
     * only the weights and text size that differ from the stylesheet defaults. Integers and
     * our own px values only, so safe to print in CSS.
     */
    public static function cssOverrides(array $fonts): array
    {
        $bodyWeight = (int) ($fonts['body_weight'] ?? self::DEFAULT_BODY_WEIGHT);
        $headingWeight = (int) ($fonts['heading_weight'] ?? self::DEFAULT_HEADING_WEIGHT);
        $rootSize = in_array($fonts['root_size'] ?? null, array_map(fn (int $px) => "{$px}px", self::TEXT_SIZES), true)
            ? $fonts['root_size'] : self::rootSize(null);

        return array_filter([
            '--body-font-weight' => $bodyWeight !== self::DEFAULT_BODY_WEIGHT ? $bodyWeight : null,
            '--heading-font-weight' => $headingWeight !== self::DEFAULT_HEADING_WEIGHT ? $headingWeight : null,
            '--root-font-size' => $rootSize !== self::rootSize(null) ? $rootSize : null,
        ]);
    }

    /** For the dashboard pickers. */
    public static function options(): array
    {
        return collect(self::FONTS)->map(function (array $font, string $key) {
            [$min, $max] = self::weightRange($key);

            return [
                'key' => $key,
                'family' => $font['family'],
                'fallback' => $font['fallback'],
                'axes' => $font['axes'],
                'body' => $font['body'],
                'min_weight' => $min,
                'max_weight' => $max,
            ];
        })->values()->all();
    }
}
