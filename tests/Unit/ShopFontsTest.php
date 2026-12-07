<?php

namespace Tests\Unit;

use App\Services\ShopFonts;
use PHPUnit\Framework\TestCase;

class ShopFontsTest extends TestCase
{
    public function test_inter_alone_is_the_original_stylesheet(): void
    {
        $this->assertSame(
            'https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,100..900;1,100..900&display=swap',
            ShopFonts::stylesheetUrl([ShopFonts::DEFAULT, ShopFonts::DEFAULT])
        );
    }

    public function test_one_stylesheet_loads_each_family_once(): void
    {
        $this->assertSame(
            'https://fonts.googleapis.com/css2?family=Open+Sans:ital,wght@0,300..800;1,300..800&family=GFS+Didot&display=swap',
            ShopFonts::stylesheetUrl(['open-sans', 'gfs-didot', 'open-sans'])
        );
    }

    public function test_unknown_keys_fall_back_to_the_default(): void
    {
        $this->assertNull(ShopFonts::known('nope'));
        $this->assertNull(ShopFonts::known(null));
        $this->assertSame("'Inter', sans-serif", ShopFonts::stack('nope'));
        $this->assertSame(ShopFonts::stylesheetUrl([ShopFonts::DEFAULT]), ShopFonts::stylesheetUrl(['nope', null]));
    }

    public function test_every_font_is_safe_to_print_in_css_and_urls(): void
    {
        foreach (ShopFonts::FONTS as $key => $font) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $key);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9 ]+$/', $font['family']);
            $this->assertContains($font['fallback'], ['serif', 'sans-serif']);
            $this->assertMatchesRegularExpression('/^([a-z,]+@[0-9.,;]+)?$/', $font['axes']);
        }

        $this->assertContains(ShopFonts::DEFAULT, ShopFonts::bodyKeys());
        $this->assertNotContains('gfs-didot', ShopFonts::bodyKeys());
    }
}
