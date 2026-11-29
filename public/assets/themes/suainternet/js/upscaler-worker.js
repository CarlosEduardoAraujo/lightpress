const workerVersion = new URL(import.meta.url).searchParams.get('v') || String(Date.now());

const MODEL_FILES = {
    general: 'realesr-general-x4v3.onnx',
    anime: 'realesr-animevideov3-x4.onnx',
};

const CACHE_NAME = 'suainternet-upscaler-models-v1';

let ort = null;
let ortPromise = null;
let tilingPromise = null;
let baseUri = '';
let activeBackend = null;
const sessions = new Map();

function ensureTiling() {
    if (!tilingPromise) {
        tilingPromise = import(`./upscaler-tiling.js?v=${workerVersion}`);
    }
    return tilingPromise;
}

async function ensureOrt(uri) {
    if (ort) return ort;
    if (ortPromise) return ortPromise;

    baseUri = uri.replace(/\/+$/, '');
    ortPromise = (async () => {
        const ortBase = `${baseUri}/js/vendor/ort`;
        const ortModuleUrl = `${ortBase}/ort.webgpu.min.js?v=${workerVersion}`;
        const loadedOrt = await import(ortModuleUrl);

        // WordPress/standard hosts rarely send COOP/COEP headers required for SharedArrayBuffer
        if (typeof SharedArrayBuffer === 'undefined') {
            loadedOrt.env.wasm.numThreads = 1;
        }

        // Detect WebGPU availability
        let hasWebGPU = false;
        if (typeof navigator !== 'undefined' && 'gpu' in navigator) {
            try {
                const adapter = await navigator.gpu.requestAdapter();
                if (adapter) hasWebGPU = true;
            } catch {
                hasWebGPU = false;
            }
        }

        // Use explicit .js/.wasm paths so servers without .mjs MIME type mapping serve them as application/javascript
        loadedOrt.env.wasm.wasmPaths = hasWebGPU
            ? {
                  mjs: `${ortBase}/ort-wasm-simd-threaded.asyncify.js?v=${workerVersion}`,
                  wasm: `${ortBase}/ort-wasm-simd-threaded.asyncify.wasm`,
              }
            : {
                  mjs: `${ortBase}/ort-wasm-simd-threaded.js?v=${workerVersion}`,
                  wasm: `${ortBase}/ort-wasm-simd-threaded.wasm`,
              };

        ort = loadedOrt;
        activeBackend = hasWebGPU ? 'webgpu' : 'wasm';
        self.postMessage({ type: 'backend', backend: activeBackend });
        return ort;
    })();

    try {
        return await ortPromise;
    } catch (err) {
        ortPromise = null;
        throw err;
    }
}

async function fetchModelBuffer(modelKey) {
    const filename = MODEL_FILES[modelKey] || MODEL_FILES.general;
    const url = `${baseUri}/models/${filename}`;

    if (typeof caches !== 'undefined') {
        try {
            const cache = await caches.open(CACHE_NAME);
            const cached = await cache.match(url);
            if (cached) {
                return await cached.arrayBuffer();
            }
            const response = await fetch(url);
            if (!response.ok) {
                throw new Error(`Falha ao carregar modelo (${response.status})`);
            }
            await cache.put(url, response.clone());
            return await response.arrayBuffer();
        } catch {
            // Fallback to direct fetch if Cache API fails
        }
    }

    const response = await fetch(url);
    if (!response.ok) {
        throw new Error(`Falha ao carregar modelo (${response.status})`);
    }
    return await response.arrayBuffer();
}

async function getSession(modelKey) {
    if (sessions.has(modelKey)) {
        return sessions.get(modelKey);
    }

    self.postMessage({ type: 'status', stage: 'loading-model', modelKey });
    const buffer = await fetchModelBuffer(modelKey);
    const providers = activeBackend === 'webgpu' ? ['webgpu', 'wasm'] : ['wasm'];

    let session;
    try {
        session = await ort.InferenceSession.create(buffer, {
            executionProviders: providers,
            graphOptimizationLevel: 'all',
        });
    } catch (err) {
        if (activeBackend === 'webgpu') {
            activeBackend = 'wasm';
            self.postMessage({ type: 'backend', backend: 'wasm', fallbackReason: err?.message });
            session = await ort.InferenceSession.create(buffer, {
                executionProviders: ['wasm'],
                graphOptimizationLevel: 'all',
            });
        } else {
            throw err;
        }
    }

    sessions.set(modelKey, session);
    return session;
}

function detectAlpha(rgba) {
    for (let i = 3; i < rgba.length; i += 4) {
        if (rgba[i] < 255) return true;
    }
    return false;
}

function upscaleAlphaChannel(bitmap, outW, outH) {
    const canvas = new OffscreenCanvas(outW, outH);
    const ctx = canvas.getContext('2d');
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(bitmap, 0, 0, outW, outH);
    const data = ctx.getImageData(0, 0, outW, outH).data;
    const alpha = new Uint8ClampedArray(outW * outH);
    for (let i = 0; i < alpha.length; i++) {
        alpha[i] = data[i * 4 + 3];
    }
    return alpha;
}

self.onmessage = async (event) => {
    const msg = event.data;

    if (msg.type === 'init') {
        try {
            await ensureOrt(msg.baseUri);
        } catch (err) {
            self.postMessage({ type: 'init-error', error: err?.message || 'Erro ao inicializar motor IA' });
        }
        return;
    }

    if (msg.type === 'upscale') {
        const { id, bitmap, scale, modelKey, format, quality, baseUri: msgBaseUri } = msg;
        const startTime = performance.now();

        try {
            const [{ computeTileGrid, extractTileCHW, WeightedImageAccumulator }] = await Promise.all([
                ensureTiling(),
                ensureOrt(msgBaseUri || baseUri),
            ]);
            const session = await getSession(modelKey);

            const inW = bitmap.width;
            const inH = bitmap.height;

            const srcCanvas = new OffscreenCanvas(inW, inH);
            const srcCtx = srcCanvas.getContext('2d');
            srcCtx.drawImage(bitmap, 0, 0);
            const srcImageData = srcCtx.getImageData(0, 0, inW, inH);
            const srcRgba = srcImageData.data;

            const hasAlpha = detectAlpha(srcRgba);
            const tileSize = activeBackend === 'webgpu' ? 256 : 192;
            const overlap = 24;
            const tiles = computeTileGrid(inW, inH, tileSize, overlap);

            const modelScale = 4;
            const x4W = inW * modelScale;
            const x4H = inH * modelScale;
            const acc = new WeightedImageAccumulator(x4W, x4H, modelScale, overlap);

            const inputName = session.inputNames[0];
            const outputName = session.outputNames[0];

            for (let i = 0; i < tiles.length; i++) {
                const t = tiles[i];
                const chw = extractTileCHW(srcRgba, inW, t.x, t.y, t.w, t.h);
                const inputTensor = new ort.Tensor('float32', chw, [1, 3, t.h, t.w]);
                const results = await session.run({ [inputName]: inputTensor });
                const outTensor = results[outputName];
                acc.addTile(outTensor.data, t.x, t.y, t.w, t.h);

                if (typeof inputTensor.dispose === 'function') inputTensor.dispose();
                if (typeof outTensor.dispose === 'function') outTensor.dispose();

                self.postMessage({
                    type: 'progress',
                    id,
                    currentTile: i + 1,
                    totalTiles: tiles.length,
                });
            }

            const alphaPlane = hasAlpha ? upscaleAlphaChannel(bitmap, x4W, x4H) : null;
            bitmap.close();

            const x4Rgba = acc.toRGBA(alphaPlane);
            const x4Canvas = new OffscreenCanvas(x4W, x4H);
            const x4Ctx = x4Canvas.getContext('2d');
            x4Ctx.putImageData(new ImageData(x4Rgba, x4W, x4H), 0, 0);

            const targetW = scale === 2 ? inW * 2 : x4W;
            const targetH = scale === 2 ? inH * 2 : x4H;

            let outCanvas = x4Canvas;
            if (scale === 2 || format === 'jpeg') {
                outCanvas = new OffscreenCanvas(targetW, targetH);
                const outCtx = outCanvas.getContext('2d');
                if (format === 'jpeg') {
                    outCtx.fillStyle = '#FFFFFF';
                    outCtx.fillRect(0, 0, targetW, targetH);
                }
                outCtx.imageSmoothingEnabled = true;
                outCtx.imageSmoothingQuality = 'high';
                outCtx.drawImage(x4Canvas, 0, 0, targetW, targetH);
            }

            const mimeType =
                format === 'webp'
                    ? 'image/webp'
                    : format === 'jpeg'
                      ? 'image/jpeg'
                      : 'image/png';

            const blob = await outCanvas.convertToBlob({
                type: mimeType,
                quality: format === 'png' ? undefined : quality,
            });

            self.postMessage({
                type: 'done',
                id,
                blob,
                outWidth: targetW,
                outHeight: targetH,
                elapsedMs: Math.round(performance.now() - startTime),
                backend: activeBackend,
            });
        } catch (err) {
            try {
                bitmap.close();
            } catch {
                // ignore
            }
            self.postMessage({
                type: 'error',
                id,
                error: err?.message || 'Erro durante o processamento da imagem.',
            });
        }
    }
};
