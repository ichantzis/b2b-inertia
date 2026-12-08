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

    public function test_weight_ranges_come_from_the_axes(): void
    {
        $this->assertSame([100, 900], ShopFonts::weightRange('inter'));
        $this->assertSame([300, 800], ShopFonts::weightRange('fira-sans')); // a list of weights
        $this->assertSame([400, 800], ShopFonts::weightRange('eb-garamond'));
        $this->assertSame([400, 400], ShopFonts::weightRange('gfs-didot')); // no axes

        foreach (array_keys(ShopFonts::FONTS) as $key) {
            [$min, $max] = ShopFonts::weightRange($key);
            $this->assertLessThanOrEqual(ShopFonts::DEFAULT_HEADING_WEIGHT, $min, "{$key} has no Regular");
            $this->assertGreaterThanOrEqual(ShopFonts::DEFAULT_HEADING_WEIGHT, $max, "{$key} has no Regular");
        }
    }

    public function test_a_weight_the_font_lacks_becomes_its_nearest(): void
    {
        $this->assertSame(300, ShopFonts::effectiveWeight('inter', 300));
        $this->assertSame(400, ShopFonts::effectiveWeight('eb-garamond', 300));
        $this->assertSame(400, ShopFonts::effectiveWeight('gfs-didot', 700));
        $this->assertSame(700, ShopFonts::effectiveWeight('comfortaa', 700));
    }

    public function test_the_standard_text_size_is_todays(): void
    {
        $this->assertSame('14px', ShopFonts::rootSize(null));
        $this->assertSame('14px', ShopFonts::rootSize('nope'));
        $this->assertSame('15px', ShopFonts::rootSize('large'));
    }

    public function test_only_changed_weights_and_sizes_are_printed(): void
    {
        $this->assertSame([], ShopFonts::cssOverrides(['body_weight' => 300, 'heading_weight' => 400, 'root_size' => '14px']));
        $this->assertSame(
            ['--body-font-weight' => 500, '--heading-font-weight' => 700, '--root-font-size' => '15px'],
            ShopFonts::cssOverrides(['body_weight' => 500, 'heading_weight' => 700, 'root_size' => '15px'])
        );
        // Anything but our own sizes is never printed.
        $this->assertSame([], ShopFonts::cssOverrides(['root_size' => '15px;}body{display:none']));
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
