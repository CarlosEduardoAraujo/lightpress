/**
 * Melhorador de Prompts - Script Client-Side (CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var promptInput = document.getElementById('promptInput');
        var btnMelhorar = document.getElementById('btn-melhorar-prompt');
        var btnCopy = document.getElementById('btn-copy-prompt');
        var copyLabel = document.getElementById('copyPromptLabel');
        var promptMelhoradoEl = document.getElementById('promptMelhorado');
        var sugestoesEl = document.getElementById('sugestoes');
        var scoreEl = document.getElementById('score');
        var resultadoDiv = document.getElementById('resultado');

        function melhorarPrompt() {
            if (!promptInput) return;
            var input = promptInput.value.trim();

            if (!input) {
                promptInput.classList.add('border-primary/50');
                setTimeout(function () {
                    promptInput.classList.remove('border-primary/50');
                }, 500);
                return;
            }

            var melhorado = 'Atue como um especialista sênior no assunto.\n\n'
                + 'CONTEÚDO BASE: ' + input + '\n\n'
                + 'OBJETIVO: Fornecer uma resposta clara, estruturada e prática, otimizada para o modelo de linguagem utilizado.\n\n'
                + 'DIRETRIZES:\n'
                + '1. Use terminologia técnica precisa.\n'
                + '2. Divida os conceitos complexos em tópicos.\n'
                + '3. Inclua exemplos reais sempre que possível.\n'
                + '4. Forneça uma conclusão orientada à ação.';

            var sugestoes = [
                'Adicione mais contexto específico sobre o público-alvo',
                'Defina um tom de voz (ex: Profissional, Criativo, Acadêmico)',
                'Especifique o formato de saída desejado (Tabela, Markdown, JSON)',
                'Inclua restrições do que NÃO deve ser mencionado'
            ];

            var scoreValue = Math.min(10, Math.floor(input.length / 15) + 2);

            if (promptMelhoradoEl) {
                promptMelhoradoEl.textContent = melhorado;
            }

            if (sugestoesEl) {
                sugestoesEl.replaceChildren();
                sugestoes.forEach(function (s) {
                    var li = document.createElement('li');
                    li.className = 'flex items-center gap-3 text-muted text-sm hover:text-white transition-colors py-1';

                    var icon = document.createElement('span');
                    icon.className = 'material-symbols-outlined text-primary text-[14px]';
                    icon.textContent = 'chevron_right';

                    var textSpan = document.createElement('span');
                    textSpan.textContent = s;

                    li.appendChild(icon);
                    li.appendChild(textSpan);
                    sugestoesEl.appendChild(li);
                });
            }

            if (scoreEl) {
                scoreEl.textContent = scoreValue + '/10';
            }

            if (resultadoDiv) {
                resultadoDiv.classList.remove('hidden');
                resultadoDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        function copyOptimizedPrompt() {
            if (!promptMelhoradoEl) return;
            var text = promptMelhoradoEl.textContent || '';
            if (!text) return;

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    if (copyLabel) {
                        var prev = copyLabel.textContent;
                        copyLabel.textContent = 'Prompt Copiado!';
                        setTimeout(function () { copyLabel.textContent = prev; }, 2000);
                    }
                }).catch(function () {});
            }
        }

        if (btnMelhorar) btnMelhorar.addEventListener('click', melhorarPrompt);
        if (btnCopy) btnCopy.addEventListener('click', copyOptimizedPrompt);
    });
})();
