/**
 * Room mockups shown in the product gallery (ArtworkDetails.vue).
 *
 * The artwork image (hotlinked from Pictufy) is composited client-side into the blank canvas
 * of each mockup by MockupComposite.vue — nothing is pre-rendered or stored per artwork.
 *
 * Files: public/images/mockups/gallery/<geometry>/<id>.webp        (longest side 1600px)
 *        public/images/mockups/gallery/<geometry>/<id>_thumb.webp  (longest side 240px)
 *
 * Fields:
 *  - geometry: 'vertical' | 'horizontal' | 'square' — must match the artwork's geometry.
 *  - width/height: pixel size of the main (1600px) file; used for the aspect ratio only.
 *  - corners: the canvas area as 4 points [x, y], each a fraction (0–1) of the image
 *    width/height, in order top-left, top-right, bottom-right, bottom-left.
 *    Front-facing mockups are plain rectangles; angled shots work too (perspective transform).
 *    Measure them on the inner edge of the canvas, ~1px into the frame lip rather than short of it.
 *  - shade (optional, 0–1): strength of the canvas texture/lighting overlay on the artwork.
 *    Defaults to DEFAULT_MOCKUP_SHADE; set 0 when the blank canvas has markings (e.g. a grid).
 */

export const DEFAULT_MOCKUP_SHADE = 0.35;

const BASE_PATH = '/images/mockups/gallery';

const MOCKUP_DEFINITIONS = [
    // --- Vertical ---
    { id: '0-139-black', geometry: 'vertical', width: 1280, height: 1600, corners: [[0.3344, 0.1831], [0.6727, 0.1831], [0.6727, 0.5644], [0.3344, 0.5644]] },
    { id: '0-147', geometry: 'vertical', width: 1280, height: 1600, corners: [[0.2516, 0.1181], [0.668, 0.1181], [0.668, 0.5619], [0.2516, 0.5619]] },
    { id: '0-159', geometry: 'vertical', width: 1600, height: 1600, corners: [[0.4819, 0.1638], [0.7563, 0.1638], [0.7563, 0.5513], [0.4819, 0.5513]] },
    { id: '0-54', geometry: 'vertical', width: 1440, height: 1600, corners: [[0.4313, 0.115], [0.7799, 0.115], [0.7799, 0.5056], [0.4313, 0.5056]] },
    { id: '0084-icv-wal-jpg', geometry: 'vertical', width: 1600, height: 1600, corners: [[0.3169, 0.2269], [0.6819, 0.2269], [0.6819, 0.7425], [0.3169, 0.7425]] },
    { id: 'mockup', geometry: 'vertical', width: 1600, height: 1600, corners: [[0.27, 0.1019], [0.6313, 0.1019], [0.6313, 0.5506], [0.27, 0.5506]] },

    // --- Horizontal ---
    { id: '0-109', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.3244, 0.2175], [0.7638, 0.2175], [0.7638, 0.5319], [0.3244, 0.5319]] },
    { id: '0-170', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.3006, 0.1831], [0.8031, 0.1831], [0.8031, 0.5481], [0.3006, 0.5481]] },
    { id: '0048-ch-con-jpg', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.2963, 0.2619], [0.7031, 0.2619], [0.7031, 0.5669], [0.2963, 0.5669]] },
    { id: '0054-ch-bed-png', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.2831, 0.2706], [0.7156, 0.2706], [0.7156, 0.5956], [0.2831, 0.5956]] },
    { id: 'mockup-2', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.2594, 0.1494], [0.7925, 0.1494], [0.7925, 0.5675], [0.2594, 0.5675]] },
    // Blank canvas carries a grid template, so no texture overlay.
    { id: 'artwithframe-mockup-52-3', geometry: 'horizontal', width: 1600, height: 1600, corners: [[0.4981, 0.2431], [0.9031, 0.2431], [0.9031, 0.5269], [0.4981, 0.5269]], shade: 0 },

    // --- Square ---
    { id: '0-64', geometry: 'square', width: 1600, height: 1547, corners: [[0.3388, 0.1784], [0.6556, 0.1784], [0.6556, 0.5055], [0.3388, 0.5055]] },
    { id: '0020-sc-hal01-png', geometry: 'square', width: 1422, height: 1600, corners: [[0.346, 0.3631], [0.654, 0.3631], [0.654, 0.6381], [0.346, 0.6381]] },
    { id: '0068-sc-bed-png', geometry: 'square', width: 1600, height: 1600, corners: [[0.3494, 0.1506], [0.76, 0.1506], [0.76, 0.5619], [0.3494, 0.5619]] },
    { id: '0072-sc-din-png', geometry: 'square', width: 1600, height: 1600, corners: [[0.1463, 0.2531], [0.6063, 0.2531], [0.6063, 0.7131], [0.1463, 0.7131]] },
];

export const MOCKUPS = MOCKUP_DEFINITIONS.map((mockup) => ({
    ...mockup,
    src: `${BASE_PATH}/${mockup.geometry}/${mockup.id}.webp`,
    thumb: `${BASE_PATH}/${mockup.geometry}/${mockup.id}_thumb.webp`,
}));

export function mockupsForGeometry(geometry) {
    return MOCKUPS.filter((mockup) => mockup.geometry === geometry);
}
