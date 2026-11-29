/**
 * Rastreador GPS ao Vivo - SuaInternet.COM (CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var cfgEl = document.getElementById('tracker-config');
        if (!cfgEl || typeof L === 'undefined') return;

        var ENDPOINT_GPS = cfgEl.getAttribute('data-endpoint') || '';
        if (!ENDPOINT_GPS) return;

        var map = L.map('map').setView([-14.4772681, -46.4927017], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        function getStorage(key, defaultVal) {
            try {
                var val = localStorage.getItem(key);
                return val !== null ? val : defaultVal;
            } catch (e) {
                return defaultVal;
            }
        }

        function setStorage(key, val) {
            try { localStorage.setItem(key, val); } catch (e) {}
        }

        function removeStorage(key) {
            try { localStorage.removeItem(key); } catch (e) {}
        }

        function playNotificationAudio() {
            try {
                var audioToggle = document.getElementById('audioToggle');
                var audioEl = document.getElementById('demo');
                if (audioEl && audioToggle && audioToggle.checked) {
                    var playPromise = audioEl.play();
                    if (playPromise !== undefined && typeof playPromise.catch === 'function') {
                        playPromise.catch(function () {});
                    }
                }
            } catch (e) {}
        }

        function requestUrl(url, callback) {
            var separator = url.indexOf('?') !== -1 ? '&' : '?';
            var noCacheUrl = url + separator + '_nocache=' + new Date().getTime();

            var xhr = new XMLHttpRequest();
            xhr.open('GET', noCacheUrl, true);
            xhr.onreadystatechange = function () {
                if (xhr.readyState === 4) {
                    if (xhr.status >= 200 && xhr.status < 300) {
                        callback(null, xhr.responseText);
                    } else {
                        callback(new Error('Status HTTP: ' + xhr.status));
                    }
                }
            };
            xhr.onerror = function () {
                callback(new Error('Erro de rede na requisição'));
            };
            xhr.send();
        }

        var state = {
            dateAtual: getStorage('DateAtual' + ENDPOINT_GPS, 'vazio'),
            latAtual: parseFloat(getStorage('LatitudeAtual' + ENDPOINT_GPS, '0')) || 0,
            lonAtual: parseFloat(getStorage('LongitudeAtual' + ENDPOINT_GPS, '0')) || 0
        };

        function escapeText(val) {
            return String(val === undefined || val === null ? '' : val)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function popupHtml(props, label) {
            return "<i class='material-icons md-12'>location_on</i>" + escapeText(label)
                + "<br><i class='material-icons md-12'>looks</i>Velocidade: " + escapeText(props.speed) + " Km/h"
                + "<br><i class='material-icons md-12'>battery_std</i>Bateria: " + escapeText(props.battery) + "%"
                + "<br><i class='material-icons md-12'>date_range</i>Data: " + escapeText(props.date);
        }

        var interacaoCount = 0;
        var marcadorAtual = null;
        var trackerTimer = null;

        function stopTracker() {
            if (trackerTimer) {
                clearInterval(trackerTimer);
                trackerTimer = null;
            }
        }

        function getBatteryIcon(battery) {
            var pct = Math.max(0, Math.min(100, battery));
            var hue = (pct / 100) * 120;
            var color = 'hsl(' + hue + ', 100%, 45%)';

            var svg = '<svg width="30" height="42" viewBox="0 0 24 36" xmlns="http://www.w3.org/2000/svg">'
                + '<path d="M12 0C5.373 0 0 5.373 0 12c0 8.438 11.23 23.01 11.605 23.498.204.267.59.267.79 0C12.77 35.01 24 20.438 24 12 24 5.373 18.627 0 12 0zm0 17.5c-3.038 0-5.5-2.462-5.5-5.5S8.962 6.5 12 6.5s5.5 2.462 5.5 5.5-2.462 5.5-5.5 5.5z" fill="' + color + '" stroke="#333" stroke-width="1.5"/>'
                + '</svg>';

            return L.divIcon({
                className: 'custom-battery-pin',
                html: svg,
                iconSize: [30, 42],
                iconAnchor: [15, 42],
                popupAnchor: [0, -40]
            });
        }

        function movemarker() {
            requestUrl(ENDPOINT_GPS, function (err, data) {
                if (err || !data || data.trim() === '') return;

                if (data.trim() === '0,0,0,0,0') {
                    stopTracker();
                    removeStorage('DateAtual' + ENDPOINT_GPS);
                    removeStorage('LatitudeAtual' + ENDPOINT_GPS);
                    removeStorage('LongitudeAtual' + ENDPOINT_GPS);

                    if (marcadorAtual !== null) {
                        var textoFim = "<div style='text-align:center;'><i class='material-icons' style='color:red; font-size:24px;'>location_off</i><br><b>Viagem Encerrada</b><br><small>Chegou ao destino final.</small></div>";
                        marcadorAtual.setPopupContent(textoFim);
                        marcadorAtual.setTooltipContent('Viagem Encerrada');
                        marcadorAtual.setOpacity(0.6);
                        marcadorAtual.openPopup();
                    }
                    return;
                }

                var vals = data.split(',');
                if (vals.length < 5) return;

                var latv = parseFloat(vals[0]);
                var lonv = parseFloat(vals[1]);
                var speed = parseFloat(vals[2]);
                var bateria = parseFloat(vals[3]);
                var date = vals[4].trim();

                if (isNaN(latv) || isNaN(lonv)) return;

                var text = popupHtml({ speed: speed, battery: bateria, date: date }, 'Posição Atual');

                if (marcadorAtual === null) {
                    marcadorAtual = L.marker([latv, lonv], { icon: getBatteryIcon(bateria) }).bindPopup(text).bindTooltip(text).addTo(map);
                    map.setView([latv, lonv], 16);
                    playNotificationAudio();
                } else {
                    marcadorAtual.setLatLng([latv, lonv]);
                    marcadorAtual.setIcon(getBatteryIcon(bateria));
                    marcadorAtual.setPopupContent(text);
                    marcadorAtual.setTooltipContent(text);
                }

                if (state.dateAtual !== date) {
                    state.dateAtual = date;
                    setStorage('DateAtual' + ENDPOINT_GPS, date);
                    interacaoCount++;

                    var textInteracao = popupHtml({ speed: speed, battery: bateria, date: date }, 'Interação: ' + interacaoCount);
                    marcadorAtual.setPopupContent(textInteracao);
                    marcadorAtual.setTooltipContent(textInteracao);
                    map.setView([latv, lonv], 16);
                    playNotificationAudio();
                }

                if (state.latAtual !== 0 && (latv !== state.latAtual || lonv !== state.lonAtual)) {
                    L.polyline([[state.latAtual, state.lonAtual], [latv, lonv]], { color: 'blue', weight: 3 }).addTo(map);
                }

                state.latAtual = latv;
                state.lonAtual = lonv;
                setStorage('LatitudeAtual' + ENDPOINT_GPS, String(latv));
                setStorage('LongitudeAtual' + ENDPOINT_GPS, String(lonv));
            });
        }

        movemarker();
        trackerTimer = window.setInterval(movemarker, 30000);
    });
})();
