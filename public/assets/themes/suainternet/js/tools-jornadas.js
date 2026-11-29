/**
 * Jornadas - Simulador ao Vivo de Telemetria (CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var secondsAgo = 3;
        var reliabilityEl = document.getElementById('reliabilityIndicator');
        var speedEl = document.getElementById('telSpeed');
        var vehicleLabel = document.getElementById('vehicleLabel');

        if (!reliabilityEl && !speedEl && !vehicleLabel) return;

        window.setInterval(function () {
            secondsAgo++;
            if (secondsAgo > 6) {
                secondsAgo = 1;
                var newSpeed = Math.floor(82 + Math.random() * 5);
                if (speedEl) speedEl.textContent = newSpeed + ' km/h';
                if (vehicleLabel) vehicleLabel.textContent = newSpeed + ' km/h';
            }

            if (reliabilityEl) {
                reliabilityEl.replaceChildren();
                var dot = document.createElement('span');
                dot.className = 'w-2 h-2 rounded-full bg-emerald-400 animate-pulse';
                reliabilityEl.appendChild(dot);
                reliabilityEl.appendChild(document.createTextNode(' 📍 Atualizado há ' + secondsAgo + 's'));
            }
        }, 3000);
    });
})();
