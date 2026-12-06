<?php

/*
|--------------------------------------------------------------------------
| Room mockups (product page gallery)
|--------------------------------------------------------------------------
|
| The Pictufy artwork is composited server-side into the blank canvas of each mockup
| (App\Services\MockupService) on first request, then served from storage as a single WebP.
|
| Source files: resources/mockups/<geometry>/<id>.webp (longest side 1600px).
|
| corners: the canvas area as [x, y] fractions (0–1) of the source image, in order
|          top-left, top-right, bottom-right, bottom-left. Measure on the inner edge of the
|          canvas, ~1px into the frame lip rather than short of it. Only front-facing
|          (axis-aligned) canvases are supported with GD; angled ones would need Imagick.
| texture: false when the blank canvas has markings (e.g. a grid) — the lighting map is then
|          blurred so only the broad light/shadow is transferred, not the markings.
|
| Bump 'version' after changing corners, shading or source files: composites and lighting
| maps are stored per version and the URL carries it, so browsers fetch the new images.
|
*/

return [

    'version' => 1,

    // Lighting transfer strength: 0 = artwork pasted flat, 1 = full canvas light/shadow/texture.
    'shading' => (float) env('MOCKUPS_SHADING', 0.85),

    'main_size' => 1600,
    'thumb_size' => 240,
    'quality' => 82,

    // Pictufy image used as input: img_medium (1000px long side) unless the canvas is larger.
    'medium_max_side' => 1000,

    'http_timeout' => 20,
    // Local Windows PHP often lacks a CA bundle (same reason PictufyService disables it).
    'verify_ssl' => (bool) env('MOCKUPS_VERIFY_SSL', env('APP_ENV') !== 'local'),

    // Generated composites older than this are deleted by `mockups:prune` (regenerated on demand).
    'prune_after_days' => 60,

    // Compositing is CPU- and memory-heavy, and the first view of an artwork asks for 4–6 at
    // once: at most this many are built at the same time across the whole site (all shops).
    // A request that finds every slot busy waits up to slot_wait_seconds, then gets a 503.
    'max_concurrent' => (int) env('MOCKUPS_MAX_CONCURRENT', 2),
    'slot_wait_seconds' => (int) env('MOCKUPS_SLOT_WAIT', 30),

    'source_path' => resource_path('mockups'),
    'storage_disk' => 'local',
    'storage_dir' => 'mockups',

    'items' => [
        // --- Vertical ---
        ['id' => '0-139-black', 'geometry' => 'vertical', 'corners' => [[0.3344, 0.1831], [0.6727, 0.1831], [0.6727, 0.5644], [0.3344, 0.5644]]],
        ['id' => '0-147', 'geometry' => 'vertical', 'corners' => [[0.2516, 0.1181], [0.668, 0.1181], [0.668, 0.5619], [0.2516, 0.5619]]],
        ['id' => '0-159', 'geometry' => 'vertical', 'corners' => [[0.4819, 0.1638], [0.7563, 0.1638], [0.7563, 0.5513], [0.4819, 0.5513]]],
        ['id' => '0-54', 'geometry' => 'vertical', 'corners' => [[0.4313, 0.115], [0.7799, 0.115], [0.7799, 0.5056], [0.4313, 0.5056]]],
        ['id' => '0084-icv-wal-jpg', 'geometry' => 'vertical', 'corners' => [[0.3169, 0.2269], [0.6819, 0.2269], [0.6819, 0.7425], [0.3169, 0.7425]]],
        ['id' => 'mockup', 'geometry' => 'vertical', 'corners' => [[0.27, 0.1019], [0.6313, 0.1019], [0.6313, 0.5506], [0.27, 0.5506]]],

        // --- Horizontal ---
        ['id' => '0-109', 'geometry' => 'horizontal', 'corners' => [[0.3244, 0.2175], [0.7638, 0.2175], [0.7638, 0.5319], [0.3244, 0.5319]]],
        ['id' => '0-170', 'geometry' => 'horizontal', 'corners' => [[0.3006, 0.1831], [0.8031, 0.1831], [0.8031, 0.5481], [0.3006, 0.5481]]],
        ['id' => '0048-ch-con-jpg', 'geometry' => 'horizontal', 'corners' => [[0.2963, 0.2619], [0.7031, 0.2619], [0.7031, 0.5669], [0.2963, 0.5669]]],
        ['id' => '0054-ch-bed-png', 'geometry' => 'horizontal', 'corners' => [[0.2831, 0.2706], [0.7156, 0.2706], [0.7156, 0.5956], [0.2831, 0.5956]]],
        ['id' => 'mockup-2', 'geometry' => 'horizontal', 'corners' => [[0.2594, 0.1494], [0.7925, 0.1494], [0.7925, 0.5675], [0.2594, 0.5675]]],
        ['id' => 'artwithframe-mockup-52-3', 'geometry' => 'horizontal', 'corners' => [[0.4981, 0.2431], [0.9031, 0.2431], [0.9031, 0.5269], [0.4981, 0.5269]], 'texture' => false],

        // --- Square ---
        ['id' => '0-64', 'geometry' => 'square', 'corners' => [[0.3388, 0.1784], [0.6556, 0.1784], [0.6556, 0.5055], [0.3388, 0.5055]]],
        ['id' => '0020-sc-hal01-png', 'geometry' => 'square', 'corners' => [[0.346, 0.3631], [0.654, 0.3631], [0.654, 0.6381], [0.346, 0.6381]]],
        ['id' => '0068-sc-bed-png', 'geometry' => 'square', 'corners' => [[0.3494, 0.1506], [0.76, 0.1506], [0.76, 0.5619], [0.3494, 0.5619]]],
        ['id' => '0072-sc-din-png', 'geometry' => 'square', 'corners' => [[0.1463, 0.2531], [0.6063, 0.2531], [0.6063, 0.7131], [0.1463, 0.7131]]],
    ],

    /*
    | Pictufy interior renders (the /artwork response's urls.interiors) shown in the gallery after
    | the room mockups: allowed interior IDs per artwork geometry, in display order.
    | Filtered server-side in ArtworkController::pictufyData(), whose result is cached per artwork
    | for 24h, so edits here reach already-cached artworks within a day.
    */
    'pictufy_interiors' => [
        'vertical' => ['31', '52', '75', '87', '94', '124', '1194', '1226', '1506', '1598'],
        'horizontal' => ['36', '86', '645', '1162', '1600', '1870'],
        'square' => ['39', '64', '129', '170', '652', '899', '1041', '1596'],
    ],

];
