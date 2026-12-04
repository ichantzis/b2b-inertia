<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\ShopBranding;
use Inertia\Inertia;
use Inertia\Response;

/**
 * About, Collaborate and the policy pages. Each shop may write its own text (Dashboard >
 * Settings > Pages); otherwise shop 1 shows its original page and other shops a template.
 */
class PageController extends Controller
{
    public function show(ShopBranding $branding, string $page): Response
    {
        abort_unless(array_key_exists($page, ShopBranding::PAGES), 404);

        $markdown = $branding->pageText($page);

        if ($markdown === null && Shop::currentId() === Shop::DEFAULT_ID) {
            return Inertia::render(ShopBranding::ORIGINAL_PAGES[$page]);
        }

        $markdown ??= ShopBranding::pageTemplate($page);
        abort_if($markdown === null, 404);

        return Inertia::render('ContentPage', [
            'page' => $page,
            'title' => ShopBranding::PAGES[$page],
            'html' => $branding->renderPage($markdown),
        ]);
    }
}
