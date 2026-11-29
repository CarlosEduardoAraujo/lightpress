/**
 * Smart Tiling & Feather Blending for client-side Super-Resolution.
 * Pure ES module (works in Web Workers, browsers, and Node.js tests).
 */

/**
 * Computes a grid of overlapping tiles covering a (width x height) image.
 *
 * @param {number} width
 * @param {number} height
 * @param {number} [tileSize=256]
 * @param {number} [overlap=24]
 * @returns {Array<{x: number, y: number, w: number, h: number}>}
 */
export function computeTileGrid(width, height, tileSize = 256, overlap = 24) {
    if (width <= 0 || height <= 0) return [];
    const safeOverlap = Math.min(overlap, Math.floor(tileSize / 4));
    const stride = Math.max(1, tileSize - safeOverlap);

    const xs = [];
    if (width <= tileSize) {
        xs.push(0);
    } else {
        for (let x = 0; x < width; x += stride) {
            const clampedX = Math.min(x, width - tileSize);
            if (xs.length === 0 || xs[xs.length - 1] !== clampedX) {
                xs.push(clampedX);
            }
            if (clampedX + tileSize >= width) break;
        }
    }

    const ys = [];
    if (height <= tileSize) {
        ys.push(0);
    } else {
        for (let y = 0; y < height; y += stride) {
            const clampedY = Math.min(y, height - tileSize);
            if (ys.length === 0 || ys[ys.length - 1] !== clampedY) {
                ys.push(clampedY);
            }
            if (clampedY + tileSize >= height) break;
        }
    }

    const tiles = [];
    for (const y of ys) {
        const h = Math.min(tileSize, height - y);
        for (const x of xs) {
            const w = Math.min(tileSize, width - x);
            tiles.push({ x, y, w, h });
        }
    }
    return tiles;
}

/**
 * Extracts a rectangular region from RGBA data into an NCHW Float32Array [3, h, w] normalized to [0, 1].
 *
 * @param {Uint8ClampedArray|Uint8Array} rgba
 * @param {number} imgWidth
 * @param {number} x
 * @param {number} y
 * @param {number} w
 * @param {number} h
 * @returns {Float32Array}
 */
export function extractTileCHW(rgba, imgWidth, x, y, w, h) {
    const planeSize = w * h;
    const chw = new Float32Array(3 * planeSize);
    const inv255 = 1 / 255;

    for (let row = 0; row < h; row++) {
        const srcRowOffset = ((y + row) * imgWidth + x) * 4;
        const dstRowOffset = row * w;
        for (let col = 0; col < w; col++) {
            const srcIdx = srcRowOffset + col * 4;
            const dstIdx = dstRowOffset + col;
            chw[dstIdx] = rgba[srcIdx] * inv255;
            chw[planeSize + dstIdx] = rgba[srcIdx + 1] * inv255;
            chw[2 * planeSize + dstIdx] = rgba[srcIdx + 2] * inv255;
        }
    }
    return chw;
}

/**
 * Accumulates an upscaled CHW Float32Array tile into weighted RGB float buffers
 * using linear feathering along overlapping borders.
 */
export class WeightedImageAccumulator {
    /**
     * @param {number} outWidth
     * @param {number} outHeight
     * @param {number} scale
     * @param {number} [overlap=24]
     */
    constructor(outWidth, outHeight, scale, overlap = 24) {
        this.outWidth = outWidth;
        this.outHeight = outHeight;
        this.scale = scale;
        this.featherPx = Math.max(1, overlap * scale);
        const total = outWidth * outHeight;
        this.r = new Float32Array(total);
        this.g = new Float32Array(total);
        this.b = new Float32Array(total);
        this.w = new Float32Array(total);
    }

    /**
     * @param {Float32Array} chw - [3, tileOutH, tileOutW] in [0, 1]
     * @param {number} inX
     * @param {number} inY
     * @param {number} inW
     * @param {number} inH
     */
    addTile(chw, inX, inY, inW, inH) {
        const s = this.scale;
        const outX = inX * s;
        const outY = inY * s;
        const tileOutW = inW * s;
        const tileOutH = inH * s;
        const planeSize = tileOutW * tileOutH;

        const hasLeft = outX > 0;
        const hasTop = outY > 0;
        const hasRight = outX + tileOutW < this.outWidth;
        const hasBottom = outY + tileOutH < this.outHeight;
        const feather = this.featherPx;

        // Precompute 1D horizontal weights
        const wx = new Float32Array(tileOutW);
        for (let col = 0; col < tileOutW; col++) {
            let weight = 1;
            if (hasLeft && col < feather) {
                weight = Math.min(weight, (col + 1) / (feather + 1));
            }
            if (hasRight && col >= tileOutW - feather) {
                weight = Math.min(weight, (tileOutW - col) / (feather + 1));
            }
            wx[col] = weight;
        }

        for (let row = 0; row < tileOutH; row++) {
            let wy = 1;
            if (hasTop && row < feather) {
                wy = Math.min(wy, (row + 1) / (feather + 1));
            }
            if (hasBottom && row >= tileOutH - feather) {
                wy = Math.min(wy, (tileOutH - row) / (feather + 1));
            }

            const dstRowOffset = (outY + row) * this.outWidth + outX;
            const srcRowOffset = row * tileOutW;

            for (let col = 0; col < tileOutW; col++) {
                const weight = wx[col] * wy;
                const srcIdx = srcRowOffset + col;
                const dstIdx = dstRowOffset + col;

                const cr = Math.min(1, Math.max(0, chw[srcIdx])) * 255;
                const cg = Math.min(1, Math.max(0, chw[planeSize + srcIdx])) * 255;
                const cb = Math.min(1, Math.max(0, chw[2 * planeSize + srcIdx])) * 255;

                this.r[dstIdx] += cr * weight;
                this.g[dstIdx] += cg * weight;
                this.b[dstIdx] += cb * weight;
                this.w[dstIdx] += weight;
            }
        }
    }

    /**
     * Finalizes the accumulated buffers into a tightly packed RGBA Uint8ClampedArray.
     *
     * @param {Uint8ClampedArray|Uint8Array|null} [alphaPlane=null]
     * @returns {Uint8ClampedArray}
     */
    toRGBA(alphaPlane = null) {
        const total = this.outWidth * this.outHeight;
        const rgba = new Uint8ClampedArray(total * 4);
        for (let i = 0; i < total; i++) {
            const weight = this.w[i] || 1;
            const base = i * 4;
            rgba[base] = Math.round(this.r[i] / weight);
            rgba[base + 1] = Math.round(this.g[i] / weight);
            rgba[base + 2] = Math.round(this.b[i] / weight);
            rgba[base + 3] = alphaPlane ? alphaPlane[i] : 255;
        }
        return rgba;
    }
}
