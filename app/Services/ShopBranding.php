<?php

namespace App\Services;

use App\Models\Shop;
use Illuminate\Support\Str;

/**
 * The current shop's identity: name (shops.name), logo, colours, fonts (ShopFonts), contact details,
 * social links, legal details and its editable content pages.
 *
 * Everything but the name is one JSON setting, "branding", per shop. Content pages are the
 * settings "page_{key}" (Markdown). A page without its own text falls back to the original
 * Vue page on shop 1 and to a template (resources/markdown/pages) on other shops.
 */
class ShopBranding
{
    public const SETTING = 'branding';

    public const SOCIAL_NETWORKS = ['facebook', 'instagram', 'linkedin', 'pinterest'];

    public const LEGAL_FIELDS = ['name', 'address', 'vat', 'jurisdiction'];

    /** Editable content pages: key => title. */
    public const PAGES = [
        'about' => 'About Us',
        'collaborate' => 'Collaborate',
        'shipping' => 'Shipping Policy',
        'returns' => 'Returns & Refunds',
        'terms' => 'Terms of Service',
        'privacy' => 'Privacy & Cookies Policy',
    ];

    /** Shop 1's original pages, shown while it has no text of its own. */
    public const ORIGINAL_PAGES = [
        'about' => 'About',
        'collaborate' => 'Partners',
        'shipping' => 'policies/ShippingPolicy',
        'returns' => 'policies/ReturnsPolicy',
        'terms' => 'policies/TermsOfService',
        'privacy' => 'policies/PrivacyPolicy',
    ];

    /** Route name of each page. */
    public const PAGE_ROUTES = [
        'about' => 'about',
        'collaborate' => 'collaborate',
        'shipping' => 'policy.shipping',
        'returns' => 'policy.returns',
        'terms' => 'policy.terms',
        'privacy' => 'policy.privacy',
    ];

    public const PAGE_MAX_LENGTH = 50000;

    public function __construct(private SettingsService $settings)
    {
    }

    /** A shop with no branding yet: every field empty. */
    public static function defaults(): array
    {
        return [
            'tagline' => null,
            'topbar_text' => null,
            'header_text' => null,
            'header_logo' => false,
            'logo' => null,
            'favicon' => null,
            'primary_color' => null,
            'font_body' => null, // ShopFonts key; null: Inter
            'font_heading' => null, // ShopFonts key; null: the body font
            'font_body_weight' => null, // ShopFonts::BODY_WEIGHTS; null: DEFAULT_BODY_WEIGHT
            'font_heading_weight' => null, // ShopFonts::HEADING_WEIGHTS; null: DEFAULT_HEADING_WEIGHT
            'text_size' => null, // ShopFonts::TEXT_SIZES key; null: standard
            'contact_email' => null,
            'contact_phone' => null,
            'contact_address' => null,
            'social' => array_fill_keys(self::SOCIAL_NETWORKS, null),
            'legal' => array_fill_keys(self::LEGAL_FIELDS, null),
        ];
    }

    /** The stored branding of the current shop, with every key present. */
    public function raw(): array
    {
        $stored = $this->settings->get(self::SETTING) ?: [];
        $defaults = self::defaults();

        return [
            ...$defaults,
            ...array_intersect_key($stored, $defaults),
            'social' => [...$defaults['social'], ...array_intersect_key($stored['social'] ?? [], $defaults['social'])],
            'legal' => [...$defaults['legal'], ...array_intersect_key($stored['legal'] ?? [], $defaults['legal'])],
        ];
    }

    public function save(array $branding): void
    {
        $this->settings->set(self::SETTING, array_intersect_key($branding, self::defaults()), 'json');
    }

    /**
     * What the storefront needs (shared with every page as the "shop" prop).
     */
    public function current(): array
    {
        $branding = $this->raw();
        $color = $branding['primary_color'];

        return [
            'name' => $this->name(),
            'tagline' => $branding['tagline'],
            'topbar_text' => $branding['topbar_text'],
            // Site header: the logo, or a text wordmark (the shop name unless set).
            'header_text' => $branding['header_text'] ?: $this->name(),
            'header_logo' => (bool) $branding['header_logo'] && $branding['logo'],
            'logo' => $branding['logo'] ? asset($branding['logo']) : null,
            'favicon' => $branding['favicon'] ? asset($branding['favicon']) : null,
            'primary_color' => $color,
            'primary_contrast' => $color ? self::contrastColor($color) : null,
            'primary_hover' => $color ? self::shade($color, 0.15) : null,
            'fonts' => $this->fonts($branding),
            'contact' => [
                'email' => $branding['contact_email'],
                'phone' => $branding['contact_phone'],
                'address' => $branding['contact_address'],
            ],
            'social' => array_filter($branding['social']),
            // Pages a link may point to (About and the policies always exist; Collaborate may not).
            'pages' => collect(array_keys(self::PAGES))->mapWithKeys(fn ($key) => [$key => $this->hasPage($key)])->all(),
        ];
    }

    /**
     * The fonts to load and use: CSS stacks (built from ShopFonts only, so safe to print in CSS),
     * one stylesheet URL, the weights the chosen fonts can show and the root font size.
     * A value no longer offered falls back to the default.
     */
    private function fonts(array $branding): array
    {
        $body = ShopFonts::known($branding['font_body']) ?? ShopFonts::DEFAULT;
        $heading = ShopFonts::known($branding['font_heading']) ?? $body;

        $bodyWeight = in_array($branding['font_body_weight'], ShopFonts::BODY_WEIGHTS, true)
            ? $branding['font_body_weight'] : ShopFonts::DEFAULT_BODY_WEIGHT;
        $headingWeight = in_array($branding['font_heading_weight'], ShopFonts::HEADING_WEIGHTS, true)
            ? $branding['font_heading_weight'] : ShopFonts::DEFAULT_HEADING_WEIGHT;

        return [
            'body' => ShopFonts::stack($body),
            'heading' => ShopFonts::stack($heading),
            'stylesheet' => ShopFonts::stylesheetUrl([$body, $heading]),
            'custom' => $body !== ShopFonts::DEFAULT || $heading !== ShopFonts::DEFAULT,
            'body_weight' => ShopFonts::effectiveWeight($body, $bodyWeight),
            'heading_weight' => ShopFonts::effectiveWeight($heading, $headingWeight),
            'root_size' => ShopFonts::rootSize($branding['text_size']),
        ];
    }

    public function name(): string
    {
        return Shop::current()?->name ?? (string) config('app.name');
    }

    /** Name and absolute logo URL for email templates (shared with emails.* as $brand). */
    public function forEmail(): array
    {
        if (! Shop::current()) {
            return ['name' => (string) config('app.name'), 'logo' => null];
        }

        $logo = $this->raw()['logo'];

        return ['name' => $this->name(), 'logo' => $logo ? asset($logo) : null];
    }

    /** Where customers write to: the shop's contact email, else the admin email, else mail.from. */
    public function supportEmail(): ?string
    {
        return $this->raw()['contact_email']
            ?: $this->settings->get('admin_notification_email')
            ?: config('mail.from.address');
    }

    // --- Content pages ------------------------------------------------------------------------

    public static function pageSettingKey(string $page): string
    {
        return "page_{$page}";
    }

    /** The shop's own Markdown for a page, or null. */
    public function pageText(string $page): ?string
    {
        $text = $this->settings->get(self::pageSettingKey($page));

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    public function setPageText(string $page, ?string $text): void
    {
        if ($text === null || trim($text) === '') {
            $this->settings->forget(self::pageSettingKey($page));
        } else {
            $this->settings->set(self::pageSettingKey($page), $text, 'string');
        }
    }

    /** The generic Markdown template for new shops, or null (Collaborate has none). */
    public static function pageTemplate(string $page): ?string
    {
        $path = resource_path("markdown/pages/{$page}.md");

        return array_key_exists($page, self::PAGES) && is_file($path) ? file_get_contents($path) : null;
    }

    public function hasPage(string $page): bool
    {
        return Shop::currentId() === Shop::DEFAULT_ID
            || self::pageTemplate($page) !== null
            || $this->pageText($page) !== null;
    }

    /** Every placeholder page text may use => its value for this shop (null when not set). */
    public function placeholderValues(): array
    {
        $legal = $this->raw()['legal'];

        return [
            '{shop_name}' => $this->name(),
            '{legal_name}' => $legal['name'],
            '{legal_address}' => $legal['address'],
            '{legal_vat}' => $legal['vat'],
            '{legal_jurisdiction}' => $legal['jurisdiction'],
            '{contact_email}' => $this->supportEmail(),
            '{domain}' => Shop::current()?->primaryDomain?->domain ?? request()->getHost(),
        ];
    }

    /**
     * Placeholder => value, replaced in page text. Values not set are left as the placeholder,
     * so a missing legal detail shows up on the page instead of leaving a gap in a sentence.
     */
    public function placeholders(): array
    {
        return array_filter($this->placeholderValues(), fn ($value) => filled($value));
    }

    /** Markdown → safe HTML: raw HTML is dropped, javascript:/data: links are removed. */
    public function renderPage(string $markdown): string
    {
        return Str::markdown(strtr($markdown, $this->placeholders()), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    // --- Colours ------------------------------------------------------------------------------

    /** Black or white, whichever reads better on the given background. */
    public static function contrastColor(string $hex): string
    {
        [$r, $g, $b] = array_map(function (int $channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // Contrast with white (L=1) vs with black (L=0).
        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#000000';
    }

    /** Mix with black by $amount (0..1), for hover states. */
    public static function shade(string $hex, float $amount): string
    {
        return '#' . implode('', array_map(
            fn (int $channel) => str_pad(dechex((int) round($channel * (1 - $amount))), 2, '0', STR_PAD_LEFT),
            self::rgb($hex),
        ));
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
