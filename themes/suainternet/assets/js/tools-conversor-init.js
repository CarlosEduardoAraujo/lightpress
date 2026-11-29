/**
 * Inicializador de configuração do Conversor JPG/WebP/AVIF (CSP-safe)
 */
(function () {
    'use strict';
    var cfg = document.getElementById('conversor-config');
    if (cfg) {
        window.SUAINTERNET_ASSETS_URI = cfg.getAttribute('data-assets-uri') || '/assets/themes/suainternet';
        window.SUAINTERNET_WORKER_VER = cfg.getAttribute('data-worker-ver') || '';
    }
})();
