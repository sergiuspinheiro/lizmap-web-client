/**
 * @module modules/PolygonFromLines.js
 * @name PolygonFromLines
 * @copyright 2026 3Liz
 * @license MPL-2.0
 * @description Build polygons from the lines that enclose an area: the user clicks inside
 * the area and gets the polygon whose boundaries are the lines (like a "fill" tool).
 *
 * The lines are GeoJSON features in the map projection (line strings and polygon boundaries).
 * The steps are:
 * 1. the free ends of the lines are snapped to the closest vertex or segment of the other
 *    lines, within the tolerance (only the ends move, the other vertices are kept);
 * 2. the lines are noded (union), so that the lines crossing without a common vertex are split;
 * 3. the noded lines are polygonized;
 * 4. the smallest polygon containing the clicked point is chosen.
 */

import GeometryFactory from 'jsts/org/locationtech/jts/geom/GeometryFactory.js';
import Coordinate from 'jsts/org/locationtech/jts/geom/Coordinate.js';
import UnaryUnionOp from 'jsts/org/locationtech/jts/operation/union/UnaryUnionOp.js';
import Polygonizer from 'jsts/org/locationtech/jts/operation/polygonize/Polygonizer.js';

/**
 * Collect the lines of a GeoJSON geometry: line strings and the rings of the polygons
 * @param {object}     geometry - GeoJSON geometry
 * @param {number[][][]} lines  - the lines found, updated
 */
function collectLines(geometry, lines) {
    if (!geometry) {
        return;
    }
    switch (geometry.type) {
        case 'LineString':
            lines.push(geometry.coordinates);
            break;
        case 'MultiLineString':
        case 'Polygon':
            lines.push(...geometry.coordinates);
            break;
        case 'MultiPolygon':
            for (const polygon of geometry.coordinates) {
                lines.push(...polygon);
            }
            break;
        case 'GeometryCollection':
            for (const child of geometry.geometries || []) {
                collectLines(child, lines);
            }
            break;
    }
}

/**
 * The lines of GeoJSON features, in 2D, without consecutive duplicated vertices
 * @param {object[]} features - GeoJSON features (or geometries)
 * @returns {number[][][]} lines with at least 2 distinct vertices
 */
export function linesFromFeatures(features) {
    const raw = [];
    for (const feature of features || []) {
        collectLines(feature?.geometry !== undefined ? feature.geometry : feature, raw);
    }
    const lines = [];
    for (const coordinates of raw) {
        const line = [];
        for (const c of coordinates || []) {
            if (!Array.isArray(c) || !Number.isFinite(c[0]) || !Number.isFinite(c[1])) {
                continue;
            }
            const last = line[line.length - 1];
            if (!last || last[0] !== c[0] || last[1] !== c[1]) {
                line.push([c[0], c[1]]);
            }
        }
        if (line.length >= 2) {
            lines.push(line);
        }
    }
    return lines;
}

/**
 * Closest point of a segment
 * @param {number[]} p - point
 * @param {number[]} a - start of the segment
 * @param {number[]} b - end of the segment
 * @returns {{point: number[], t: number, distance: number}} closest point, its position on the segment (0 to 1) and distance
 */
function closestOnSegment(p, a, b) {
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    const length2 = dx * dx + dy * dy;
    let t = length2 === 0 ? 0 : ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / length2;
    t = Math.max(0, Math.min(1, t));
    const point = [a[0] + t * dx, a[1] + t * dy];
    return { point, t, distance: Math.hypot(p[0] - point[0], p[1] - point[1]) };
}

/**
 * Extent of a line, enlarged by a distance
 * @param {number[][]} line     - the line
 * @param {number}     distance - enlargement
 * @returns {number[]} [minX, minY, maxX, maxY]
 */
function lineExtent(line, distance = 0) {
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (const [x, y] of line) {
        minX = Math.min(minX, x);
        minY = Math.min(minY, y);
        maxX = Math.max(maxX, x);
        maxY = Math.max(maxY, y);
    }
    return [minX - distance, minY - distance, maxX + distance, maxY + distance];
}

/**
 * Intersection of two infinite lines, each given by two points
 * @param {number[]} a1 - a point of the first line
 * @param {number[]} a2 - another point of the first line
 * @param {number[]} b1 - a point of the second line
 * @param {number[]} b2 - another point of the second line
 * @returns {null|number[]} the intersection, null if the lines are parallel
 */
function lineIntersection(a1, a2, b1, b2) {
    const dax = a2[0] - a1[0];
    const day = a2[1] - a1[1];
    const dbx = b2[0] - b1[0];
    const dby = b2[1] - b1[1];
    const denominator = dax * dby - day * dbx;
    const length = Math.hypot(dax, day) * Math.hypot(dbx, dby);
    // parallel or almost parallel (less than about 0.5 degree)
    if (length === 0 || Math.abs(denominator) < length * 0.01) {
        return null;
    }
    const t = ((b1[0] - a1[0]) * dby - (b1[1] - a1[1]) * dbx) / denominator;
    return [a1[0] + t * dax, a1[1] + t * day];
}

/**
 * Snap the free ends of the lines to the other lines.
 *
 * Each end of a line that is not closed is moved to the closest vertex of the lines within
 * the tolerance or, if there is none, to the closest point of a segment; that point is then
 * inserted as a vertex of the segment, so that the lines share the vertex when they are noded.
 * An end already on a line is not moved. The other vertices are never moved.
 * When two free ends are close, both are moved to the intersection of their last segments
 * (a corner) if it is within the tolerance of both; otherwise the end is moved to the other one.
 * @param {number[][][]} lines     - the lines (not modified)
 * @param {number}       tolerance - maximum distance, in the units of the coordinates
 * @returns {number[][][]} the snapped lines
 */
export function snapLineEnds(lines, tolerance) {
    const result = lines.map(line => line.map(c => c.slice(0, 2)));
    if (!(tolerance > 0)) {
        return result;
    }
    // vertices inserted in the segments: key `${lineIndex}:${segmentIndex}` => [{t, point}]
    const insertions = new Map();
    const extents = result.map(line => lineExtent(line, tolerance));
    // free ends of the lines => the vertex next to them
    const freeEnds = new Map();
    for (const line of result) {
        const first = line[0];
        const last = line[line.length - 1];
        if (first[0] !== last[0] || first[1] !== last[1]) {
            freeEnds.set(first, line[1]);
            freeEnds.set(last, line[line.length - 2]);
        }
    }

    const snapEnd = (lineIndex, vertexIndex) => {
        const line = result[lineIndex];
        const end = line[vertexIndex];
        // segments of the line itself that touch this end are skipped
        const adjacent = vertexIndex === 0 ? 0 : line.length - 2;
        let bestVertex = null;
        let bestSegment = null;
        for (let i = 0; i < result.length; i++) {
            const extent = extents[i];
            if (end[0] < extent[0] || end[0] > extent[2] || end[1] < extent[1] || end[1] > extent[3]) {
                continue;
            }
            const other = result[i];
            for (let j = 0; j < other.length - 1; j++) {
                if (i === lineIndex && j === adjacent) {
                    continue;
                }
                const found = closestOnSegment(end, other[j], other[j + 1]);
                if (found.distance === 0) {
                    // already on a line
                    return;
                }
                if (found.distance > tolerance) {
                    continue;
                }
                for (const vertex of [other[j], other[j + 1]]) {
                    if (vertex === end) {
                        continue;
                    }
                    const distance = Math.hypot(end[0] - vertex[0], end[1] - vertex[1]);
                    if (distance <= tolerance && (!bestVertex || distance < bestVertex.distance)) {
                        bestVertex = { point: vertex, distance };
                    }
                }
                if (!bestSegment || found.distance < bestSegment.distance) {
                    bestSegment = { ...found, lineIndex: i, segmentIndex: j };
                }
            }
        }
        if (bestVertex) {
            const vertex = bestVertex.point;
            const corner = freeEnds.has(vertex)
                ? lineIntersection(freeEnds.get(end), end, freeEnds.get(vertex), vertex)
                : null;
            if (corner
                && Math.hypot(corner[0] - end[0], corner[1] - end[1]) <= tolerance
                && Math.hypot(corner[0] - vertex[0], corner[1] - vertex[1]) <= tolerance) {
                // both ends are extended (or trimmed) to the corner
                end[0] = vertex[0] = corner[0];
                end[1] = vertex[1] = corner[1];
            } else {
                end[0] = vertex[0];
                end[1] = vertex[1];
            }
        } else if (bestSegment) {
            end[0] = bestSegment.point[0];
            end[1] = bestSegment.point[1];
            const key = `${bestSegment.lineIndex}:${bestSegment.segmentIndex}`;
            if (!insertions.has(key)) {
                insertions.set(key, []);
            }
            insertions.get(key).push({ t: bestSegment.t, point: bestSegment.point.slice() });
        }
    };

    for (let i = 0; i < result.length; i++) {
        const line = result[i];
        const first = line[0];
        const last = line[line.length - 1];
        if (first[0] === last[0] && first[1] === last[1]) {
            continue;
        }
        snapEnd(i, 0);
        snapEnd(i, line.length - 1);
    }

    if (insertions.size === 0) {
        return result;
    }
    return result.map((line, i) => {
        const inserted = [line[0]];
        for (let j = 0; j < line.length - 1; j++) {
            const points = (insertions.get(`${i}:${j}`) || []).sort((a, b) => a.t - b.t);
            for (const { point } of points) {
                const previous = inserted[inserted.length - 1];
                if (previous[0] !== point[0] || previous[1] !== point[1]) {
                    inserted.push(point);
                }
            }
            const next = line[j + 1];
            const previous = inserted[inserted.length - 1];
            if (previous[0] !== next[0] || previous[1] !== next[1]) {
                inserted.push(next);
            }
        }
        return inserted;
    }).filter(line => line.length >= 2);
}

/**
 * Coordinates of a jsts line string
 * @param {object} lineString - jsts line string
 * @returns {number[][]} the coordinates
 */
function ringCoordinates(lineString) {
    return lineString.getCoordinates().map(c => [c.x, c.y]);
}

/**
 * Signed area of a ring
 * @param {number[][]} ring - closed ring
 * @returns {number} the area (positive or negative depending on the orientation)
 */
function ringArea(ring) {
    let area = 0;
    for (let i = 0; i < ring.length - 1; i++) {
        area += ring[i][0] * ring[i + 1][1] - ring[i + 1][0] * ring[i][1];
    }
    return area / 2;
}

/**
 * Is the point inside the ring (ray casting; a point on the boundary is inside)
 * @param {number[]}   point - the point
 * @param {number[][]} ring  - closed ring
 * @returns {boolean} the point is inside
 */
function inRing(point, ring) {
    const [x, y] = point;
    let inside = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const [xi, yi] = ring[i];
        const [xj, yj] = ring[j];
        if (closestOnSegment(point, ring[i], ring[j]).distance === 0) {
            return true;
        }
        if ((yi > y) !== (yj > y) && x < (xj - xi) * (y - yi) / (yj - yi) + xi) {
            inside = !inside;
        }
    }
    return inside;
}

/**
 * A polygon built from the lines
 * @typedef {object} BuiltPolygon
 * @property {number[][][]} coordinates - GeoJSON polygon coordinates (exterior ring, then the holes)
 * @property {number}       area        - area, in square units of the coordinates
 * @property {number[]}     extent      - [minX, minY, maxX, maxY]
 */

/**
 * Clip a segment to an extent (Liang-Barsky)
 * @param {number[]} a      - start of the segment
 * @param {number[]} b      - end of the segment
 * @param {number[]} extent - [minX, minY, maxX, maxY]
 * @returns {null|number[][]} the part of the segment inside the extent
 */
function clipSegment(a, b, extent) {
    const dx = b[0] - a[0];
    const dy = b[1] - a[1];
    let t0 = 0;
    let t1 = 1;
    const checks = [
        [-dx, a[0] - extent[0]],
        [dx, extent[2] - a[0]],
        [-dy, a[1] - extent[1]],
        [dy, extent[3] - a[1]],
    ];
    for (const [p, q] of checks) {
        if (p === 0) {
            if (q < 0) {
                return null;
            }
            continue;
        }
        const r = q / p;
        if (p < 0) {
            if (r > t1) {
                return null;
            }
            t0 = Math.max(t0, r);
        } else {
            if (r < t0) {
                return null;
            }
            t1 = Math.min(t1, r);
        }
    }
    const start = t0 === 0 ? a : [a[0] + t0 * dx, a[1] + t0 * dy];
    const end = t1 === 1 ? b : [a[0] + t1 * dx, a[1] + t1 * dy];
    return [start, end];
}

/**
 * Clip lines to an extent
 * @param {number[][][]} lines  - the lines
 * @param {number[]}     extent - [minX, minY, maxX, maxY]
 * @returns {number[][][]} the parts of the lines inside the extent
 */
export function clipLines(lines, extent) {
    const result = [];
    for (const line of lines) {
        const e = lineExtent(line);
        if (e[2] < extent[0] || e[0] > extent[2] || e[3] < extent[1] || e[1] > extent[3]) {
            continue;
        }
        if (e[0] >= extent[0] && e[2] <= extent[2] && e[1] >= extent[1] && e[3] <= extent[3]) {
            result.push(line);
            continue;
        }
        let part = [];
        for (let i = 0; i < line.length - 1; i++) {
            const clipped = clipSegment(line[i], line[i + 1], extent);
            if (!clipped) {
                if (part.length >= 2) {
                    result.push(part);
                }
                part = [];
                continue;
            }
            const last = part[part.length - 1];
            if (!last || last[0] !== clipped[0][0] || last[1] !== clipped[0][1]) {
                if (part.length >= 2) {
                    result.push(part);
                }
                part = [clipped[0]];
            }
            if (clipped[1][0] !== clipped[0][0] || clipped[1][1] !== clipped[0][1]) {
                part.push(clipped[1]);
            }
        }
        if (part.length >= 2) {
            result.push(part);
        }
    }
    return result;
}

/**
 * Polygonize lines
 * @param {number[][][]} lines - the lines, already snapped
 * @returns {BuiltPolygon[]} the polygons
 */
function polygonize(lines) {
    if (lines.length === 0) {
        return [];
    }
    const factory = new GeometryFactory();
    const lineStrings = lines.map(line => factory.createLineString(line.map(c => new Coordinate(c[0], c[1]))));
    const noded = UnaryUnionOp.union(factory.createMultiLineString(lineStrings));
    const polygonizer = new Polygonizer();
    polygonizer.add(noded);
    const polygons = [];
    for (const polygon of polygonizer.getPolygons().toArray()) {
        const exterior = ringCoordinates(polygon.getExteriorRing());
        const holes = [];
        for (let i = 0; i < polygon.getNumInteriorRing(); i++) {
            holes.push(ringCoordinates(polygon.getInteriorRingN(i)));
        }
        const area = Math.abs(ringArea(exterior)) - holes.reduce((sum, hole) => sum + Math.abs(ringArea(hole)), 0);
        if (area <= 0) {
            continue;
        }
        polygons.push({ coordinates: [exterior, ...holes], area, extent: lineExtent(exterior) });
    }
    return polygons;
}

/**
 * All the polygons enclosed by the lines
 * @param {object[]} features  - GeoJSON features (or geometries) with lines or polygons, in one projection
 * @param {number}   tolerance - distance to close the gaps at the ends of the lines, in the units of the coordinates
 * @returns {BuiltPolygon[]} the polygons
 */
export function polygonsFromLines(features, tolerance = 0) {
    return polygonize(snapLineEnds(linesFromFeatures(features), tolerance));
}

/**
 * Index of the smallest polygon containing the point
 * @param {BuiltPolygon[]} polygons - the polygons
 * @param {number[]}       point    - the point
 * @returns {number} the index, -1 if no polygon contains the point
 */
export function smallestPolygonContaining(polygons, point) {
    let best = -1;
    for (let i = 0; i < polygons.length; i++) {
        const { coordinates, area, extent } = polygons[i];
        if (point[0] < extent[0] || point[0] > extent[2] || point[1] < extent[1] || point[1] > extent[3]) {
            continue;
        }
        if (!inRing(point, coordinates[0])) {
            continue;
        }
        // the point must not be inside a hole (on the boundary of a hole is still in the polygon)
        const inHole = coordinates.slice(1).some(hole => inRing(point, hole)
            && !hole.some((c, j) => j > 0 && closestOnSegment(point, hole[j - 1], c).distance === 0));
        if (inHole) {
            continue;
        }
        if (best === -1 || area < polygons[best].area) {
            best = i;
        }
    }
    return best;
}

/**
 * The polygon enclosed by the lines around a point
 * @param {object[]} features  - GeoJSON features (or geometries) with lines or polygons, in one projection
 * @param {number[]} point     - the clicked point, in the same projection
 * @param {object}   [options] - options
 * @param {number}   [options.tolerance] - distance to close the gaps at the ends of the lines
 * @param {number[]} [options.extent]    - extent of the area where the lines were fetched: when the polygon
 *                                         reaches its border, some lines may be missing and the polygon may be too big
 * @returns {null|{coordinates: number[][][], area: number, extent: number[], touchesExtent: boolean}} the polygon
 *          (GeoJSON coordinates), or null if the point is not inside an area closed by the lines
 */
export function polygonAtPoint(features, point, options = {}) {
    const tolerance = options.tolerance || 0;
    const lines = snapLineEnds(linesFromFeatures(features), tolerance);
    if (lines.length === 0) {
        return null;
    }
    const full = lines.map(line => lineExtent(line)).reduce((a, b) => [
        Math.min(a[0], b[0]), Math.min(a[1], b[1]), Math.max(a[2], b[2]), Math.max(a[3], b[3]),
    ]);
    if (point[0] < full[0] || point[0] > full[2] || point[1] < full[1] || point[1] > full[3]) {
        return null;
    }

    // Only the lines around the point are polygonized, in a window that grows until it holds
    // the whole polygon: a polygon inside the window does not depend on the lines outside it.
    const size = Math.max(full[2] - full[0], full[3] - full[1]);
    let half = Math.max(size / 64, tolerance * 4, Number.EPSILON);
    let polygon = null;
    for (;;) {
        const window = [point[0] - half, point[1] - half, point[0] + half, point[1] + half];
        const coversAll = window[0] <= full[0] && window[1] <= full[1] && window[2] >= full[2] && window[3] >= full[3];
        const polygons = polygonize(coversAll ? lines : clipLines(lines, window));
        const index = smallestPolygonContaining(polygons, point);
        if (index !== -1) {
            const e = polygons[index].extent;
            if (coversAll || (e[0] > window[0] && e[1] > window[1] && e[2] < window[2] && e[3] < window[3])) {
                polygon = polygons[index];
                break;
            }
        }
        if (coversAll) {
            break;
        }
        half *= 2;
    }
    if (!polygon) {
        return null;
    }

    let touchesExtent = false;
    if (Array.isArray(options.extent) && options.extent.length === 4) {
        const [minX, minY, maxX, maxY] = options.extent;
        const e = polygon.extent;
        touchesExtent = e[0] <= minX + tolerance || e[1] <= minY + tolerance
            || e[2] >= maxX - tolerance || e[3] >= maxY - tolerance;
    }
    return { ...polygon, touchesExtent };
}

/**
 * The free ends of the lines near a point, after the snap of the ends and the noding:
 * they show where an area is not closed
 * @param {object[]} features  - GeoJSON features (or geometries) with lines or polygons, in one projection
 * @param {number[]} point     - the point, in the same projection
 * @param {object}   [options] - options
 * @param {number}   [options.tolerance] - distance to close the gaps at the ends of the lines
 * @param {number[]} [options.window]    - only the lines in this extent are used (for example the map view);
 *                                         the ends on its border are not free ends
 * @param {number}   [options.max]       - maximum number of ends, the closest to the point (default 20)
 * @returns {number[][]} the free ends, the closest first
 */
export function freeEndsNear(features, point, options = {}) {
    const tolerance = options.tolerance || 0;
    const window = Array.isArray(options.window) && options.window.length === 4 ? options.window : null;
    let lines = snapLineEnds(linesFromFeatures(features), tolerance);
    if (window) {
        lines = clipLines(lines, window);
    }
    if (lines.length === 0) {
        return [];
    }
    const factory = new GeometryFactory();
    const noded = UnaryUnionOp.union(factory.createMultiLineString(
        lines.map(line => factory.createLineString(line.map(c => new Coordinate(c[0], c[1]))))
    ));
    const ends = new Map();
    for (let i = 0; i < noded.getNumGeometries(); i++) {
        const coordinates = noded.getGeometryN(i).getCoordinates();
        if (coordinates.length < 2) {
            continue;
        }
        for (const c of [coordinates[0], coordinates[coordinates.length - 1]]) {
            const key = c.x + ',' + c.y;
            const end = ends.get(key);
            if (end) {
                end.count++;
            } else {
                ends.set(key, { point: [c.x, c.y], count: 1 });
            }
        }
    }
    const onBorder = (p) => window && (p[0] === window[0] || p[0] === window[2]
        || p[1] === window[1] || p[1] === window[3]);
    return [...ends.values()]
        .filter(end => end.count === 1 && !onBorder(end.point))
        .map(end => end.point)
        .sort((a, b) => Math.hypot(a[0] - point[0], a[1] - point[1]) - Math.hypot(b[0] - point[0], b[1] - point[1]))
        .slice(0, options.max || 20);
}
