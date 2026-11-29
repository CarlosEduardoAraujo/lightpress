/**
 * Controlador principal do Image Upscaler Client-Side (SuaInternet.COM)
 * Arquitetura Off-Main-Thread via Web Worker + ONNX Runtime Web (WebGPU / WASM)
 */

const BASE_URI = new URL(
    window.SUAINTERNET_ASSETS_URI || (window.SUAINTERNET_THEME_URI ? `${window.SUAINTERNET_THEME_URI}/assets` : '.'),
    window.location.href
).href.replace(/\/+$/, '');

const ACCEPTED_TYPES = new Set([
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/avif',
]);

const EXT_MAP = {
    png: 'png',
    webp: 'webp',
    jpeg: 'jpg',
};

const state = {
    scale: 2, // 2 | 4
    modelKey: 'general', // 'general' | 'anime'
    format: 'png', // 'png' | 'webp' | 'jpeg'
    quality: 0.92,
    items: [],
    isProcessing: false,
    backend: null,
};

let worker = null;
let itemCounter = 0;

// DOM Elements
const dom = {
    dropzone: document.getElementById('upscaler-dropzone'),
    fileInput: document.getElementById('upscaler-file-input'),
    alertContainer: document.getElementById('upscaler-alert-container'),
    alertTitle: document.getElementById('upscaler-alert-title'),
    alertMessage: document.getElementById('upscaler-alert-message'),
    alertClose: document.getElementById('upscaler-alert-close'),
    backendBadge: document.getElementById('upscaler-backend-badge'),
    resultsSection: document.getElementById('upscaler-results-section'),
    itemsList: document.getElementById('upscaler-items-list'),
    statTotalCount: document.getElementById('stat-total-count'),
    statTotalInfo: document.getElementById('stat-total-info'),
    btnAddMore: document.getElementById('btn-add-more'),
    btnClearAll: document.getElementById('btn-clear-all'),
    btnDownloadZip: document.getElementById('btn-download-all-zip'),
    scaleBtns: document.querySelectorAll('.scale-select-btn'),
    modelBtns: document.querySelectorAll('.model-select-btn'),
    formatBtns: document.querySelectorAll('.format-select-btn'),
    // Modal de Comparação Antes e Depois
    compareModal: document.getElementById('upscaler-compare-modal'),
    compareClose: document.getElementById('compare-modal-close'),
    compareTitle: document.getElementById('compare-modal-title'),
    compareMeta: document.getElementById('compare-modal-meta'),
    compareBeforeImg: document.getElementById('compare-before-img'),
    compareAfterImg: document.getElementById('compare-after-img'),
    compareOverlay: document.getElementById('compare-after-overlay'),
    compareDivider: document.getElementById('compare-divider'),
    compareSlider: document.getElementById('compare-range-slider'),
    compareDownloadBtn: document.getElementById('compare-download-btn'),
};

function getWorker() {
    if (!worker) {
        const v = window.SUAINTERNET_UPSCALER_CACHE_BUST || Date.now();
        const workerUrl = window.SUAINTERNET_UPSCALER_WORKER_URL || `${BASE_URI}/js/upscaler-worker.js?v=${v}`;
        worker = new Worker(workerUrl, { type: 'module' });
        worker.onmessage = handleWorkerMessage;
        worker.onerror = (err) => {
            showAlert('Erro no motor de IA', err.message || 'Falha inesperada no Web Worker.');
            state.isProcessing = false;
            processNextInQueue();
        };
        worker.postMessage({ type: 'init', baseUri: BASE_URI });
    }
    return worker;
}

function formatBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function showAlert(title, message) {
    if (!dom.alertContainer) return;
    dom.alertTitle.textContent = title;
    dom.alertMessage.textContent = message;
    dom.alertContainer.classList.remove('hidden');
}

function hideAlert() {
    dom.alertContainer?.classList.add('hidden');
}

function updateBackendBadge(backend) {
    state.backend = backend;
    if (!dom.backendBadge) return;
    if (backend === 'webgpu') {
        dom.backendBadge.textContent = 'WebGPU Acelerado';
        dom.backendBadge.className =
            'inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 text-[11px] font-bold';
    } else {
        dom.backendBadge.textContent = 'Modo WASM (Compatibilidade)';
        dom.backendBadge.className =
            'inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-500/15 border border-amber-500/30 text-amber-300 text-[11px] font-bold';
    }
}

function setActiveButton(buttons, activeEl) {
    buttons.forEach((btn) => {
        const isActive = btn === activeEl;
        btn.classList.toggle('bg-primary', isActive);
        btn.classList.toggle('text-white', isActive);
        btn.classList.toggle('border-primary', isActive);
        btn.classList.toggle('shadow-lg', isActive);
        btn.classList.toggle('font-black', isActive);
        btn.classList.toggle('bg-white/5', !isActive);
        btn.classList.toggle('text-slate-300', !isActive);
        btn.classList.toggle('border-white/10', !isActive);
        btn.classList.toggle('font-bold', !isActive);
    });
}

function updateSummary() {
    const total = state.items.length;
    if (total === 0) {
        dom.resultsSection.classList.add('hidden');
        return;
    }

    dom.resultsSection.classList.remove('hidden');
    const doneItems = state.items.filter((it) => it.status === 'done');
    dom.statTotalCount.textContent =
        total === 1 ? '1 imagem na fila' : `${total} imagens na fila`;

    if (doneItems.length === total) {
        dom.statTotalInfo.textContent = `${doneItems.length} ${doneItems.length === 1 ? 'imagem ampliada' : 'imagens ampliadas'} com sucesso no seu dispositivo`;
    } else {
        dom.statTotalInfo.textContent = `Processando (${doneItems.length}/${total} concluídas)...`;
    }

    const canZip = doneItems.length > 0 && typeof window.JSZip !== 'undefined';
    dom.btnDownloadZip.disabled = !canZip;
    dom.btnDownloadZip.classList.toggle('opacity-50', !canZip);
    dom.btnDownloadZip.classList.toggle('cursor-not-allowed', !canZip);
}

function getOutputFilename(item) {
    const baseName = item.file.name.replace(/\.[^.]+$/, '');
    const ext = EXT_MAP[item.format] || 'png';
    return `${baseName}-${item.scale}x.${ext}`;
}

function createItemCard(item) {
    const card = document.createElement('div');
    card.id = `upscale-card-${item.id}`;
    card.className =
        'bg-surface rounded-2xl p-4 sm:p-5 border border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-all';

    card.innerHTML = `
        <div class="flex items-center gap-4 min-w-0">
            <div class="w-14 h-14 rounded-xl bg-black/50 border border-white/10 overflow-hidden flex-shrink-0">
                <img src="${item.originalUrl}" alt="${item.file.name}" class="w-full h-full object-cover">
            </div>
            <div class="min-w-0 space-y-1">
                <p class="text-sm font-bold text-white truncate">${item.file.name}</p>
                <div class="flex flex-wrap items-center gap-2 text-xs text-muted font-mono">
                    <span>${item.origWidth}×${item.origHeight}</span>
                    <span>→</span>
                    <span class="text-emerald-400 font-bold" data-role="target-dims">${item.origWidth * item.scale}×${item.origHeight * item.scale} (${item.scale}x)</span>
                    <span class="px-1.5 py-0.5 rounded bg-white/5 text-[10px] uppercase">${item.modelKey === 'anime' ? 'Anime' : 'Foto'} • ${EXT_MAP[item.format].toUpperCase()}</span>
                </div>
                <div class="w-full max-w-xs bg-white/10 h-1.5 rounded-full overflow-hidden mt-1.5" data-role="progress-wrap">
                    <div class="bg-primary h-full transition-all duration-200" data-role="progress-bar" style="width: 0%"></div>
                </div>
                <p class="text-[11px] text-slate-400" data-role="status-text">Aguardando na fila...</p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0" data-role="actions"></div>
    `;

    dom.itemsList.appendChild(card);
}

function updateItemCard(item) {
    const card = document.getElementById(`upscale-card-${item.id}`);
    if (!card) return;

    const progressWrap = card.querySelector('[data-role="progress-wrap"]');
    const progressBar = card.querySelector('[data-role="progress-bar"]');
    const statusText = card.querySelector('[data-role="status-text"]');
    const actions = card.querySelector('[data-role="actions"]');

    if (item.status === 'processing') {
        progressBar.style.width = `${item.progress}%`;
        statusText.textContent = item.statusMessage || `Processando (${item.progress}%)...`;
        statusText.className = 'text-[11px] text-primary font-medium';
    } else if (item.status === 'done') {
        progressWrap.classList.add('hidden');
        statusText.textContent = `Concluído em ${(item.elapsedMs / 1000).toFixed(1)}s • ${formatBytes(item.outBlob.size)}`;
        statusText.className = 'text-[11px] text-emerald-400 font-medium';

        actions.innerHTML = `
            <button type="button" data-action="compare"
                    class="flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-white border border-white/10 transition-all">
                <span class="material-symbols-outlined text-base text-primary">compare</span>
                <span>Comparar</span>
            </button>
            <a href="${item.outUrl}" download="${getOutputFilename(item)}"
               class="flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-black bg-emerald-600 hover:bg-emerald-500 text-white transition-all shadow-lg shadow-emerald-600/20">
                <span class="material-symbols-outlined text-base">download</span>
                <span>Baixar</span>
            </a>
        `;

        actions.querySelector('[data-action="compare"]').addEventListener('click', () => {
            openCompareModal(item);
        });
    } else if (item.status === 'error') {
        progressWrap.classList.add('hidden');
        statusText.textContent = item.error || 'Erro ao processar imagem.';
        statusText.className = 'text-[11px] text-red-400 font-medium';
    }
}

function handleWorkerMessage(event) {
    const msg = event.data;

    if (msg.type === 'init-error') {
        showAlert('Erro ao inicializar motor IA', msg.error || 'Falha ao carregar ONNX Runtime.');
        return;
    }

    if (msg.type === 'backend') {
        updateBackendBadge(msg.backend);
        if (msg.backend === 'wasm') {
            showAlert(
                'WebGPU indisponível neste navegador',
                'Executando em modo de compatibilidade (WASM). O processamento funciona normalmente, mas pode levar alguns segundos extras.'
            );
        }
        return;
    }

    if (msg.type === 'status' && msg.stage === 'loading-model') {
        const current = state.items.find((it) => it.status === 'processing');
        if (current) {
            current.statusMessage = 'Carregando modelo IA local (armazenado em cache)...';
            updateItemCard(current);
        }
        return;
    }

    const item = state.items.find((it) => it.id === msg.id);
    if (!item) return;

    if (msg.type === 'progress') {
        const pct = Math.round((msg.currentTile / msg.totalTiles) * 100);
        item.progress = pct;
        item.statusMessage = `Ampliando bloco ${msg.currentTile} de ${msg.totalTiles} (${pct}%)...`;
        updateItemCard(item);
    } else if (msg.type === 'done') {
        item.status = 'done';
        item.outBlob = msg.blob;
        item.outUrl = URL.createObjectURL(msg.blob);
        item.outWidth = msg.outWidth;
        item.outHeight = msg.outHeight;
        item.elapsedMs = msg.elapsedMs;
        updateItemCard(item);
        state.isProcessing = false;
        updateSummary();
        processNextInQueue();
    } else if (msg.type === 'error') {
        item.status = 'error';
        item.error = msg.error;
        updateItemCard(item);
        state.isProcessing = false;
        updateSummary();
        processNextInQueue();
    }
}

async function processNextInQueue() {
    if (state.isProcessing) return;
    const nextItem = state.items.find((it) => it.status === 'queued');
    if (!nextItem) return;

    state.isProcessing = true;
    nextItem.status = 'processing';
    nextItem.progress = 2;
    nextItem.statusMessage = 'Preparando imagem...';
    updateItemCard(nextItem);
    updateSummary();

    try {
        const bitmap = await createImageBitmap(nextItem.file);
        const w = getWorker();
        w.postMessage(
            {
                type: 'upscale',
                id: nextItem.id,
                bitmap,
                scale: nextItem.scale,
                modelKey: nextItem.modelKey,
                format: nextItem.format,
                quality: state.quality,
                baseUri: BASE_URI,
            },
            [bitmap]
        );
    } catch (err) {
        nextItem.status = 'error';
        nextItem.error = err?.message || 'Não foi possível decodificar a imagem.';
        updateItemCard(nextItem);
        state.isProcessing = false;
        updateSummary();
        processNextInQueue();
    }
}

async function enqueueFiles(fileList) {
    hideAlert();
    const files = Array.from(fileList || []);
    const invalid = [];

    for (const file of files) {
        if (!ACCEPTED_TYPES.has(file.type)) {
            invalid.push(file.name);
            continue;
        }

        const originalUrl = URL.createObjectURL(file);
        let origWidth = 0;
        let origHeight = 0;

        try {
            const bmp = await createImageBitmap(file);
            origWidth = bmp.width;
            origHeight = bmp.height;
            bmp.close();
        } catch {
            URL.revokeObjectURL(originalUrl);
            invalid.push(file.name);
            continue;
        }

        const item = {
            id: ++itemCounter,
            file,
            originalUrl,
            origWidth,
            origHeight,
            scale: state.scale,
            modelKey: state.modelKey,
            format: state.format,
            status: 'queued',
            progress: 0,
            statusMessage: 'Aguardando na fila...',
            outBlob: null,
            outUrl: null,
            elapsedMs: 0,
            error: null,
        };

        state.items.push(item);
        createItemCard(item);
    }

    if (invalid.length > 0) {
        showAlert(
            'Formato não suportado',
            `Os seguintes arquivos foram ignorados (aceitos: JPG, PNG, WebP, AVIF): ${invalid.join(', ')}`
        );
    }

    updateSummary();
    processNextInQueue();
}

function clearQueue() {
    for (const item of state.items) {
        if (item.originalUrl) URL.revokeObjectURL(item.originalUrl);
        if (item.outUrl) URL.revokeObjectURL(item.outUrl);
    }
    state.items = [];
    dom.itemsList.innerHTML = '';
    updateSummary();
}

async function downloadAllZip() {
    const doneItems = state.items.filter((it) => it.status === 'done' && it.outBlob);
    if (doneItems.length === 0 || typeof window.JSZip === 'undefined') return;

    const zip = new window.JSZip();
    for (const item of doneItems) {
        zip.file(getOutputFilename(item), item.outBlob);
    }
    const zipBlob = await zip.generateAsync({ type: 'blob' });
    const url = URL.createObjectURL(zipBlob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `imagens-ampliadas-ia.zip`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
}

// Modal de Comparação Antes e Depois
function setComparePosition(pct) {
    const clamped = Math.max(0, Math.min(100, Number(pct)));
    dom.compareOverlay.style.clipPath = `inset(0 ${100 - clamped}% 0 0)`;
    dom.compareDivider.style.left = `${clamped}%`;
}

function openCompareModal(item) {
    if (!dom.compareModal) return;
    dom.compareTitle.textContent = item.file.name;
    dom.compareMeta.textContent = `${item.origWidth}×${item.origHeight} → ${item.outWidth}×${item.outHeight} (${item.scale}x)`;
    dom.compareBeforeImg.src = item.originalUrl;
    dom.compareAfterImg.src = item.outUrl;
    dom.compareDownloadBtn.href = item.outUrl;
    dom.compareDownloadBtn.download = getOutputFilename(item);

    dom.compareSlider.value = '50';
    setComparePosition(50);
    dom.compareModal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeCompareModal() {
    dom.compareModal?.classList.add('hidden');
    document.body.style.overflow = '';
}

// Event Listeners
function init() {
    if (!dom.dropzone) return;

    dom.dropzone.addEventListener('click', () => dom.fileInput.click());
    dom.dropzone.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            dom.fileInput.click();
        }
    });

    dom.dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dom.dropzone.classList.add('border-primary', 'bg-primary/10');
    });

    dom.dropzone.addEventListener('dragleave', () => {
        dom.dropzone.classList.remove('border-primary', 'bg-primary/10');
    });

    dom.dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dom.dropzone.classList.remove('border-primary', 'bg-primary/10');
        if (e.dataTransfer?.files?.length) {
            enqueueFiles(e.dataTransfer.files);
        }
    });

    dom.fileInput.addEventListener('change', (e) => {
        if (e.target.files?.length) {
            enqueueFiles(e.target.files);
            e.target.value = '';
        }
    });

    dom.alertClose?.addEventListener('click', hideAlert);
    dom.btnAddMore?.addEventListener('click', () => dom.fileInput.click());
    dom.btnClearAll?.addEventListener('click', clearQueue);
    dom.btnDownloadZip?.addEventListener('click', downloadAllZip);

    dom.scaleBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            state.scale = Number(btn.dataset.scale);
            setActiveButton(dom.scaleBtns, btn);
        });
    });

    dom.modelBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            state.modelKey = btn.dataset.model;
            setActiveButton(dom.modelBtns, btn);
        });
    });

    dom.formatBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            state.format = btn.dataset.format;
            setActiveButton(dom.formatBtns, btn);
        });
    });

    dom.compareSlider?.addEventListener('input', (e) => setComparePosition(e.target.value));
    dom.compareClose?.addEventListener('click', closeCompareModal);
    dom.compareModal?.addEventListener('click', (e) => {
        if (e.target === dom.compareModal) closeCompareModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !dom.compareModal?.classList.contains('hidden')) {
            closeCompareModal();
        }
    });
}

init();
