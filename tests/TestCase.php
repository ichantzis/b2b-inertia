<?php

namespace Tests;

use App\Models\Shop;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test code runs as the original shop, like the requests it makes to http://localhost.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            app(CurrentShop::class)->set(Shop::findOrFail(Shop::DEFAULT_ID));
        }
    }
}
