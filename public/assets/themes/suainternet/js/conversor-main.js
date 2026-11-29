/**
 * SuaInternet.COM - Conversor Universal (WebP, AVIF, JPG, PNG)
 * Main Controller & Worker Pool Orchestrator
 */

// Mapa de configuração dos formatos de saída
const FORMAT_CONFIG = {
    webp: { label: 'WebP', ext: '.webp', mime: 'image/webp', lossless: false },
    avif: { label: 'AVIF', ext: '.avif', mime: 'image/avif', lossless: false },
    jpeg: { label: 'JPG',  ext: '.jpg',  mime: 'image/jpeg', lossless: false },
    png:  { label: 'PNG',  ext: '.png',  mime: 'image/png',  lossless: true  }
};

// Estado global do conversor
const state = {
    files: new Map(), // id -> fileData
    queue: [],        // array of file ids pending
    activeWorkers: 0,
    maxWorkers: Math.min(Math.max(navigator.hardwareConcurrency || 2, 2), 6),
    workerPool: [],
    idleWorkers: [],
    outputFormat: 'webp', // 'webp' (padrão), 'avif', 'jpeg', 'png'
    quality: 0.8,
    resizeEnabled: false,
    resizeMaxWidth: 1920,
    exifMode: 'strip', // 'strip' ou 'keep'
    maxAvifWorkers: 2, // AVIF em WASM é pesado: limita a concorrência (memória/CPU)
    activeAvif: 0,
    isProcessing: false,
    hasOffscreenCanvas: typeof OffscreenCanvas !== 'undefined'
};

// Extrai o payload TIFF/EXIF dos marcadores APP1 de um arquivo JPEG
async function extractExifFromJpeg(file) {
    if (!file || (!file.type.includes('jpeg') && !/\.(jpe?g)$/i.test(file.name))) {
        return null;
    }
    try {
        const slice = file.slice(0, Math.min(file.size, 131072));
        const buffer = await slice.arrayBuffer();
        const view = new DataView(buffer);

        if (view.byteLength < 4 || view.getUint16(0) !== 0xFFD8) return null;

        let offset = 2;
        while (offset < view.byteLength - 4) {
            if (view.getUint8(offset) !== 0xFF) break;
            const marker = view.getUint8(offset + 1);
            if (marker === 0xDA || marker === 0xD9) break;
            const length = view.getUint16(offset + 2);

            if (marker === 0xE1) {
                if (view.getUint32(offset + 4) === 0x45786966 && view.getUint16(offset + 8) === 0x0000) {
                    return buffer.slice(offset + 10, offset + 2 + length);
                }
            }
            offset += 2 + length;
        }
    } catch (e) {
        console.warn('[Conversor] Falha ao extrair metadados EXIF do JPEG:', e);
    }
    return null;
}

// Formatação amigável de bytes
function formatBytes(bytes, decimals = 1) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const dm = decimals < 0 ? 0 : decimals;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
}

// Gera identificador único simples
function generateId() {
    return 'img_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
}

// Substitui extensão conforme o formato escolhido (.webp, .avif, .jpg, .png)
function getOutputFilename(filename, formatKey = 'webp') {
    const ext = FORMAT_CONFIG[formatKey]?.ext || '.webp';
    const lastDotIndex = filename.lastIndexOf('.');
    if (lastDotIndex === -1) return filename + ext;
    return filename.substring(0, lastDotIndex) + ext;
}

// Inicializa o Worker Pool
function initWorkerPool() {
    const assetsUri = window.SUAINTERNET_ASSETS_URI || ((window.SUAINTERNET_THEME_URI || '') + '/assets');
    // Versão vinda do PHP (filemtime) permite cache e invalida só quando o arquivo muda
    const workerVersion = window.SUAINTERNET_WORKER_VER || Date.now();
    const workerScriptUrl = `${assetsUri}/js/conversor-worker.js?v=${workerVersion}`;

    for (let i = 0; i < state.maxWorkers; i++) {
        try {
            const worker = new Worker(workerScriptUrl);
            worker.onmessage = handleWorkerMessage;
            worker.onerror = handleWorkerError;
            state.workerPool.push(worker);
            state.idleWorkers.push(worker);
        } catch (e) {
            console.warn('[Conversor] Falha ao instanciar Web Worker isolado. Utilizando fallback local.', e);
            break;
        }
    }
}

// Libera um worker e atualiza contadores
function releaseWorker(worker) {
    if (worker.currentFormat === 'avif') {
        state.activeAvif = Math.max(0, state.activeAvif - 1);
    }
    worker.currentId = null;
    worker.currentFormat = null;
    state.idleWorkers.push(worker);
    state.activeWorkers = Math.max(0, state.activeWorkers - 1);
}

// Mensagem recebida de um Worker
function handleWorkerMessage(event) {
    const { id, success, blob, originalSize, webpSize, outputSize, width, height, wasResized, error } = event.data;
    const worker = event.target;
    const finalSize = outputSize || webpSize || (blob ? blob.size : 0);

    releaseWorker(worker);

    const item = state.files.get(id);
    if (!item) {
        processNextInQueue();
        return;
    }

    if (success && blob) {
        item.status = 'completed';
        item.webpBlob = blob;
        item.webpSize = finalSize;
        item.width = width;
        item.height = height;
        item.wasResized = !!wasResized;
        item.downloadUrl = URL.createObjectURL(blob);
        item.reduction = originalSize ? Math.round(((originalSize - finalSize) / originalSize) * 100) : 0;
        updateCardUI(item);
    } else {
        item.status = 'error';
        item.error = error || 'Erro durante a conversão.';
        updateCardUI(item);
    }

    updateGlobalStats();
    processNextInQueue();
}

// Tratamento de erro no worker (falha de carregamento do script, exceção não capturada)
function handleWorkerError(event) {
    console.error('[Conversor Worker Error]', event);
    if (event && event.preventDefault) event.preventDefault();

    const worker = event && event.target;
    if (!worker) {
        state.activeWorkers = Math.max(0, state.activeWorkers - 1);
        processNextInQueue();
        return;
    }

    const item = worker.currentId ? state.files.get(worker.currentId) : null;
    releaseWorker(worker);

    if (item && item.status === 'processing') {
        item.status = 'error';
        item.error = 'O processador de imagens falhou inesperadamente.';
        updateCardUI(item);
        updateGlobalStats();
    }
    processNextInQueue();
}

// Fallback no Main Thread caso Web Workers ou OffscreenCanvas falhem
async function convertOnMainThread(item) {
    try {
        if (item.targetFormat === 'avif') {
            // O canvas da main thread não exporta AVIF na maioria dos navegadores e o encoder WASM roda só no Worker
            throw new Error('A conversão para AVIF requer Web Workers, indisponíveis neste navegador. Use WebP, JPG ou PNG.');
        }

        const img = new Image();
        const objectUrl = URL.createObjectURL(item.file);
        
        await new Promise((resolve, reject) => {
            img.onload = () => resolve();
            img.onerror = () => reject(new Error('Erro ao carregar imagem para conversão.'));
            img.src = objectUrl;
        });

        const naturalWidth = img.naturalWidth || img.width;
        const naturalHeight = img.naturalHeight || img.height;
        let targetWidth = naturalWidth;
        let targetHeight = naturalHeight;

        if (item.resizeEnabled && item.resizeMaxWidth && naturalWidth > item.resizeMaxWidth) {
            targetWidth = Math.round(item.resizeMaxWidth);
            targetHeight = Math.round(naturalHeight * (item.resizeMaxWidth / naturalWidth));
        }

        const canvas = document.createElement('canvas');
        canvas.width = targetWidth;
        canvas.height = targetHeight;
        const ctx = canvas.getContext('2d');

        const formatInfo = FORMAT_CONFIG[item.targetFormat] || FORMAT_CONFIG.webp;

        if (item.targetFormat === 'jpeg') {
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, targetWidth, targetHeight);
        }

        ctx.drawImage(img, 0, 0, targetWidth, targetHeight);
        URL.revokeObjectURL(objectUrl);

        const qualityArg = formatInfo.lossless ? undefined : item.appliedQuality / 100;

        canvas.toBlob((blob) => {
            if (blob && blob.type === formatInfo.mime) {
                item.status = 'completed';
                item.webpBlob = blob;
                item.webpSize = blob.size;
                item.width = targetWidth;
                item.height = targetHeight;
                item.wasResized = targetWidth !== naturalWidth;
                item.downloadUrl = URL.createObjectURL(blob);
                item.reduction = Math.round(((item.originalSize - blob.size) / item.originalSize) * 100);
                updateCardUI(item);
            } else {
                item.status = 'error';
                item.error = `O navegador não suportou conversão para ${formatInfo.label}.`;
                updateCardUI(item);
            }
            updateGlobalStats();
            processNextInQueue();
        }, formatInfo.mime, qualityArg);

    } catch (err) {
        item.status = 'error';
        item.error = err.message || 'Falha na conversão de imagem.';
        updateCardUI(item);
        updateGlobalStats();
        processNextInQueue();
    }
}

// Escolhe o próximo item da fila respeitando o limite de AVIF simultâneos
function pickNextQueueIndex() {
    for (let i = 0; i < state.queue.length; i++) {
        const item = state.files.get(state.queue[i]);
        if (!item || item.status === 'canceled') return i; // será descartado
        if (item.targetFormat !== 'avif' || state.activeAvif < state.maxAvifWorkers) return i;
    }
    return -1;
}

// Orquestrador de fila de tarefas
async function processNextInQueue() {
    if (state.queue.length === 0) {
        if (state.activeWorkers === 0) {
            state.isProcessing = false;
            updateGlobalStats();
        }
        return;
    }

    state.isProcessing = true;

    const hasWorkers = state.workerPool.length > 0;
    if (hasWorkers && state.idleWorkers.length === 0) return;

    const idx = pickNextQueueIndex();
    if (idx === -1) return; // só restam AVIFs aguardando vaga; um worker AVIF em andamento chamará a fila de novo

    const fileId = state.queue.splice(idx, 1)[0];
    const item = state.files.get(fileId);

    if (!item || item.status === 'canceled') {
        processNextInQueue();
        return;
    }

    // Sem Web Workers: fallback na main thread
    if (!hasWorkers) {
        item.status = 'processing';
        updateCardUI(item);
        convertOnMainThread(item);
        return;
    }

    const worker = state.idleWorkers.pop();
    item.status = 'processing';
    updateCardUI(item);

    state.activeWorkers++;
    if (item.targetFormat === 'avif') state.activeAvif++;
    worker.currentId = item.id;
    worker.currentFormat = item.targetFormat;

    let exifBuffer = null;
    if (item.exifMode === 'keep' && (item.targetFormat === 'webp' || item.targetFormat === 'jpeg')) {
        exifBuffer = await extractExifFromJpeg(item.file);
    }

    // Todas as configurações vêm do item (congeladas no momento do envio)
    worker.postMessage({
        id: item.id,
        file: item.file,
        outputFormat: item.targetFormat,
        quality: item.appliedQuality / 100,
        resize: {
            enabled: item.resizeEnabled,
            maxWidth: item.resizeMaxWidth
        },
        keepExif: item.exifMode === 'keep',
        exifBuffer
    });
}

// Gerenciamento do Toast/Alerta de erro de formato
let alertTimeoutId = null;

function escapeHtml(string) {
    const div = document.createElement('div');
    div.textContent = string;
    return div.innerHTML;
}

function showFormatErrorNotification(rejectedNames) {
    const alertContainer = document.getElementById('conversor-alert-container');
    const alertMessage = document.getElementById('conversor-alert-message');
    if (!alertContainer || !alertMessage) return;

    if (alertTimeoutId) {
        clearTimeout(alertTimeoutId);
        alertTimeoutId = null;
    }

    if (rejectedNames.length === 1) {
        alertMessage.innerHTML = `O arquivo <strong class="text-white underline">${escapeHtml(rejectedNames[0])}</strong> não é compatível. Formatos aceitos: <strong class="text-white">JPG, PNG, WebP e AVIF</strong>.`;
    } else {
        const previewList = rejectedNames.slice(0, 3).map(n => `<span class="text-white">${escapeHtml(n)}</span>`).join(', ');
        const extraText = rejectedNames.length > 3 ? ` e mais ${rejectedNames.length - 3} arquivo(s)` : '';
        alertMessage.innerHTML = `<strong>${rejectedNames.length} arquivos</strong> não suportados foram ignorados (${previewList}${extraText}). Formatos aceitos: <strong class="text-white">JPG, PNG, WebP e AVIF</strong>.`;
    }

    alertContainer.classList.remove('hidden');

    alertTimeoutId = setTimeout(() => {
        hideFormatErrorNotification();
    }, 6000);
}

function hideFormatErrorNotification() {
    const alertContainer = document.getElementById('conversor-alert-container');
    if (alertContainer) {
        alertContainer.classList.add('hidden');
    }
    if (alertTimeoutId) {
        clearTimeout(alertTimeoutId);
        alertTimeoutId = null;
    }
}

// Adiciona arquivos à fila
function addFiles(fileList) {
    if (!fileList || fileList.length === 0) return;

    const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/avif'];
    const rejectedFiles = [];
    let addedCount = 0;

    Array.from(fileList).forEach(file => {
        const isImage = validTypes.includes(file.type.toLowerCase()) || 
                       /\.(jpe?g|png|webp|avif)$/i.test(file.name);

        if (!isImage) {
            console.warn(`[Conversor] Arquivo ignorado (formato não suportado): ${file.name}`);
            rejectedFiles.push(file.name);
            return;
        }

        const id = generateId();
        const currentFormat = state.outputFormat || 'webp';
        const formatInfo = FORMAT_CONFIG[currentFormat] || FORMAT_CONFIG.webp;

        const fileData = {
            id,
            file,
            originalName: file.name,
            targetFormat: currentFormat,
            targetLabel: formatInfo.label,
            isLossless: formatInfo.lossless,
            newName: getOutputFilename(file.name, currentFormat),
            originalSize: file.size,
            status: 'pending',
            previewUrl: URL.createObjectURL(file),
            downloadUrl: null,
            webpBlob: null,
            webpSize: 0,
            reduction: 0,
            width: null,
            height: null,
            appliedQuality: Math.round(state.quality * 100),
            // Configurações congeladas no momento do envio
            resizeEnabled: state.resizeEnabled,
            resizeMaxWidth: state.resizeMaxWidth,
            exifMode: state.exifMode,
            error: null
        };

        state.files.set(id, fileData);
        state.queue.push(id);
        renderCard(fileData);
        addedCount++;
    });

    if (rejectedFiles.length > 0) {
        showFormatErrorNotification(rejectedFiles);
    }

    if (addedCount > 0) {
        showResultsSection();
        updateGlobalStats();
        for (let i = 0; i < state.maxWorkers; i++) {
            processNextInQueue();
        }
    }
}

// Renderiza o card individual na lista
function renderCard(item) {
    const container = document.getElementById('conversion-items-list');
    if (!container) return;

    const card = document.createElement('div');
    card.id = `card-${item.id}`;
    card.className = 'glass-card rounded-2xl p-4 sm:p-5 border border-white/10 hover:border-white/20 transition-all flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 relative overflow-hidden group';

    card.innerHTML = `
        <div class="flex items-center gap-4 w-full sm:w-auto min-w-0">
            <!-- Thumbnail Preview -->
            <div class="relative w-14 h-14 sm:w-16 sm:h-16 rounded-xl overflow-hidden bg-black/60 border border-white/10 flex-shrink-0 flex items-center justify-center">
                <img src="${item.previewUrl}" alt="${item.originalName}" class="w-full h-full object-cover">
            </div>

            <!-- Informações do Arquivo -->
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <p class="text-sm sm:text-base font-bold text-white truncate max-w-[200px] sm:max-w-xs md:max-w-md" title="${item.originalName}">
                        ${item.originalName}
                    </p>
                    <span id="badge-status-${item.id}" class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-yellow-500/10 text-yellow-400 border border-yellow-500/20">
                        Na Fila
                    </span>
                </div>
                
                <div class="flex items-center gap-3 text-xs text-muted mt-1 flex-wrap">
                    <span>Original: <strong class="text-slate-300">${formatBytes(item.originalSize)}</strong></span>
                    <span id="meta-webp-${item.id}" class="hidden items-center gap-1.5 flex-wrap">
                        <span class="material-symbols-outlined text-[14px] text-slate-500">arrow_forward</span>
                        <span><span id="label-format-${item.id}">${item.targetLabel}</span>: <strong class="text-emerald-400 font-bold" id="size-webp-${item.id}">--</strong></span>
                        <span id="dim-webp-${item.id}" class="hidden text-[10px] text-slate-400 font-mono bg-white/5 px-1.5 py-0.5 rounded"></span>
                        <span id="qual-webp-${item.id}" class="hidden text-[10px] text-slate-400 font-mono bg-white/5 px-1.5 py-0.5 rounded"></span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Barra de Progresso & Ações -->
        <div class="flex items-center justify-between sm:justify-end gap-3 w-full sm:w-auto pt-3 sm:pt-0 border-t sm:border-t-0 border-white/5">
            <!-- Badge de Economia -->
            <div id="badge-reduction-${item.id}" class="hidden text-xs font-black px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                -0%
            </div>

            <!-- Botão Download Individual -->
            <a id="btn-download-${item.id}" href="#" download="${item.newName}" class="hidden items-center gap-1.5 bg-white/10 hover:bg-emerald-600 text-white px-4 py-2 rounded-xl text-xs font-bold transition-all shadow-md group/btn">
                <span class="material-symbols-outlined text-base">download</span>
                <span>Baixar</span>
            </a>

            <!-- Botão Remover -->
            <button type="button" data-remove-id="${item.id}" class="p-2 rounded-xl text-slate-400 hover:text-red-400 hover:bg-white/5 transition-colors" title="Remover imagem">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
    `;

    const removeBtn = card.querySelector(`[data-remove-id="${item.id}"]`);
    if (removeBtn) {
        removeBtn.addEventListener('click', () => removeFile(item.id));
    }

    container.appendChild(card);
}

// Atualiza o card após mudança de estado
function updateCardUI(item) {
    const card = document.getElementById(`card-${item.id}`);
    if (!card) return;

    const statusBadge = document.getElementById(`badge-status-${item.id}`);
    const metaWebp = document.getElementById(`meta-webp-${item.id}`);
    const sizeWebp = document.getElementById(`size-webp-${item.id}`);
    const dimWebp = document.getElementById(`dim-webp-${item.id}`);
    const qualWebp = document.getElementById(`qual-webp-${item.id}`);
    const badgeReduction = document.getElementById(`badge-reduction-${item.id}`);
    const btnDownload = document.getElementById(`btn-download-${item.id}`);

    if (item.status === 'processing') {
        if (statusBadge) {
            statusBadge.className = 'text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-blue-500/10 text-blue-400 border border-blue-500/20 flex items-center gap-1';
            statusBadge.innerHTML = '<span class="material-symbols-outlined text-[12px] animate-spin">sync</span> Convertendo';
        }
    } else if (item.status === 'completed') {
        if (statusBadge) {
            statusBadge.className = 'text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center gap-1';
            statusBadge.innerHTML = '<span class="material-symbols-outlined text-[12px]">check</span> Pronto';
        }

        if (metaWebp && sizeWebp) {
            metaWebp.classList.remove('hidden');
            metaWebp.classList.add('inline-flex');
            sizeWebp.textContent = formatBytes(item.webpSize);
        }

        if (dimWebp && item.width && item.height) {
            dimWebp.classList.remove('hidden');
            dimWebp.textContent = `${item.width}×${item.height}px`;
            if (item.wasResized) {
                dimWebp.className = 'text-[10px] font-bold text-primary font-mono bg-primary/10 border border-primary/20 px-1.5 py-0.5 rounded';
            }
        }

        if (qualWebp) {
            qualWebp.classList.remove('hidden');
            if (item.isLossless) {
                qualWebp.textContent = 'Compressão: Lossless';
            } else {
                const qualityPercent = item.appliedQuality || Math.round(state.quality * 100);
                qualWebp.textContent = `Compressão: ${qualityPercent}%`;
            }
        }

        if (badgeReduction) {
            badgeReduction.classList.remove('hidden');
            if (item.reduction > 0) {
                badgeReduction.className = 'text-xs font-black px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-400 border border-emerald-500/30';
                badgeReduction.textContent = `-${item.reduction}%`;
            } else {
                badgeReduction.className = 'text-xs font-black px-2.5 py-1 rounded-lg bg-yellow-500/20 text-yellow-400 border border-yellow-500/30';
                badgeReduction.textContent = item.reduction < 0 ? `+${Math.abs(item.reduction)}%` : '0%';
                badgeReduction.title = item.reduction < 0 ? 'O arquivo convertido ficou maior que o original. Tente reduzir a qualidade ou ativar o redimensionamento.' : '';
            }
        }

        if (btnDownload && item.downloadUrl) {
            btnDownload.classList.remove('hidden');
            btnDownload.classList.add('inline-flex');
            btnDownload.href = item.downloadUrl;
            btnDownload.download = item.newName;
        }
    } else if (item.status === 'error') {
        if (statusBadge) {
            statusBadge.className = 'text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-full bg-red-500/10 text-red-400 border border-red-500/20';
            statusBadge.textContent = 'Erro';
            statusBadge.title = item.error || 'Erro na conversão';
        }
    }
}

// Remove um arquivo específico e libera memória
function removeFile(id) {
    const item = state.files.get(id);
    if (!item) return;

    if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
    if (item.downloadUrl) URL.revokeObjectURL(item.downloadUrl);

    state.files.delete(id);
    const queueIndex = state.queue.indexOf(id);
    if (queueIndex !== -1) state.queue.splice(queueIndex, 1);

    const card = document.getElementById(`card-${id}`);
    if (card) card.remove();

    if (state.files.size === 0) {
        hideResultsSection();
    }

    updateGlobalStats();
}

// Limpa todos os arquivos da lista
function clearAllFiles() {
    state.files.forEach(item => {
        if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
        if (item.downloadUrl) URL.revokeObjectURL(item.downloadUrl);
    });

    state.files.clear();
    state.queue = [];

    const container = document.getElementById('conversion-items-list');
    if (container) container.innerHTML = '';

    hideResultsSection();
    updateGlobalStats();
}

// Atualiza o painel de estatísticas gerais e habilita o botão ZIP
function updateGlobalStats() {
    const totalFiles = state.files.size;
    let completedCount = 0;
    let totalOriginal = 0;
    let totalConverted = 0;

    state.files.forEach(item => {
        if (item.status === 'completed') {
            completedCount++;
            totalOriginal += item.originalSize;
            totalConverted += item.webpSize;
        }
    });

    const statCountEl = document.getElementById('stat-total-count');
    const statSavingsEl = document.getElementById('stat-total-savings');
    const btnDownloadAll = document.getElementById('btn-download-all-zip');

    if (statCountEl) {
        statCountEl.textContent = `${completedCount} de ${totalFiles} convertidos`;
    }

    if (statSavingsEl) {
        if (completedCount > 0 && totalOriginal > 0) {
            const savedBytes = Math.max(0, totalOriginal - totalConverted);
            const savedPercent = Math.round((savedBytes / totalOriginal) * 100);
            statSavingsEl.textContent = `${formatBytes(savedBytes)} economizados (${savedPercent}%)`;
        } else {
            statSavingsEl.textContent = 'Calculando economia...';
        }
    }

    if (btnDownloadAll) {
        if (completedCount > 0) {
            btnDownloadAll.removeAttribute('disabled');
            btnDownloadAll.classList.remove('opacity-50', 'cursor-not-allowed');
            btnDownloadAll.classList.add('hover:scale-[1.02]');
        } else {
            btnDownloadAll.setAttribute('disabled', 'true');
            btnDownloadAll.classList.add('opacity-50', 'cursor-not-allowed');
            btnDownloadAll.classList.remove('hover:scale-[1.02]');
        }
    }
}

function showResultsSection() {
    const section = document.getElementById('conversion-results-section');
    if (section) section.classList.remove('hidden');
}

function hideResultsSection() {
    const section = document.getElementById('conversion-results-section');
    if (section) section.classList.add('hidden');
}

// Gera e dispara download do pacote ZIP com JSZip (suporta múltiplos formatos na mesma fila)
async function downloadAllAsZip() {
    const completedItems = Array.from(state.files.values()).filter(i => i.status === 'completed' && i.webpBlob);
    if (completedItems.length === 0) return;

    const btn = document.getElementById('btn-download-all-zip');
    const originalText = btn ? btn.innerHTML : '';

    try {
        if (btn) {
            btn.setAttribute('disabled', 'true');
            btn.innerHTML = `
                <span class="material-symbols-outlined text-lg animate-spin">sync</span>
                <span>Gerando arquivo ZIP...</span>
            `;
        }

        if (typeof JSZip === 'undefined') {
            throw new Error('A biblioteca de compactação JSZip não está carregada.');
        }

        const zip = new JSZip();
        const usedNames = new Set();

        completedItems.forEach(item => {
            let filename = item.newName;
            const ext = FORMAT_CONFIG[item.targetFormat]?.ext || '.webp';
            const extRegex = new RegExp(`\\${ext}$`, 'i');

            if (usedNames.has(filename)) {
                let counter = 1;
                const base = filename.replace(extRegex, '');
                while (usedNames.has(`${base}_${counter}${ext}`)) {
                    counter++;
                }
                filename = `${base}_${counter}${ext}`;
            }
            usedNames.add(filename);

            zip.file(filename, item.webpBlob);
        });

        const zipBlob = await zip.generateAsync({
            type: 'blob',
            compression: 'DEFLATE',
            compressionOptions: { level: 6 }
        });

        const zipUrl = URL.createObjectURL(zipBlob);
        const a = document.createElement('a');
        a.href = zipUrl;
        a.download = `suainternet-imagens-otimizadas-${Date.now()}.zip`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);

        setTimeout(() => URL.revokeObjectURL(zipUrl), 2000);

    } catch (err) {
        console.error('[Download ZIP Error]', err);
        alert('Ocorreu um erro ao gerar o arquivo ZIP: ' + err.message);
    } finally {
        if (btn) {
            btn.removeAttribute('disabled');
            btn.innerHTML = originalText;
        }
    }
}

// Configuração de Event Listeners ao iniciar
document.addEventListener('DOMContentLoaded', () => {
    initWorkerPool();

    const dropzone = document.getElementById('conversor-dropzone');
    const fileInput = document.getElementById('conversor-file-input');
    const formatBtns = document.querySelectorAll('.format-select-btn');
    const qualityBox = document.getElementById('conversor-quality-box');
    const qualityLabel = document.getElementById('conversor-quality-label');
    const qualitySlider = document.getElementById('conversor-quality-slider');
    const qualityVal = document.getElementById('conversor-quality-val');
    const qualityHint = document.getElementById('conversor-quality-hint');
    const btnDownloadAll = document.getElementById('btn-download-all-zip');
    const btnClearAll = document.getElementById('btn-clear-all');
    const btnAddMore = document.getElementById('btn-add-more');

    // Seletor de Formato de Saída (WebP, AVIF, JPG, PNG)
    if (formatBtns.length > 0) {
        formatBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const selectedFormat = btn.getAttribute('data-format');
                if (!selectedFormat || !FORMAT_CONFIG[selectedFormat]) return;

                state.outputFormat = selectedFormat;
                const info = FORMAT_CONFIG[selectedFormat];

                // Atualiza estilo ativo dos botões
                formatBtns.forEach(b => {
                    b.className = 'format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center gap-1.5';
                });
                btn.className = 'format-select-btn px-4 py-2 rounded-xl text-xs font-black bg-primary text-white border border-primary transition-all flex items-center justify-center gap-1.5 shadow-lg';

                // Atualiza rótulo do slider de qualidade conforme o formato
                if (qualityLabel) {
                    qualityLabel.textContent = `Qualidade da Compressão ${info.label}:`;
                }

                if (info.lossless) {
                    if (qualitySlider) qualitySlider.disabled = true;
                    if (qualityBox) qualityBox.classList.add('opacity-60');
                    if (qualityVal) qualityVal.textContent = '100%';
                    if (qualityHint) qualityHint.textContent = '(PNG é Lossless / Sem perdas)';
                } else {
                    if (qualitySlider) qualitySlider.disabled = false;
                    if (qualityBox) qualityBox.classList.remove('opacity-60');
                    if (qualityVal) qualityVal.textContent = `${Math.round(state.quality * 100)}%`;
                    if (qualityHint) qualityHint.textContent = selectedFormat === 'avif' ? '(Escala ajustada para AVIF)' : '(Padrão recomendado)';
                }
            });
        });
    }

    // Slider de Qualidade
    if (qualitySlider && qualityVal) {
        qualitySlider.addEventListener('input', (e) => {
            const val = parseInt(e.target.value, 10);
            state.quality = val / 100;
            qualityVal.textContent = `${val}%`;
        });
    }

    // Clique e Acessibilidade via Teclado na Dropzone
    if (dropzone && fileInput) {
        dropzone.addEventListener('click', () => {
            fileInput.click();
        });

        dropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ' || e.keyCode === 13 || e.keyCode === 32) {
                e.preventDefault();
                fileInput.click();
            }
        });

        fileInput.addEventListener('change', (e) => {
            addFiles(e.target.files);
            e.target.value = '';
        });

        ['dragenter', 'dragover'].forEach(eventName => {
            dropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('border-primary', 'bg-primary/5', 'scale-[1.01]');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('border-primary', 'bg-primary/5', 'scale-[1.01]');
            }, false);
        });

        dropzone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            addFiles(files);
        }, false);
    }

    // Controle Pro: Redimensionamento Automático
    const resizeEnable = document.getElementById('conversor-resize-enable');
    const resizeWidthInput = document.getElementById('conversor-resize-width');
    const presetButtons = document.querySelectorAll('.preset-resize-btn');

    if (resizeEnable) {
        resizeEnable.addEventListener('change', (e) => {
            state.resizeEnabled = e.target.checked;
        });
    }

    if (resizeWidthInput) {
        resizeWidthInput.addEventListener('input', (e) => {
            const val = parseInt(e.target.value, 10);
            if (!isNaN(val) && val > 0) {
                state.resizeMaxWidth = val;
            }
        });
    }

    presetButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const w = parseInt(btn.getAttribute('data-width'), 10);
            if (w && resizeWidthInput) {
                resizeWidthInput.value = w;
                state.resizeMaxWidth = w;
                if (resizeEnable) {
                    resizeEnable.checked = true;
                    state.resizeEnabled = true;
                }
            }
        });
    });

    // Controle Pro: Preservação de Metadados EXIF
    const exifRadios = document.querySelectorAll('input[name="conversor-exif-mode"]');
    exifRadios.forEach(radio => {
        radio.addEventListener('change', (e) => {
            state.exifMode = e.target.value;
        });
    });

    if (btnAddMore && fileInput) {
        btnAddMore.addEventListener('click', () => {
            fileInput.click();
        });
    }

    if (btnDownloadAll) {
        btnDownloadAll.addEventListener('click', downloadAllAsZip);
    }

    if (btnClearAll) {
        btnClearAll.addEventListener('click', clearAllFiles);
    }

    const alertCloseBtn = document.getElementById('conversor-alert-close');
    if (alertCloseBtn) {
        alertCloseBtn.addEventListener('click', hideFormatErrorNotification);
    }

    window.addEventListener('beforeunload', () => {
        state.files.forEach(item => {
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            if (item.downloadUrl) URL.revokeObjectURL(item.downloadUrl);
        });
        state.workerPool.forEach(worker => worker.terminate());
    });
});