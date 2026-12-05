<?php

namespace App\Services;

/**
 * The current shop's homepage trust icons, client logos and section headings
 * (edited in Dashboard > Settings > Homepage Design, Admin\HomepageSectionsController).
 *
 * Each is a setting of the shop. Shop 1's client logos and lists heading were seeded by
 * 2026_12_08_100000_seed_original_shop_homepage_sections; the other defaults are today's values.
 */
class HomepageSections
{
    public const TRUST_ICONS = 'trust_icons';

    public const CLIENT_LOGOS = 'client_logos';

    public const CLIENTS_TITLE = 'clients_title';

    public const LISTS_TITLE = 'lists_title';

    public const MAX_TRUST_ICONS = 8;

    public const MAX_CLIENT_LOGOS = 24;

    /** Uploads go to the public disk under this folder + the shop id. */
    public const UPLOAD_DIR = 'homepage';

    public function __construct(private SettingsService $settings)
    {
    }

    /** The icons every shop starts with (generic images, also offered in the editor). */
    public static function defaultTrustIcons(): array
    {
        return [
            ['image' => '/images/trust_icons/pinakothiki_Secure%20Payments.webp?v=2', 'text' => 'Secure Payments'],
            ['image' => '/images/trust_icons/pinakothiki_Unique%20Handcrafted%20Artwork.webp?v=2', 'text' => 'Unique Handcrafted Artwork'],
            ['image' => '/images/trust_icons/pinakothiki_Made%20in%20Greece.webp?v=2', 'text' => 'Made in Greece'],
            ['image' => '/images/trust_icons/pinakothiki_Free%20Shipping.webp?v=2', 'text' => 'Free Shipping'],
        ];
    }

    /** Built-in icon images any shop may pick: [image, label]. */
    public static function iconLibrary(): array
    {
        return array_map(
            fn (array $icon) => ['image' => $icon['image'], 'label' => $icon['text']],
            self::defaultTrustIcons(),
        );
    }

    /** @return list<array{image: string, text: string}> */
    public function trustIcons(): array
    {
        return $this->items(self::TRUST_ICONS, self::defaultTrustIcons(), ['image', 'text']);
    }

    /** @return list<array{image: string, name: string, url: ?string}> */
    public function clientLogos(): array
    {
        return $this->items(self::CLIENT_LOGOS, [], ['image', 'name', 'url']);
    }

    public function clientsTitle(): ?string
    {
        return $this->settings->get(self::CLIENTS_TITLE, 'Clients and Projects');
    }

    /** Above the curated lists; empty hides the heading. */
    public function listsTitle(): ?string
    {
        return $this->settings->get(self::LISTS_TITLE, 'Curated Collections');
    }

    /** Props of the storefront homepage. */
    public function forHomepage(): array
    {
        return [
            'trustIcons' => $this->trustIcons(),
            'clients' => ['title' => $this->clientsTitle(), 'items' => $this->clientLogos()],
            'listsTitle' => $this->listsTitle(),
        ];
    }

    /** Images a saved item may keep without a new upload: the library (icons only) and its own. */
    public function allowedImages(string $section): array
    {
        $stored = $section === self::TRUST_ICONS ? $this->trustIcons() : $this->clientLogos();
        $library = $section === self::TRUST_ICONS ? array_column(self::iconLibrary(), 'image') : [];

        return array_values(array_unique([...$library, ...array_column($stored, 'image')]));
    }

    public function saveTrustIcons(array $items): void
    {
        $this->settings->set(self::TRUST_ICONS, array_values($items), 'json');
    }

    public function saveClients(?string $title, array $items): void
    {
        $this->settings->set(self::CLIENTS_TITLE, $title);
        $this->settings->set(self::CLIENT_LOGOS, array_values($items), 'json');
    }

    /** A stored list with only the known fields (and every field present). */
    private function items(string $key, array $default, array $fields): array
    {
        $items = $this->settings->get($key, $default);

        if (! is_array($items)) {
            return $default;
        }

        return array_values(array_map(
            fn ($item) => collect($fields)->mapWithKeys(fn ($field) => [$field => is_array($item) ? ($item[$field] ?? null) : null])->all(),
            array_filter($items, fn ($item) => is_array($item) && ! empty($item['image'])),
        ));
    }
}
