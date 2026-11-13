/**
 * CSS `matrix3d` that maps an element of size width × height (with `transform-origin: 0 0`)
 * onto an arbitrary quadrilateral — a projective (perspective) transform.
 *
 * Uses the closed-form unit-square → quad mapping (Heckbert, "Fundamentals of Texture Mapping"),
 * scaled by 1/width, 1/height so it applies to the element's own pixel coordinates.
 * For a rectangle or parallelogram the perspective terms are 0 and it reduces to scale + translate.
 *
 * @param {number} width   element width in px
 * @param {number} height  element height in px
 * @param {number[][]} quad  target corners in px: [[x,y] top-left, top-right, bottom-right, bottom-left]
 * @returns {string} e.g. 'matrix3d(...)'
 */
export function quadToMatrix3d(width, height, quad) {
    const [[x0, y0], [x1, y1], [x2, y2], [x3, y3]] = quad;

    const dx1 = x1 - x2;
    const dx2 = x3 - x2;
    const dx3 = x0 - x1 + x2 - x3;
    const dy1 = y1 - y2;
    const dy2 = y3 - y2;
    const dy3 = y0 - y1 + y2 - y3;

    const den = dx1 * dy2 - dx2 * dy1;
    const g = den === 0 ? 0 : (dx3 * dy2 - dx2 * dy3) / den;
    const h = den === 0 ? 0 : (dx1 * dy3 - dx3 * dy1) / den;

    const a = x1 - x0 + g * x1;
    const b = x3 - x0 + h * x3;
    const d = y1 - y0 + g * y1;
    const e = y3 - y0 + h * y3;

    // X = (a·u + b·v + x0) / (g·u + h·v + 1), Y = (d·u + e·v + y0) / (…), with u = x / width, v = y / height.
    // matrix3d is column-major.
    const m = [
        a / width, d / width, 0, g / width,
        b / height, e / height, 0, h / height,
        0, 0, 1, 0,
        x0, y0, 0, 1,
    ];

    return `matrix3d(${m.map((n) => +n.toFixed(10)).join(', ')})`;
}
