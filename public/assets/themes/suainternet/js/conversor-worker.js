/**
 * SuaInternet.COM - Conversor Universal (WebP, AVIF, JPG, PNG)
 * Web Worker com OffscreenCanvas + Motor WebAssembly (@jsquash/avif, single-thread, hospedado localmente) para AVIF
 */

let avifEncodeModule = null;
let nativeAvifSupportPromise = null;

// Caminho do encoder local (mesma pasta vendor do jszip). Gerado com esbuild a partir de @jsquash/avif.
// Arquivos esperados em /assets/js/vendor/jsquash-avif/: avif-encode.js + avif_enc.wasm
const AVIF_ENCODER_PATH = './vendor/jsquash-avif/avif-encode.js';

/**
 * Carrega sob demanda o encoder WebAssembly local (sem CDN, sem CORS, sem SharedArrayBuffer).
 */
async function getAvifEncoder() {
    if (avifEncodeModule) return avifEncodeModule;

    try {
        const url = new URL(AVIF_ENCODER_PATH, self.location.href).href;
        const mod = await import(url);
        if (!mod || typeof mod.default !== 'function') {
            throw new Error('Módulo do encoder AVIF sem export default válido.');
        }
        avifEncodeModule = mod.default;
        return avifEncodeModule;
    } catch (err) {
        console.error('[Worker] Falha ao carregar o encoder AVIF local:', err);
        throw new Error('Não foi possível carregar o motor de compressão AVIF (verifique /assets/js/vendor/jsquash-avif/).');
    }
}

/**
 * Detecta UMA vez se o canvas do navegador exporta AVIF de verdade
 * (navegadores sem suporte devolvem PNG silenciosamente).
 */
function isNativeAvifSupported() {
    if (!nativeAvifSupportPromise) {
        nativeAvifSupportPromise = (async () => {
            try {
                const probe = new OffscreenCanvas(1, 1);
                probe.getContext('2d');
                const blob = await probe.convertToBlob({ type: 'image/avif', quality: 0.5 });
                return !!blob && blob.type === 'image/avif';
            } catch (e) {
                return false;
            }
        })();
    }
    return nativeAvifSupportPromise;
}

/**
 * AVIF e WebP não usam a mesma escala: AVIF 80 gera arquivos bem maiores que WebP 80.
 * Mapeia a escala da interface (0.05–1.0) para uma escala equivalente de AVIF:
 * 80% -> 56, 100% -> 90, 50% -> 35, 10% -> 7.
 */
function mapAvifQuality(uiQuality) {
    const q = Math.round(Math.min(Math.max(uiQuality, 0.05), 1.0) * 100);
    const mapped = q <= 80 ? q * 0.7 : 56 + (q - 80) * 1.7;
    return Math.min(Math.max(Math.round(mapped), 5), 90);
}

/**
 * Encapsula o chunk EXIF em um arquivo RIFF WebP gerado pelo canvas
 */
function injectExifIntoWebP(webpBuffer, exifBuffer, width, height) {
    if (!exifBuffer || exifBuffer.byteLength === 0) return webpBuffer;

    const view = new DataView(webpBuffer);
    const riff = String.fromCharCode(view.getUint8(0), view.getUint8(1), view.getUint8(2), view.getUint8(3));
    const webp = String.fromCharCode(view.getUint8(8), view.getUint8(9), view.getUint8(10), view.getUint8(11));

    if (riff !== 'RIFF' || webp !== 'WEBP') return webpBuffer;

    const firstChunkFourCC = String.fromCharCode(view.getUint8(12), view.getUint8(13), view.getUint8(14), view.getUint8(15));
    const exifLen = exifBuffer.byteLength;
    const exifPad = (exifLen % 2 === 1) ? 1 : 0;
    const exifChunkTotal = 8 + exifLen + exifPad;

    if (firstChunkFourCC === 'VP8X') {
        const flags = view.getUint8(20) | 0x08;
        const newBuf = new Uint8Array(webpBuffer.byteLength + exifChunkTotal);
        newBuf.set(new Uint8Array(webpBuffer), 0);
        newBuf[20] = flags;

        const exifOffset = webpBuffer.byteLength;
        const newView = new DataView(newBuf.buffer);
        newBuf[exifOffset] = 0x45;
        newBuf[exifOffset + 1] = 0x58;
        newBuf[exifOffset + 2] = 0x49;
        newBuf[exifOffset + 3] = 0x46;
        newView.setUint32(exifOffset + 4, exifLen, true);
        newBuf.set(new Uint8Array(exifBuffer), exifOffset + 8);
        if (exifPad) newBuf[exifOffset + 8 + exifLen] = 0;

        newView.setUint32(4, newBuf.byteLength - 8, true);
        return newBuf.buffer;
    } else {
        const vp8xChunkSize = 8 + 10;
        const imageData = new Uint8Array(webpBuffer, 12);
        const totalSize = 12 + vp8xChunkSize + imageData.byteLength + exifChunkTotal;

        const out = new Uint8Array(totalSize);
        const outView = new DataView(out.buffer);

        out.set(new Uint8Array(webpBuffer, 0, 12), 0);
        outView.setUint32(4, totalSize - 8, true);

        out[12] = 0x56; out[13] = 0x50; out[14] = 0x38; out[15] = 0x58; // 'VP8X'
        outView.setUint32(16, 10, true);
        out[20] = 0x08;
        out[21] = 0; out[22] = 0; out[23] = 0;

        const wMinus1 = Math.max(0, (width || 1) - 1);
        out[24] = wMinus1 & 0xFF;
        out[25] = (wMinus1 >> 8) & 0xFF;
        out[26] = (wMinus1 >> 16) & 0xFF;

        const hMinus1 = Math.max(0, (height || 1) - 1);
        out[27] = hMinus1 & 0xFF;
        out[28] = (hMinus1 >> 8) & 0xFF;
        out[29] = (hMinus1 >> 16) & 0xFF;

        out.set(imageData, 12 + vp8xChunkSize);

        const exifOffset = 12 + vp8xChunkSize + imageData.byteLength;
        out[exifOffset] = 0x45; out[exifOffset + 1] = 0x58; out[exifOffset + 2] = 0x49; out[exifOffset + 3] = 0x46;
        outView.setUint32(exifOffset + 4, exifLen, true);
        out.set(new Uint8Array(exifBuffer), exifOffset + 8);
        if (exifPad) out[exifOffset + 8 + exifLen] = 0;

        return out.buffer;
    }
}

/**
 * Encapsula o segmento APP1 (EXIF) em um arquivo JPEG gerado pelo canvas
 */
function injectExifIntoJpeg(jpegBuffer, exifBuffer) {
    if (!exifBuffer || exifBuffer.byteLength === 0) return jpegBuffer;
    const view = new DataView(jpegBuffer);
    if (view.byteLength < 4 || view.getUint16(0) !== 0xFFD8) return jpegBuffer;

    const app1Length = 2 + 6 + exifBuffer.byteLength;
    if (app1Length > 65535) return jpegBuffer;

    const totalLength = jpegBuffer.byteLength + 2 + app1Length;
    const out = new Uint8Array(totalLength);
    const outView = new DataView(out.buffer);

    out[0] = 0xFF;
    out[1] = 0xD8;

    out[2] = 0xFF;
    out[3] = 0xE1;
    outView.setUint16(4, app1Length, false);

    out[6] = 0x45; out[7] = 0x78; out[8] = 0x69; out[9] = 0x66; out[10] = 0x00; out[11] = 0x00;

    out.set(new Uint8Array(exifBuffer), 12);
    out.set(new Uint8Array(jpegBuffer, 2), 12 + exifBuffer.byteLength);

    return out.buffer;
}

self.onmessage = async (event) => {
    const { 
        id, 
        file, 
        outputFormat = 'webp', // 'webp', 'avif', 'jpeg', 'png'
        quality = 0.8,
        resize = { enabled: false, maxWidth: 1920 },
        keepExif = false,
        exifBuffer = null
    } = event.data;

    if (!file) {
        self.postMessage({
            id,
            success: false,
            error: 'Nenhum arquivo fornecido para conversão.'
        });
        return;
    }

    const mimeMap = {
        webp: 'image/webp',
        avif: 'image/avif',
        jpeg: 'image/jpeg',
        png: 'image/png'
    };
    const targetMime = mimeMap[outputFormat] || 'image/webp';

    try {
        // 1. Decodificação assíncrona na GPU/memória
        const bitmap = await createImageBitmap(file);
        const originalWidth = bitmap.width;
        const originalHeight = bitmap.height;

        let targetWidth = originalWidth;
        let targetHeight = originalHeight;

        // 2. Redimensionamento proporcional
        if (resize && resize.enabled && resize.maxWidth && originalWidth > resize.maxWidth) {
            targetWidth = Math.round(resize.maxWidth);
            targetHeight = Math.round(originalHeight * (resize.maxWidth / originalWidth));
        }

        // 3. Renderização em OffscreenCanvas
        const canvas = new OffscreenCanvas(targetWidth, targetHeight);
        const ctx = canvas.getContext('2d', {
            alpha: outputFormat !== 'jpeg',
            desynchronized: true
        });

        if (!ctx) {
            throw new Error('Não foi possível obter contexto 2D para OffscreenCanvas.');
        }

        // Se a saída for JPG, preenche o fundo com branco para evitar fundo preto em imagens transparentes
        if (outputFormat === 'jpeg') {
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, targetWidth, targetHeight);
        }

        ctx.drawImage(bitmap, 0, 0, targetWidth, targetHeight);
        bitmap.close();

        let outputBlob = null;

        // 4. Codificação para o formato selecionado
        if (outputFormat === 'avif') {
            const avifQuality = mapAvifQuality(quality);

            if (await isNativeAvifSupported()) {
                // Encoder nativo do navegador (rápido, sem WASM)
                const nativeBlob = await canvas.convertToBlob({
                    type: 'image/avif',
                    quality: avifQuality / 100
                });
                if (nativeBlob && nativeBlob.type === 'image/avif') {
                    outputBlob = nativeBlob;
                }
            }

            if (!outputBlob) {
                // WebAssembly (@jsquash/avif) hospedado localmente
                const encodeAvif = await getAvifEncoder();
                const imageData = ctx.getImageData(0, 0, targetWidth, targetHeight);

                const avifBuffer = await encodeAvif(imageData, {
                    quality: avifQuality,
                    speed: 8 // 0 = mais lento/menor, 10 = mais rápido
                });

                outputBlob = new Blob([avifBuffer], { type: 'image/avif' });
            }
        } else {
            const convertOptions = { type: targetMime };
            if (outputFormat !== 'png') {
                convertOptions.quality = Math.min(Math.max(quality, 0.05), 1.0);
            }
            outputBlob = await canvas.convertToBlob(convertOptions);
        }

        // 5. Preservação de metadados EXIF (para WebP e JPEG)
        if (keepExif && exifBuffer && exifBuffer.byteLength > 0) {
            try {
                if (outputFormat === 'webp') {
                    const webpArrayBuffer = await outputBlob.arrayBuffer();
                    const extendedWebpBuffer = injectExifIntoWebP(webpArrayBuffer, exifBuffer, targetWidth, targetHeight);
                    outputBlob = new Blob([extendedWebpBuffer], { type: 'image/webp' });
                } else if (outputFormat === 'jpeg') {
                    const jpegArrayBuffer = await outputBlob.arrayBuffer();
                    const exifJpegBuffer = injectExifIntoJpeg(jpegArrayBuffer, exifBuffer);
                    outputBlob = new Blob([exifJpegBuffer], { type: 'image/jpeg' });
                }
            } catch (exifErr) {
                console.warn('[Worker] Falha ao injetar EXIF. Mantendo saída padrão.', exifErr);
            }
        }

        // 6. Retorno para a Main Thread
        self.postMessage({
            id,
            success: true,
            blob: outputBlob,
            outputFormat,
            originalName: file.name,
            originalSize: file.size,
            webpSize: outputBlob.size,
            outputSize: outputBlob.size,
            originalWidth,
            originalHeight,
            width: targetWidth,
            height: targetHeight,
            wasResized: targetWidth !== originalWidth
        });
    } catch (err) {
        self.postMessage({
            id,
            success: false,
            error: err.message || 'Falha ao processar e converter a imagem.',
            originalName: file.name,
            originalSize: file.size
        });
    }
};