/**
 * Inicializador de configuração do Upscaler IA (CSP-safe)
 */
(function () {
    'use strict';
    var cfg = document.getElementById('upscaler-config');
    if (cfg) {
        window.SUAINTERNET_ASSETS_URI = cfg.getAttribute('data-assets-uri') || '/assets/themes/suainternet';
        window.SUAINTERNET_UPSCALER_WORKER_URL = cfg.getAttribute('data-worker-url') || '';
        window.SUAINTERNET_UPSCALER_CACHE_BUST = cfg.getAttribute('data-cache-bust') || '';
    }
})();
