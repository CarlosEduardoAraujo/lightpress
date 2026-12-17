<?php
declare(strict_types=1);

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="flex flex-col gap-4 mb-16 max-w-3xl">
        <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">Automação &amp; Monitoramento Contínuo</span>
        <h1 class="text-4xl md:text-5xl font-black leading-tight tracking-tight">Bot de Monitoramento de Conteúdo e Notificações em Tempo Real</h1>
        <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
        <p class="text-muted text-lg leading-relaxed mt-2">
            Um sistema autônomo e resiliente desenvolvido para monitorar canais do YouTube e transmissões da Twitch em tempo real, despachando notificações personalizadas e instantâneas para grupos do WhatsApp Web e múltiplos Webhooks (Discord e chat corporativo).
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center mb-24">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">smart_toy</span>
                </span>
                <h2 class="text-2xl font-bold text-white">O que fizemos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed">
                Desenvolvemos um orquestrador centralizado em Python capaz de cobrir todo o ciclo de vida do conteúdo de criadores e comunidades. O bot detecta automaticamente quando uma transmissão ao vivo tem início, quando um novo vídeo tradicional entra no ar ou quando um novo Short é publicado.
            </p>
            <p class="text-muted text-lg leading-relaxed">
                Assim que a mídia é confirmada, o sistema formata mensagens enriquecidas e dispara simultaneamente para grupos de WhatsApp Web e canais do Discord com miniaturas em alta resolução, eliminando qualquer necessidade de postagem manual pelos administradores.
            </p>
            <div class="flex flex-wrap gap-2 pt-2">
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">YouTube Lives &amp; Videos</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">Twitch Helix API</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">WhatsApp Web Automation</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">Discord Rich Embeds</span>
            </div>
        </div>
        <div class="relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <div class="relative rounded-2xl shadow-2xl w-full glass-card border border-white/10 p-8 overflow-hidden bg-[#0d1117]/80">
                <div class="flex items-center justify-between pb-6 border-b border-white/10 mb-6">
                    <div class="flex items-center gap-2">
                        <span class="w-3 h-3 rounded-full bg-red-500/80"></span>
                        <span class="w-3 h-3 rounded-full bg-yellow-500/80"></span>
                        <span class="w-3 h-3 rounded-full bg-green-500/80"></span>
                        <span class="text-xs text-muted font-mono ml-2">architecture_overview.py</span>
                    </div>
                    <span class="text-xs font-mono text-primary uppercase tracking-wider font-bold">24/7 Service</span>
                </div>
                <div class="space-y-4 font-mono text-xs text-white/80">
                    <div class="p-3 rounded-lg bg-black/40 border border-white/5 flex items-center justify-between">
                        <span class="text-red-400 font-semibold flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">play_circle</span> YouTube Live &amp; RSS
                        </span>
                        <span class="text-emerald-400 text-[11px]">Playwright + RSS Feed</span>
                    </div>
                    <div class="p-3 rounded-lg bg-black/40 border border-white/5 flex items-center justify-between">
                        <span class="text-purple-400 font-semibold flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">sensors</span> Twitch Streams
                        </span>
                        <span class="text-emerald-400 text-[11px]">OAuth2 Helix API</span>
                    </div>
                    <div class="flex justify-center my-1 text-primary">
                        <span class="material-symbols-outlined">south</span>
                    </div>
                    <div class="p-3 rounded-lg bg-primary/10 border border-primary/20 text-center font-bold text-white">
                        ⚡ Orquestrador Python &amp; state.json (Deduplicação Ativa)
                    </div>
                    <div class="flex justify-center my-1 text-primary">
                        <span class="material-symbols-outlined">south</span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-3 rounded-lg bg-black/40 border border-white/5 text-center">
                            <span class="text-green-400 font-semibold block">WhatsApp Web</span>
                            <span class="text-muted text-[10px]">Playwright Persistent</span>
                        </div>
                        <div class="p-3 rounded-lg bg-black/40 border border-white/5 text-center">
                            <span class="text-indigo-400 font-semibold block">Discord / Webhook</span>
                            <span class="text-muted text-[10px]">Rich Embeds + Capas</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center mb-24">
        <div class="order-2 lg:order-1 relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <div class="relative rounded-2xl shadow-2xl w-full glass-card border border-white/10 p-6 bg-[#0d1117]/90 font-mono text-xs overflow-x-auto text-white/90">
                <div class="text-muted mb-3 flex items-center justify-between">
                    <span># Estrutura modular e resiliente</span>
                    <span class="text-primary text-[10px] uppercase font-bold">Python 3.8+</span>
                </div>
                <pre class="leading-relaxed text-[11px] text-white/80"><code>bot-youtube-whatsapp/
├── bot.py                     # Orquestrador contínuo
├── youtube_monitor.py         # Lives via Playwright
├── youtube_content_monitor.py # Vídeos &amp; Shorts (RSS)
├── twitch_monitor.py          # Lives via API Helix
├── whatsapp_sender.py         # Automação WhatsApp Web
├── webhook_sender.py          # Envio Discord &amp; Chat
├── state_manager.py           # Persistência (state.json)
├── config.yaml                # Credenciais e switches
└── logs/                      # Rotação de logs 5MB max</code></pre>
            </div>
        </div>
        <div class="order-1 lg:order-2 flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">settings_suggest</span>
                </span>
                <h2 class="text-2xl font-bold text-white">Como fizemos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed mb-4">
                A engenharia da solução foi desenhada para operar ininterruptamente com consumo mínimo de recursos, apoiando-se em pilares fundamentais:
            </p>
            <div class="grid gap-6">
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">bolt</span>
                        Detecção Rápida com Zero Cota Excedida
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Integração do feed RSS oficial do YouTube para novas publicações com classificação dinâmica entre Vídeos regulares e Shorts via redirecionamento de rota. Monitoramento de lives da Twitch diretamente na API oficial Helix e verificação avançada do YouTube com Chromium headless.
                    </p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">verified</span>
                        Entrega Confiável no WhatsApp Web
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Uso de sessão persistente do navegador para dispensar autenticação via QR Code recorrente, com confirmação real do status de recebimento da mensagem (<code class="text-primary">msg-check</code>) antes de atualizar o histórico.
                    </p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">memory</span>
                        Persistência Inteligente &amp; Proteção de Disco
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Gerenciamento de estado em <code class="text-primary">state.json</code> evitando notificações repetidas após reinicializações e sistema de logs com rotação automática (<code class="text-primary">RotatingFileHandler</code>) limitado a 20 MB totais, ideal para servidores Linux e Raspberry Pi.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">workspace_premium</span>
                </span>
                <h2 class="text-2xl font-bold text-white">Resultados obtidos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed">
                A implementação proporcionou um salto na velocidade de engajamento do público e na automação das operações de mídia da comunidade:
            </p>
            <ul class="flex flex-col gap-4">
                <li class="flex gap-4">
                    <span class="text-primary font-bold">01.</span>
                    <div>
                        <strong class="text-white block">Notificações em Menos de 60 Segundos</strong>
                        <span class="text-muted text-sm italic">O público recebe os avisos de lives e vídeos quase que instantaneamente, alavancando os primeiros minutos cruciais de audiência.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">02.</span>
                    <div>
                        <strong class="text-white block">Zero Intervenção Manual</strong>
                        <span class="text-muted text-sm italic">Eliminou completamente o tempo gasto por administradores para copiar links, gerar artes e publicar manualmente nos grupos e canais.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">03.</span>
                    <div>
                        <strong class="text-white block">Operação 24/7 Resiliente em Raspberry Pi</strong>
                        <span class="text-muted text-sm italic">Configurado como serviço nativo de sistema (systemd) com recuperação automática de falhas e consumo mínimo de CPU e memória.</span>
                    </div>
                </li>
            </ul>
            <div class="pt-4">
                <a href="/portfolio/" class="inline-flex items-center gap-2 text-primary font-bold hover:gap-4 transition-all">
                    <span class="material-symbols-outlined">arrow_back</span>
                    <span>Voltar para o Portfólio</span>
                </a>
            </div>
        </div>
        <div class="relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <div class="relative rounded-2xl shadow-2xl w-full glass-card border border-white/10 p-8 bg-[#0d1117]/80">
                <h3 class="text-white text-xl font-bold mb-6 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">analytics</span>
                    Métricas de Desempenho do Sistema
                </h3>
                <div class="grid grid-cols-2 gap-4">
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">&lt; 60s</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Tempo de Detecção</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">100%</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Autônomo</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">4+</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Canais &amp; Destinos</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">&lt; 20 MB</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Espaço em Disco</span>
                    </div>
                </div>
                <div class="mt-6 p-4 rounded-xl bg-primary/10 border border-primary/20 text-center">
                    <span class="text-xs text-primary font-semibold block">Pronto para Ambientes Críticos</span>
                    <span class="text-[11px] text-white/70">Testado e executado sob Linux/Raspberry Pi com alta estabilidade.</span>
                </div>
            </div>
        </div>
    </div>

    <section id="diagnostico" class="py-20 lg:py-28 border-t border-white/10 mt-20">
        <div class="glass-card rounded-[3rem] p-8 sm:p-14 lg:p-16 border border-white/15 bg-gradient-to-br from-neutral-950 via-[#111111] to-black shadow-2xl relative overflow-hidden">
            <div class="absolute -top-32 -left-32 w-80 h-80 bg-red-600/15 rounded-full blur-[100px] pointer-events-none"></div>
            <div class="absolute -bottom-32 -right-32 w-80 h-80 bg-primary/20 rounded-full blur-[100px] pointer-events-none"></div>

            <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                <div class="lg:col-span-6 flex flex-col gap-6">
                    <span class="text-primary font-bold uppercase tracking-widest text-xs inline-flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-primary animate-ping"></span>
                        Consultoria &amp; Automação Personalizada
                    </span>

                    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight text-white">
                        Pronto para automatizar a distribuição do seu <span class="text-primary">conteúdo e comunidade</span>?
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        Conecte seu canal do YouTube, Twitch e grupos do WhatsApp/Discord sem dor de cabeça. Nossa equipe de engenharia estrutura sua solução com entrega em tempo real, sem dependência de processos manuais.
                    </p>

                    <div class="space-y-3 pt-2">
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Diagnóstico preliminar da infraestrutura e volume de mensagens</span>
                        </div>
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Integração multicanal personalizada (WhatsApp Web, Discord, APIs)</span>
                        </div>
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Configuração resiliente 24/7 em seu servidor ou Raspberry Pi</span>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-6">
                    <div data-contact-wrap class="bg-black/60 rounded-3xl p-6 sm:p-10 border border-white/10 backdrop-blur-xl shadow-xl">
                        <div class="hidden" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                        </div>
                        <form data-contact-form data-servico="Bot de Monitoramento & Automação" data-form-load-time="<?= time() ?>" method="POST" action="/api/leads/contact" toolname="request_bot_automation_quote" tooldescription="Solicitar projeto ou orçamento de Bot de Monitoramento e Automação para YouTube, Twitch, WhatsApp ou Discord." class="space-y-5">
                            <div class="js-contact-feedback si-form-feedback" role="status"></div>

                            <div>
                                <label for="empresa_ou_canal" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    Canal, Streamer ou Projeto <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">smart_display</span>
                                    <input type="text" id="empresa_ou_canal" name="empresa_ou_canal" required toolparamdescription="Nome ou URL do canal, streamer ou projeto." placeholder="Ex: youtube.com/@seucanal ou Nome do Projeto" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="bot-nome" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    Seu Nome Completo <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">person</span>
                                    <input type="text" id="bot-nome" name="nome" required toolparamdescription="Nome completo da pessoa solicitante." placeholder="Ex: Carlos Silva" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="bot-contato" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    WhatsApp ou E-mail Corporativo <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">contact_phone</span>
                                    <input type="text" id="bot-contato" name="contato" required toolparamdescription="Número de WhatsApp ou endereço de e-mail para retorno." placeholder="(11) 99999-9999 ou contato@suaempresa.com" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="bot-objetivo" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    O que você precisa automatizar? <span class="text-muted text-[10px]">(Opcional)</span>
                                </label>
                                <select id="bot-objetivo" name="objetivo" toolparamdescription="Tipo de automação ou integração desejada." class="w-full bg-[#161616] border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:outline-none focus:border-primary transition-all">
                                    <option value="Notificações automáticas de Lives e Vídeos">Notificações automáticas de Lives e Vídeos (YouTube / Twitch)</option>
                                    <option value="Automação e disparos em grupos de WhatsApp Web">Automação e disparos em grupos de WhatsApp Web</option>
                                    <option value="Integração de Webhooks com Discord e Chats">Integração de Webhooks com Discord e Chats</option>
                                    <option value="Implantação de Bot 24/7 em Raspberry Pi / Servidor">Implantação de Bot 24/7 em Raspberry Pi / Servidor Linux</option>
                                </select>
                            </div>

                            <button type="submit" class="w-full bg-primary hover:bg-red-700 text-white font-bold py-4 rounded-xl text-base transition-all transform hover:scale-[1.02] shadow-xl shadow-primary/30 flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined">rocket_launch</span>
                                Solicitar Projeto de Automação
                            </button>

                            <p class="text-[11px] text-muted text-center leading-normal">
                                Seus dados são confidenciais e protegidos pela LGPD. Não enviamos spam.
                            </p>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
