<?php
declare(strict_types=1);

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="flex flex-col gap-4 mb-16 max-w-3xl">
        <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">WebRTC • Áudio IA • E2EE Zero-Knowledge • 60 FPS</span>
        <h1 class="text-4xl md:text-5xl font-black leading-tight tracking-tight">Sua Tech Lab - Chat: Plataforma Self-Hosted de Voz, Streaming 60 FPS e Criptografia E2EE</h1>
        <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
        <p class="text-muted text-lg leading-relaxed mt-2">
            Uma plataforma autônoma e de alto desempenho para comunicação em tempo real (voz, vídeo e chat de texto) inspirada no Discord e desenhada sob medida para comunidades exigentes e automobilismo virtual (sim-racing). Desenvolvida com arquitetura zero-bundler, cancelamento de ruído neural por IA no cliente, cofre criptográfico Zero-Knowledge e persistência SQLite WAL para máxima estabilidade 24/7.
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center mb-24">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">forum</span>
                </span>
                <h2 class="text-2xl font-bold text-white">O que fizemos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed">
                Desenvolvemos do zero uma solução self-hosted completa para substituir a dependência de plataformas proprietárias com planos restritivos ou custos por usuário. O <strong class="text-white">Sua Tech Lab - Chat</strong> integra transmissão de tela a 60 FPS com <code class="text-primary">contentHint: motion</code> e aceleração por hardware (NVENC, AMD VCE/VCN e QuickSync), mantendo fidelidade absoluta em jogos de alta velocidade e telemetria.
            </p>
            <p class="text-muted text-lg leading-relaxed">
                Implementamos um motor de mixagem de áudio via Web Audio API que soma o som do simulador à voz do piloto sem retorno de eco, permitindo controle independente de volume por transmissão (0% a 200%). No chat privado, integramos Criptografia de Ponta a Ponta (E2EE) com Cofre Zero-Knowledge nativo via W3C WebCrypto API (ECDH P-256 e AES-GCM-256), assegurando que nem administradores do servidor possam ler o conteúdo das mensagens.
            </p>
            <div class="flex flex-wrap gap-2 pt-2">
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">WebRTC Mesh 60 FPS</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">Mixagem Web Audio (0-200%)</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">RNNoise IA (0% CPU Servidor)</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">E2EE Zero-Knowledge ECDH</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">SQLite WAL Mode</span>
                <span class="px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-white/80 font-medium">PWA Mobile-Ready</span>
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
                        <span class="text-xs text-muted font-mono ml-2">stl_chat_architecture.js</span>
                    </div>
                    <span class="text-xs font-mono text-primary uppercase tracking-wider font-bold">Ultra Low Latency</span>
                </div>
                <div class="space-y-4 font-mono text-xs text-white/80">
                    <div class="p-3 rounded-lg bg-black/40 border border-white/5 flex items-center justify-between">
                        <span class="text-red-400 font-semibold flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">speed</span> Stream 60 FPS &amp; Web Audio Mix
                        </span>
                        <span class="text-emerald-400 text-[11px]">getDisplayMedia + screenGainNode</span>
                    </div>
                    <div class="p-3 rounded-lg bg-black/40 border border-white/5 flex items-center justify-between">
                        <span class="text-purple-400 font-semibold flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">psychology</span> RNNoise Neural WASM
                        </span>
                        <span class="text-emerald-400 text-[11px]">0% CPU no Servidor (Cliente)</span>
                    </div>
                    <div class="flex justify-center my-1 text-primary">
                        <span class="material-symbols-outlined">south</span>
                    </div>
                    <div class="p-3 rounded-lg bg-primary/10 border border-primary/20 text-center font-bold text-white">
                        ⚡ Sinalização WebSockets &amp; Salas em Tempo Real (Node.js + Socket.IO)
                    </div>
                    <div class="flex justify-center my-1 text-primary">
                        <span class="material-symbols-outlined">south</span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-3 rounded-lg bg-black/40 border border-white/5 text-center">
                            <span class="text-emerald-400 font-semibold block">Cofre Zero-Knowledge</span>
                            <span class="text-muted text-[10px]">ECDH P-256 + AES-GCM</span>
                        </div>
                        <div class="p-3 rounded-lg bg-black/40 border border-white/5 text-center">
                            <span class="text-indigo-400 font-semibold block">SQLite WAL Dual-Write</span>
                            <span class="text-muted text-[10px]">Persistência Otimizada p/ MicroSD</span>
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
                    <span># Arquitetura modular e de alta resiliência</span>
                    <span class="text-primary text-[10px] uppercase font-bold">Node 22+ &amp; Vanilla JS</span>
                </div>
                <pre class="leading-relaxed text-[11px] text-white/80"><code>stl-chat/
├── server.js              # HTTP Express + Socket.IO + Rotas E2EE
├── webrtc.js              # Engine WebRTC Mesh, 60 FPS &amp; Volume 0-200%
├── audio-effects.js       # RNNoise WASM, Gate &amp; Highpass 80Hz
├── e2eeManager.js         # Cofre Zero-Knowledge &amp; chaves ECDH P-256
├── beatApiModeration.js   # Moderação de SPAM via IA em lote (BeatAPI)
├── db.js &amp; storage.js     # SQLite WAL + Backup particionado por canal
├── publicNews.js          # Canal público de notícias e SEO sem scripts
└── public/                # PWA Nativo (HTML5 / Vanilla JS / CSS3)</code></pre>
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
                A engenharia da plataforma foi orientada a maximizar a experiência do usuário com latência ultrabaixa e consumo inteligente de hardware:
            </p>
            <div class="grid gap-6">
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">videocam</span>
                        Streaming 60 FPS &amp; Mixagem Nativa Web Audio
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Captura via <code class="text-primary">getDisplayMedia</code> com <code class="text-primary">contentHint: motion</code> e degradação em <code class="text-primary">maintain-framerate</code>. O áudio do jogo é somado diretamente ao <code class="text-primary">audioDestinationNode</code> contornando filtros de voz para preservar os graves do motor e permitir boost de volume até 200% para cada transmissão.
                    </p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">lock</span>
                        Criptografia E2EE &amp; Cofre Zero-Knowledge (ZKV)
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Acordo de chaves efêmero ECDH Curva P-256 executado diretamente no navegador do piloto. A chave privada nunca sai do cliente sem encriptação AES-GCM-256 derivada via PBKDF2 (100.000 iterações). No SQLite, o texto é rigorosamente mascarado.
                    </p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">neurology</span>
                        Supressão Neural RNNoise &amp; Persistência WAL
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Rede neural RNNoise executada em WebAssembly SIMD diretamente no navegador de cada participante, eliminando cliques de trocas de marchas e ruídos de teclado mecânico com 0% de CPU no servidor. Gravações atômicas em SQLite WAL com particionamento por canal poupam cartões MicroSD no Raspberry Pi 4.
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
                A entrega da plataforma estabeleceu um novo patamar de autonomia, privacidade e qualidade de transmissão para a comunidade:
            </p>
            <ul class="flex flex-col gap-4">
                <li class="flex gap-4">
                    <span class="text-primary font-bold">01.</span>
                    <div>
                        <strong class="text-white block">Transmissão a 60 FPS com Latência Sub-segundo</strong>
                        <span class="text-muted text-sm italic">Pilotos e espectadores contam com sincronização imediata (Late-Join e Rejoin) sem travamentos, essencial para visualização de telemetria e corridas acirradas.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">02.</span>
                    <div>
                        <strong class="text-white block">Privacidade Matemática e Política Zero-Leak</strong>
                        <span class="text-muted text-sm italic">Criptografia de ponta a ponta real onde nem mesmo administradores com acesso ao banco de dados ou logs conseguem decifrar mensagens privadas.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">03.</span>
                    <div>
                        <strong class="text-white block">Operação Resiliente 24/7 em Raspberry Pi 4</strong>
                        <span class="text-muted text-sm italic">Sistema homologado por 23 suítes completas de testes automatizados com 100% de sucesso, consumindo recursos mínimos de memória e disco.</span>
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
                    Métricas de Performance da Plataforma
                </h3>
                <div class="grid grid-cols-2 gap-4">
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">60 FPS</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Taxa de Vídeo</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">0%</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">CPU Servidor p/ IA</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">100%</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Zero-Leak (E2EE)</span>
                    </div>
                    <div class="p-5 rounded-xl bg-white/5 border border-white/5 text-center">
                        <span class="text-primary text-3xl font-black block tracking-tight">23 / 23</span>
                        <span class="text-muted text-xs uppercase tracking-wider font-semibold">Suítes Aprovadas</span>
                    </div>
                </div>
                <div class="mt-6 p-4 rounded-xl bg-primary/10 border border-primary/20 text-center">
                    <span class="text-xs text-primary font-semibold block">Pronto para Ambientes Críticos &amp; Sim-Racing</span>
                    <span class="text-[11px] text-white/70">PWA instalável, controles de volume 0-200% e alta tolerância a suspensão de abas.</span>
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
                        Consultoria &amp; Implantação Self-Hosted
                    </span>

                    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight text-white">
                        Pronto para implantar sua própria plataforma de <span class="text-primary">comunicação e streaming</span>?
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        Livre-se de assinaturas por usuário e restrições de terceiros. Ofereça canais de voz com cancelamento de ruído por IA, transmissão a 60 FPS e chat com criptografia de ponta a ponta para sua comunidade, liga de eSports ou empresa.
                    </p>

                    <div class="space-y-3 pt-2">
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Plataforma própria independente com sua identidade visual</span>
                        </div>
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Streaming 60 FPS com mixagem Web Audio e RNNoise WASM</span>
                        </div>
                        <div class="flex items-center gap-3 text-sm text-slate-300">
                            <span class="material-symbols-outlined text-primary text-lg">check_circle</span>
                            <span>Instalação econômica em servidor dedicado, nuvem ou Raspberry Pi 4</span>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-6">
                    <div data-contact-wrap class="bg-black/60 rounded-3xl p-6 sm:p-10 border border-white/10 backdrop-blur-xl shadow-xl">
                        <div class="hidden" aria-hidden="true">
                            <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                        </div>
                        <form data-contact-form data-servico="Sua Tech Lab - Chat (Voz, Streaming & E2EE)" data-form-load-time="<?= time() ?>" method="POST" action="/api/leads/contact" toolname="request_techlab_chat_quote" tooldescription="Solicitar projeto ou implantação da plataforma própria de chat, voz, streaming e criptografia E2EE (Sua Tech Lab Chat)." class="space-y-5">
                            <div class="js-contact-feedback si-form-feedback" role="status"></div>

                            <div>
                                <label for="empresa_ou_projeto" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    Comunidade, Empresa ou Projeto <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">hub</span>
                                    <input type="text" id="empresa_ou_projeto" name="empresa_ou_projeto" required toolparamdescription="Nome da comunidade, liga, empresa ou projeto." placeholder="Ex: Liga Sim-Racing, Empresa ou Projeto" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="stl-nome" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    Seu Nome Completo <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">person</span>
                                    <input type="text" id="stl-nome" name="nome" required toolparamdescription="Nome completo da pessoa solicitante." placeholder="Ex: Carlos Silva" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="stl-contato" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    WhatsApp ou E-mail Corporativo <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">contact_phone</span>
                                    <input type="text" id="stl-contato" name="contato" required toolparamdescription="WhatsApp ou endereço de e-mail corporativo para retorno." placeholder="(11) 99999-9999 ou contato@suaempresa.com" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                </div>
                            </div>

                            <div>
                                <label for="stl-objetivo" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                    Qual a sua principal necessidade? <span class="text-muted text-[10px]">(Opcional)</span>
                                </label>
                                <select id="stl-objetivo" name="objetivo" toolparamdescription="Cenário principal de uso ou hospedagem da plataforma." class="w-full bg-[#161616] border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:outline-none focus:border-primary transition-all">
                                    <option value="Implantação de Plataforma Própria (Discord Clone Self-Hosted)">Implantação de Plataforma Própria (Discord Clone Self-Hosted)</option>
                                    <option value="Streaming 60 FPS & Voz para Automobilismo Virtual / eSports">Streaming 60 FPS &amp; Voz para Automobilismo Virtual / eSports</option>
                                    <option value="Comunicação Corporativa Segura com Criptografia E2EE">Comunicação Corporativa Segura com Criptografia E2EE</option>
                                    <option value="Hospedagem Econômica 24/7 em Raspberry Pi 4 ou Servidor Linux">Hospedagem Econômica 24/7 em Raspberry Pi 4 ou Servidor Linux</option>
                                </select>
                            </div>

                            <button type="submit" class="w-full bg-primary hover:bg-red-700 text-white font-bold py-4 rounded-xl text-base transition-all transform hover:scale-[1.02] shadow-xl shadow-primary/30 flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined">rocket_launch</span>
                                Solicitar Projeto da Plataforma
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
