/**
 * Gerador de Senhas Seguras - Script Client-Side (CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var lengthInput = document.getElementById('length');
        var lengthVal = document.getElementById('lengthVal');
        var btnGenerate = document.getElementById('btn-generate-password');
        var btnCopy = document.getElementById('btn-copy-password');
        var resultEl = document.getElementById('result');
        var copyBadge = document.getElementById('copyBadge');

        if (lengthInput && lengthVal) {
            lengthInput.addEventListener('input', function () {
                lengthVal.textContent = lengthInput.value;
            });
        }

        function randomInt(max) {
            if (window.crypto && window.crypto.getRandomValues) {
                var arr = new Uint32Array(1);
                window.crypto.getRandomValues(arr);
                return arr[0] % max;
            }
            return Math.floor(Math.random() * max);
        }

        function generatePassword() {
            if (!lengthInput || !resultEl) return;
            var length = parseInt(lengthInput.value, 10) || 12;
            var upperEl = document.getElementById('uppercase');
            var lowerEl = document.getElementById('lowercase');
            var numbersEl = document.getElementById('numbers');
            var symbolsEl = document.getElementById('symbols');

            var upper = upperEl ? upperEl.checked : false;
            var lower = lowerEl ? lowerEl.checked : false;
            var numbers = numbersEl ? numbersEl.checked : false;
            var symbols = symbolsEl ? symbolsEl.checked : false;

            var upperChars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            var lowerChars = 'abcdefghijklmnopqrstuvwxyz';
            var numberChars = '0123456789';
            var symbolChars = '!@#$%^&*()_+{}[]<>?/';

            var allChars = '';
            var mandatory = [];
            if (upper) {
                allChars += upperChars;
                mandatory.push(upperChars.charAt(randomInt(upperChars.length)));
            }
            if (lower) {
                allChars += lowerChars;
                mandatory.push(lowerChars.charAt(randomInt(lowerChars.length)));
            }
            if (numbers) {
                allChars += numberChars;
                mandatory.push(numberChars.charAt(randomInt(numberChars.length)));
            }
            if (symbols) {
                allChars += symbolChars;
                mandatory.push(symbolChars.charAt(randomInt(symbolChars.length)));
            }

            if (allChars === '') {
                resultEl.classList.add('border-primary');
                setTimeout(function () {
                    resultEl.classList.remove('border-primary');
                }, 500);
                return;
            }

            var chars = mandatory.slice();
            for (var i = chars.length; i < length; i++) {
                chars.push(allChars.charAt(randomInt(allChars.length)));
            }

            // Fisher-Yates shuffle
            for (var j = chars.length - 1; j > 0; j--) {
                var k = randomInt(j + 1);
                var tmp = chars[j];
                chars[j] = chars[k];
                chars[k] = tmp;
            }

            resultEl.value = chars.join('');
        }

        function showCopySuccess() {
            if (!copyBadge) return;
            copyBadge.classList.remove('opacity-0', 'translate-y-2');
            copyBadge.classList.add('opacity-100', 'translate-y-0');
            setTimeout(function () {
                copyBadge.classList.add('opacity-0', 'translate-y-2');
                copyBadge.classList.remove('opacity-100', 'translate-y-0');
            }, 2000);
        }

        function copyPassword() {
            if (!resultEl || !resultEl.value || resultEl.value === resultEl.placeholder) return;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(resultEl.value).then(showCopySuccess).catch(function () {});
                return;
            }
            resultEl.select();
            try {
                if (document.execCommand('copy')) {
                    showCopySuccess();
                }
            } catch (e) {}
        }

        if (btnGenerate) btnGenerate.addEventListener('click', generatePassword);
        if (btnCopy) btnCopy.addEventListener('click', copyPassword);
    });
})();
