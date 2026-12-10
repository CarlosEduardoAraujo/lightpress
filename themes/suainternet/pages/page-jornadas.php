<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

require dirname(__DIR__) . '/header.php';
?>

<div class="relative min-h-screen overflow-hidden text-white">
    <!-- Background Elements -->
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary/10 rounded-full blur-[120px] -z-10"></div>
    <div class="absolute bottom-1/4 -left-24 w-72 h-72 bg-primary/5 rounded-full blur-[100px] -z-10"></div>
    <div class="absolute top-1/2 right-0 w-80 h-80 bg-primary/5 rounded-full blur-[140px] -z-10"></div>

    <div class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        
        <!-- HEADER SECTION -->
        <div class="flex flex-col gap-4 mb-16 max-w-4xl">
            <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                <span class="w-8 h-px bg-primary"></span>
                Tecnologia & Mobilidade • Rastreamento Temporário
            </span>
            <h1 class="text-4xl sm:text-5xl lg:text-7xl font-black leading-tight tracking-tighter">
                Plataforma de Acompanhamento <br class="hidden sm:inline" />
                <span class="text-primary italic">Temporário de Jornadas</span>
            </h1>
            <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
            <p class="text-muted text-lg sm:text-xl mt-6 leading-relaxed max-w-3xl">
                Acompanhe uma <strong class="text-white">jornada</strong>, não apenas uma localização. 
                Compartilhe seu trajeto por um link temporário e permita que familiares, amigos ou clientes acompanhem tudo em tempo real pelo celular, computador ou Smart TV — <strong class="text-white">sem que ninguém precise instalar aplicativos</strong>.
            </p>

            <!-- Quick highlights pills -->
            <div class="flex flex-wrap gap-3 mt-4 text-xs font-semibold text-slate-300">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                    <span class="material-symbols-outlined text-primary text-sm">tv</span> Qualquer Tela (Smart TV, PC, Mobile)
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                    <span class="material-symbols-outlined text-primary text-sm">link</span> Link Temporário com Validade
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                    <span class="material-symbols-outlined text-primary text-sm">notifications_active</span> Modo Acompanhamento com Alertas Sonoros
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                    <span class="material-symbols-outlined text-primary text-sm">shield</span> Privacidade por Design
                </span>
            </div>
        </div>

        <!-- SIMULATOR TOOL UI (Glass Card) -->
        <div class="glass-card p-6 sm:p-10 rounded-[2.5rem] border border-white/10 shadow-2xl mb-24 relative overflow-hidden group">
            <div class="absolute -right-20 -bottom-20 w-48 h-48 bg-primary/10 blur-[90px]"></div>
            <div class="absolute -left-20 -top-20 w-48 h-48 bg-primary/5 blur-[90px]"></div>

            <div class="mb-8 border-b border-white/10 pb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <span class="text-xs uppercase tracking-widest text-primary font-bold">Demonstração Visual</span>
                    <h2 class="text-2xl sm:text-3xl font-black text-white">Simulador de Jornada & Modo Acompanhamento</h2>
                    <p class="text-muted text-sm mt-1">Veja como familiares, amigos ou clientes acompanham a jornada em tempo real em qualquer tela.</p>
                </div>
                <div class="flex items-center gap-3 bg-black/40 px-4 py-2 rounded-2xl border border-white/10">
                    <span class="relative flex h-3 w-3">
                        <span id="livePulse" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span id="liveDot" class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                    </span>
                    <span id="systemStatusText" class="text-xs font-bold text-white uppercase tracking-wider">Acompanhamento ao Vivo</span>
                </div>
            </div>

            <!-- DISPLAY / TV PREVIEW PANEL (Full Width Centered) -->
            <div class="max-w-5xl mx-auto w-full flex flex-col justify-between rounded-3xl bg-black/60 border border-white/15 p-6 sm:p-10 relative overflow-hidden shadow-2xl">
                <!-- Top bar of Simulated Device -->
                <div>
                    <div class="flex items-center justify-between pb-4 border-b border-white/10">
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-red-500 inline-block"></span>
                            <span class="w-3 h-3 rounded-full bg-amber-500 inline-block"></span>
                            <span class="w-3 h-3 rounded-full bg-emerald-500 inline-block"></span>
                            <span class="text-[11px] text-muted font-mono ml-2">Visualização no Navegador / Smart TV (Sem App)</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span id="reliabilityIndicator" class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                📍 Atualizado há 3s
                            </span>
                        </div>
                    </div>

                    <!-- Traveler & Journey Header -->
                    <div class="mt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <div id="travelerAvatar" class="w-14 h-14 rounded-2xl bg-primary/20 border border-primary/40 flex items-center justify-center text-primary font-black text-xl">
                                CS
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 id="panelTravelerName" class="text-xl font-black text-white">Carlos Araujo</h3>
                                    <span id="panelModeBadge" class="text-[10px] uppercase font-bold px-2.5 py-0.5 bg-white/10 rounded-md text-slate-300">🚗 Carro</span>
                                </div>
                                <p class="text-xs text-muted mt-0.5">A caminho de: <span id="panelDestination" class="text-white font-semibold">Brasília — DF</span></p>
                            </div>
                        </div>
                        <div>
                            <span id="statusBadge" class="px-4 py-2 rounded-full text-xs font-black tracking-wider uppercase bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 inline-flex items-center gap-2 shadow-lg">
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                                EM MOVIMENTO
                            </span>
                        </div>
                    </div>

                    <!-- MAP CANVAS SIMULATION -->
                    <div class="mt-6 rounded-2xl bg-[#0d1117] border border-white/10 p-6 sm:p-8 relative overflow-hidden min-h-[260px] flex flex-col justify-between">
                        <!-- Background Grid Pattern -->
                        <div class="absolute inset-0 opacity-15 bg-[radial-gradient(#ffffff_1px,transparent_1px)] [background-size:16px_16px]"></div>
                        
                        <!-- Simulated Road Vector Line -->
                        <svg class="absolute inset-0 w-full h-full pointer-events-none" preserveAspectRatio="none" viewBox="0 0 500 200">
                            <path id="roadPath" d="M 40 160 Q 150 40 280 120 T 460 50" fill="none" stroke="#22272e" stroke-width="8" stroke-linecap="round"/>
                            <path id="traveledPath" d="M 40 160 Q 150 40 280 120 T 460 50" fill="none" stroke="#ff0000" stroke-width="4" stroke-linecap="round" stroke-dasharray="600" stroke-dashoffset="240" class="transition-all duration-700"/>
                        </svg>

                        <!-- Origin Point -->
                        <div class="absolute left-8 bottom-8 z-10 flex flex-col items-center">
                            <div class="w-7 h-7 rounded-full bg-white/20 border-2 border-white flex items-center justify-center text-xs font-bold text-white shadow">
                                A
                            </div>
                            <span class="text-[10px] text-muted font-bold mt-1">Origem</span>
                        </div>

                        <!-- Vehicle Marker on Route -->
                        <div id="vehicleMarker" class="absolute left-[56%] top-[50%] -translate-x-1/2 -translate-y-1/2 z-20 flex flex-col items-center transition-all duration-700">
                            <div class="relative">
                                <div id="radarRing" class="absolute -inset-3 bg-primary/40 rounded-full animate-ping"></div>
                                <div class="relative w-12 h-12 rounded-full bg-primary text-white flex items-center justify-center shadow-xl shadow-primary/60">
                                    <span id="vehicleIcon" class="material-symbols-outlined text-xl">directions_car</span>
                                </div>
                            </div>
                            <span id="vehicleLabel" class="text-[10px] bg-black/80 px-2.5 py-0.5 rounded-full border border-white/20 text-white font-bold mt-1.5 shadow whitespace-nowrap">
                                84 km/h
                            </span>
                        </div>

                        <!-- Destination Point -->
                        <div class="absolute right-8 top-8 z-10 flex flex-col items-center">
                            <div class="w-8 h-8 rounded-full bg-emerald-500/30 border-2 border-emerald-400 flex items-center justify-center text-sm font-bold text-emerald-300 shadow">
                                🏁
                            </div>
                            <span class="text-[10px] text-emerald-400 font-bold mt-1">Destino</span>
                        </div>

                        <!-- Floating Telemetry Overlay -->
                        <div class="mt-auto relative z-10 grid grid-cols-2 sm:grid-cols-4 gap-3 bg-black/80 backdrop-blur-md rounded-2xl p-4 border border-white/10">
                            <div>
                                <span class="text-[10px] text-muted uppercase block font-bold">Velocidade</span>
                                <span id="telSpeed" class="text-base sm:text-lg font-black text-white">84 km/h</span>
                            </div>
                            <div>
                                <span class="text-[10px] text-muted uppercase block font-bold">Distância Restante</span>
                                <span id="telDistance" class="text-base sm:text-lg font-black text-white">42 km</span>
                            </div>
                            <div>
                                <span class="text-[10px] text-muted uppercase block font-bold">Previsão (ETA)</span>
                                <span id="telEta" class="text-base sm:text-lg font-black text-white">28 min</span>
                            </div>
                            <div>
                                <span class="text-[10px] text-muted uppercase block font-bold">Bateria do Aparelho</span>
                                <span id="telBattery" class="text-base sm:text-lg font-black text-emerald-400">85%</span>
                            </div>
                        </div>
                    </div>

                    <!-- LIVE EVENT FEED (Modo Acompanhamento Log) -->
                    <div class="mt-6">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-muted mb-2 flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-xs text-primary">history</span> 
                            Linha do Tempo de Eventos em Tempo Real (Modo Acompanhamento)
                        </span>
                        <div id="eventLogContainer" class="space-y-2 max-h-36 overflow-y-auto pr-1">
                            <div class="p-3 rounded-xl bg-white/5 border border-white/5 flex items-start gap-3 text-xs text-slate-300">
                                <span class="text-emerald-400 font-bold text-[10px] mt-0.5">14:05</span>
                                <div>
                                    <strong class="text-white">Jornada em andamento:</strong> Carlos Araujo está em deslocamento na BR-060.
                                </div>
                            </div>
                            <div class="p-3 rounded-xl bg-white/5 border border-white/5 flex items-start gap-3 text-xs text-slate-300">
                                <span class="text-slate-400 font-bold text-[10px] mt-0.5">14:00</span>
                                <div>
                                    <strong class="text-white">Jornada iniciada:</strong> Link temporário gerado e ativado. Acesso liberado no navegador.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SIMULATED AD SPACE (Gratuito) -->
                <div class="mt-6 p-3.5 rounded-2xl bg-white/[0.03] border border-dashed border-white/10 text-center relative">
                    <span class="text-[10px] text-muted uppercase tracking-widest block font-semibold">
                        Espaço Publicitário Discreto (Plano Gratuito)
                    </span>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Sem anúncios que cobrem o mapa ou pop-ups invasivos. 
                        <a href="#planos" class="text-primary hover:underline font-bold ml-1">Assine o Premium por R$ 9,99/mês para experiência 100% livre de anúncios.</a>
                    </p>
                </div>
            </div>
        </div>

        <!-- 4 CORE DIFFERENTIATORS (GRID) -->
        <div class="mb-32">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-6 h-px bg-primary"></span>
                    Conceito & Filosofia
                    <span class="w-6 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black mt-3 tracking-tight">
                    Por que a plataforma é <span class="text-primary italic">diferente?</span>
                </h2>
                <p class="text-muted text-lg mt-4">
                    Não disputamos com aplicativos de rastreamento familiar permanente. 
                    Nossa missão é resolver com perfeição: <em>“Estou indo de um lugar para outro e quero que alguém acompanhe”</em>.
                </p>
            </div>

            <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-6">
                <?php
                $pillars = [
                    [
                        'icon' => 'link',
                        'title' => 'Link Temporário',
                        'desc' => 'Validade pré-determinada. Assim que a jornada termina ou expira, o link se extingue. Sem compartilhamentos eternos ou invasão de privacidade.'
                    ],
                    [
                        'icon' => 'no_accounts',
                        'title' => 'Zero Instalação',
                        'desc' => 'Quem recebe o link não precisa instalar aplicativos nem criar contas. Basta clicar e abrir instantaneamente no navegador padrão.'
                    ],
                    [
                        'icon' => 'tv',
                        'title' => 'Qualquer Tela',
                        'desc' => 'Pensado especialmente para Smart TVs, tablets, notebooks e PCs. Deixe aberto na TV da sala enquanto seu familiar viaja.'
                    ],
                    [
                        'icon' => 'notifications_active',
                        'title' => 'Eventos Inteligentes',
                        'desc' => 'Mais do que um pontinho no mapa: saiba quando a viagem iniciou, paradas na estrada, perda de sinal, bateria fraca e chegada ao destino.'
                    ]
                ];
                foreach ($pillars as $p): ?>
                    <div class="glass-card p-8 rounded-3xl border border-white/10 hover:border-primary/30 transition-all group relative overflow-hidden">
                        <div class="w-14 h-14 rounded-2xl bg-primary/10 flex items-center justify-center text-primary mb-6 group-hover:bg-primary group-hover:text-white transition-all shadow-inner">
                            <span class="material-symbols-outlined text-2xl"><?php echo $p['icon']; ?></span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-3 group-hover:text-primary transition-colors"><?php echo $p['title']; ?></h3>
                        <p class="text-muted text-sm leading-relaxed"><?php echo $p['desc']; ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- MODO Acompanhamento SPOTLIGHT SECTION -->
        <div class="glass-card p-8 sm:p-14 rounded-[3rem] border border-white/10 mb-32 relative overflow-hidden">
            <div class="absolute -top-24 -right-24 w-80 h-80 bg-primary/10 rounded-full blur-[100px] pointer-events-none"></div>

            <div class="grid lg:grid-cols-2 gap-12 items-center">
                <div class="space-y-6">
                    <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                        <span class="w-6 h-px bg-primary"></span>
                        O Grande Diferencial
                    </span>
                    <h2 class="text-3xl sm:text-5xl font-black leading-tight">
                        Modo Acompanhamento: <br />
                        <span class="text-primary italic">“Não fique olhando o mapa. Nós avisamos.”</span>
                    </h2>
                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        Em vez de passar horas vidrado na tela acompanhando uma viagem ou deslocamento, 
                        o Modo Acompanhamento permite deixar a tela da Smart TV ou do monitor ligada. 
                        A plataforma emite avisos visuais destacados e sinais sonoros específicos sempre que um evento relevante acontecer.
                    </p>

                    <div class="grid sm:grid-cols-2 gap-4 pt-2">
                        <div class="p-4 rounded-2xl bg-white/5 border border-white/10 space-y-1">
                            <span class="material-symbols-outlined text-emerald-400 text-xl">play_circle</span>
                            <h3 class="font-bold text-sm text-white">Início & Movimento</h3>
                            <p class="text-xs text-muted">Avisos imediatos quando o deslocamento começa na estrada.</p>
                        </div>
                        <div class="p-4 rounded-2xl bg-white/5 border border-white/10 space-y-1">
                            <span class="material-symbols-outlined text-amber-400 text-xl">timer</span>
                            <h3 class="font-bold text-sm text-white">Parada Prolongada</h3>
                            <p class="text-xs text-muted">Alerta sonoro se o veículo permanecer parado por mais de 5 ou 15 min.</p>
                        </div>
                        <div class="p-4 rounded-2xl bg-white/5 border border-white/10 space-y-1">
                            <span class="material-symbols-outlined text-orange-400 text-xl">battery_alert</span>
                            <h3 class="font-bold text-sm text-white">Bateria & Conexão</h3>
                            <p class="text-xs text-muted">Aviso de bateria crítica no aparelho ou ausência de sinal de internet.</p>
                        </div>
                        <div class="p-4 rounded-2xl bg-white/5 border border-white/10 space-y-1">
                            <span class="material-symbols-outlined text-primary text-xl">sports_score</span>
                            <h3 class="font-bold text-sm text-white">Destino Alcançado</h3>
                            <p class="text-xs text-muted">Detecção por geofencing com aviso festivo de chegada com segurança.</p>
                        </div>
                    </div>
                </div>

                <!-- RELIABILITY INDEX DEMO -->
                <div class="p-8 rounded-3xl bg-black/60 border border-white/15 space-y-6">
                    <div class="border-b border-white/10 pb-4">
                        <h3 class="text-xl font-black text-white flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">verified</span>
                            Indicador de Confiabilidade
                        </h3>
                        <p class="text-muted text-xs mt-1">
                            Transparência total sobre a idade da última posição GPS enviada pelo dispositivo.
                        </p>
                    </div>

                    <div class="space-y-3">
                        <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="w-3 h-3 rounded-full bg-emerald-400 animate-pulse"></span>
                                <div>
                                    <span class="text-xs font-bold text-emerald-300 block">Conexão em Tempo Real</span>
                                    <span class="text-[11px] text-emerald-400/80">Sinal forte, GPS atualizado constantemente</span>
                                </div>
                            </div>
                            <span class="text-xs font-mono font-bold text-emerald-300">📍 Há 4 seg</span>
                        </div>

                        <div class="p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="w-3 h-3 rounded-full bg-amber-400"></span>
                                <div>
                                    <span class="text-xs font-bold text-amber-300 block">Pequeno Atraso de Rede</span>
                                    <span class="text-[11px] text-amber-400/80">Operadora ou túnel com sinal intermitente</span>
                                </div>
                            </div>
                            <span class="text-xs font-mono font-bold text-amber-300">🟡 Há 1m32s</span>
                        </div>

                        <div class="p-4 rounded-2xl bg-red-500/10 border border-red-500/30 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="w-3 h-3 rounded-full bg-red-400"></span>
                                <div>
                                    <span class="text-xs font-bold text-red-300 block">Sem Conexão no Trecho</span>
                                    <span class="text-[11px] text-red-400/80">Aparelho sem internet ou sem sinal de satélite</span>
                                </div>
                            </div>
                            <span class="text-xs font-mono font-bold text-red-300">🔴 Há 4m18s</span>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-400 italic">
                        * Evitamos promessas irreais de "tempo real absoluto". Mostramos exatamente quando foi coletada a última coordenada, garantindo máxima confiabilidade para quem monitora.
                    </p>
                </div>
            </div>
        </div>

        <!-- PRICING TABLE SECTION -->
        <div id="planos" class="mb-32">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-6 h-px bg-primary"></span>
                    Planos & Modelos de Acesso
                    <span class="w-6 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl font-black mt-3 tracking-tight">
                    Escolha a forma ideal de <span class="text-primary italic">acompanhar*</span>
                </h2>
                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-amber-500/10 border border-amber-500/30 text-amber-400 text-xs sm:text-sm font-bold mt-4 shadow-sm">
                    <span class="material-symbols-outlined text-base">construction</span>
                    * Plataforma e planos atualmente em DESENVOLVIMENTO
                </div>
                <p class="text-muted text-lg mt-4">
                    Comece gratuitamente com amigos e família, ou desbloqueie recursos avançados de telemetria e gestão de frotas.
                </p>
            </div>

            <div class="grid lg:grid-cols-3 gap-8 items-stretch">
                <!-- PLANO GRATUITO -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border border-white/10 flex flex-col justify-between relative group hover:border-white/20 transition-all">
                    <div>
                        <div class="flex justify-between items-center mb-6">
                            <span class="text-xs font-bold uppercase tracking-widest text-muted">Uso Esporádico</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-white/10 text-slate-300 font-bold">B2C Free</span>
                        </div>
                        <h3 class="text-3xl font-black text-white mb-2">Gratuito</h3>
                        <p class="text-muted text-sm mb-6">Para quem precisa compartilhar trajetos pontuais com amigos e família.</p>
                        
                        <div class="mb-8">
                            <span class="text-5xl font-black text-white">R$ 0</span>
                            <span class="text-muted text-sm">/sempre</span>
                        </div>

                        <ul class="space-y-3 text-sm text-slate-300 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Criação e compartilhamento por link
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Acesso via navegador (Smart TV, PC, Celular)
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Modo Acompanhamento básico com alertas de áudio
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Indicador de confiabilidade do GPS
                            </li>
                            <li class="flex items-center gap-2.5 text-muted">
                                <span class="material-symbols-outlined text-amber-400 text-base">info</span> Publicidade discreta fora do mapa
                            </li>
                            <li class="flex items-center gap-2.5 text-muted">
                                <span class="material-symbols-outlined text-slate-600 text-base">close</span> Sem histórico salvo de trajetos
                            </li>
                        </ul>
                    </div>

                    <a href="/contato/" 
                        class="w-full py-4 rounded-2xl bg-white/10 hover:bg-white/20 text-white font-bold text-center transition-all block">
                        Experimentar Grátis
                    </a>
                </div>

                <!-- PLANO PREMIUM (DESTAQUE) -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border-2 border-primary bg-primary/[0.04] flex flex-col justify-between relative shadow-2xl shadow-primary/20 scale-105 z-10">
                    <div class="absolute -top-4 left-1/2 -translate-x-1/2 bg-primary text-white text-xs font-black uppercase px-4 py-1.5 rounded-full tracking-wider shadow-lg">
                        Mais Recomendado
                    </div>

                    <div>
                        <div class="flex justify-between items-center mb-6 mt-2">
                            <span class="text-xs font-bold uppercase tracking-widest text-primary">Controle Total</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-primary/20 text-primary font-bold">Premium Individual</span>
                        </div>
                        <h3 class="text-3xl font-black text-white mb-2">Premium</h3>
                        <p class="text-muted text-sm mb-6">Mais controle sobre suas jornadas, estatísticas detalhadas e sem anúncios.</p>
                        
                        <div class="mb-8">
                            <span class="text-5xl font-black text-white">R$ 9,99</span>
                            <span class="text-muted text-sm">/mês</span>
                        </div>

                        <ul class="space-y-3 text-sm text-slate-200 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5 font-semibold text-white">
                                <span class="material-symbols-outlined text-primary text-base">verified</span> Experiência 100% livre de publicidade
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Histórico completo de jornadas concluídas
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Reprodução animada do trajeto (Replay)
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Destinos salvos & Detecção automática de chegada
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Estatísticas (velocidade média, paradas, tempo)
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Personalização de temas, avatares e sons
                            </li>
                        </ul>
                    </div>

                    <a href="/contato/" 
                        class="w-full py-4 rounded-2xl bg-primary hover:bg-red-700 text-white font-black text-center transition-all transform hover:scale-[1.02] shadow-xl shadow-primary/30 block">
                        Assinar Plano Premium
                    </a>
                </div>

                <!-- PLANO BUSINESS -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border border-white/10 flex flex-col justify-between relative group hover:border-white/20 transition-all">
                    <div>
                        <div class="flex justify-between items-center mb-6">
                            <span class="text-xs font-bold uppercase tracking-widest text-muted">Empresas & Frotas</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-white/10 text-slate-300 font-bold">B2B Corporate</span>
                        </div>
                        <h3 class="text-3xl font-black text-white mb-2">Business</h3>
                        <p class="text-muted text-sm mb-6">Para transportadoras, entregadores, técnicos externos e equipes em campo.</p>
                        
                        <div class="mb-8">
                            <span class="text-sm text-muted block">A partir de</span>
                            <span class="text-5xl font-black text-white">R$ 29,90</span>
                            <span class="text-muted text-sm">/mês</span>
                        </div>

                        <ul class="space-y-3 text-sm text-slate-300 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Até 3, 10 ou 25+ dispositivos simultâneos
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Painel geral unificado de múltiplos veículos
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> QR Code instantâneo para motoristas iniciarem rotas
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Gestão de permissões (Administrador, Gerente, Colaborador)
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Relatórios de telemetria e paradas corporativas
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Suporte prioritário e opções de API/Webhooks
                            </li>
                        </ul>
                    </div>

                    <a href="/contato/" 
                        class="w-full py-4 rounded-2xl bg-white text-black hover:bg-primary hover:text-white font-bold text-center transition-all block">
                        Falar com Consultor B2B
                    </a>
                </div>
            </div>
        </div>

        <!-- REAL USE CASES (B2C & B2B) -->
        <div class="mb-32">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-6 h-px bg-primary"></span>
                    Versatilidade na Prática
                    <span class="w-6 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl font-black mt-3 tracking-tight">
                    Criado para qualquer situação de <span class="text-primary italic">deslocamento</span>
                </h2>
                <p class="text-muted text-lg mt-4">
                    De viagens em família até operações de logística e segurança pessoal.
                </p>
            </div>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php
                $useCases = [
                    [
                        'icon' => 'family_restroom',
                        'title' => 'Viagens Familiares na Estrada',
                        'desc' => 'Quem viaja inicia a jornada no carro; a família em casa deixa a Smart TV ligada na sala, recebendo alertas se houver paradas longas ou ao chegar ao destino.'
                    ],
                    [
                        'icon' => 'directions_bike',
                        'title' => 'Ciclistas, Corredores e Trilhas',
                        'desc' => 'Pratique seus treinos com tranquilidade. Compartilhe um link temporário com alguém de confiança sem precisar assinar apps complexos de tracking esportivo.'
                    ],
                    [
                        'icon' => 'nightlife',
                        'title' => 'Deslocamento Noturno Seguro',
                        'desc' => 'Volta do trabalho, da faculdade ou corridas por aplicativo. Compartilhe um link com validade de 2 horas e avise que está seguro em casa com 1 clique.'
                    ],
                    [
                        'icon' => 'local_shipping',
                        'title' => 'Entregas & Prestadores de Serviço',
                        'desc' => 'Envie para o cliente final um link temporário do motorista a caminho. O cliente acompanha em tempo real e se prepara para receber a entrega.'
                    ],
                    [
                        'icon' => 'engineering',
                        'title' => 'Assistência Técnica em Campo',
                        'desc' => 'Empresas de manutenção e suporte informam exatamente a estimativa de chegada dos técnicos aos chamados de clientes sem custos exorbitantes de telemetria.'
                    ],
                    [
                        'icon' => 'groups',
                        'title' => 'Eventos e Jornadas Públicas',
                        'desc' => 'Passeios de motociclistas, excursões ou carreatas. Crie um link público para centenas de pessoas acompanharem o trajeto da equipe em tempo real.'
                    ]
                ];
                foreach ($useCases as $c): ?>
                    <div class="glass-card p-8 rounded-3xl border border-white/5 hover:border-primary/20 transition-all flex flex-col justify-between group">
                        <div>
                            <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary mb-6 group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-2xl"><?php echo $c['icon']; ?></span>
                            </div>
                            <h3 class="text-xl font-bold text-white mb-3 group-hover:text-primary transition-colors"><?php echo $c['title']; ?></h3>
                            <p class="text-muted text-sm leading-relaxed"><?php echo $c['desc']; ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ARCHITECTURE & PRIVACY BY DESIGN -->
        <div class="grid lg:grid-cols-2 gap-16 mb-32 items-center">
            <div class="space-y-6">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-6 h-px bg-primary"></span>
                    Segurança de Alto Padrão
                </span>
                <h2 class="text-3xl sm:text-5xl font-black leading-tight">
                    Privacidade por Design: <br />
                    <span class="text-primary italic">Sua localização protegida</span>
                </h2>
                <p class="text-muted text-base sm:text-lg leading-relaxed">
                    Localização é um dado crítico. Por isso, a arquitetura da plataforma foi concebida para rejeitar o rastreamento invasivo perpétuo.
                </p>

                <div class="space-y-4 pt-2">
                    <div class="flex gap-4">
                        <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                            <span class="material-symbols-outlined text-lg">key</span>
                        </div>
                        <div>
                            <h3 class="text-white font-bold text-base">Tokens Criptográficos Aleatórios</h3>
                            <p class="text-muted text-xs sm:text-sm">Nenhum ID sequencial exposto. Os links usam chaves de alta entropia impossíveis de adivinhar por força bruta.</p>
                        </div>
                    </div>

                    <div class="flex gap-4">
                        <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                            <span class="material-symbols-outlined text-lg">timer_off</span>
                        </div>
                        <div>
                            <h3 class="text-white font-bold text-base">Expiração Automática & Descarte</h3>
                            <p class="text-muted text-xs sm:text-sm">Jornadas possuem ciclo de vida rígido: Início, Duração e Fim. O usuário pode revogar o link a qualquer segundo.</p>
                        </div>
                    </div>

                    <div class="flex gap-4">
                        <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                            <span class="material-symbols-outlined text-lg">lock</span>
                        </div>
                        <div>
                            <h3 class="text-white font-bold text-base">HTTPS Rigoroso & WebSockets Seguros</h3>
                            <p class="text-muted text-xs sm:text-sm">Comunicação criptografada de ponta a ponta entre o app Android, o servidor e os navegadores web.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ARCHITECTURE DIAGRAM (GLASS CARD) -->
            <div class="glass-card p-8 rounded-[2.5rem] border border-white/10 space-y-6">
                <span class="text-xs font-bold uppercase tracking-widest text-primary flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">hub</span> Arquitetura de Comunicação em Tempo Real
                </span>

                <div class="space-y-4 text-xs font-mono">
                    <div class="p-4 rounded-2xl bg-black/60 border border-white/10 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="material-symbols-outlined text-emerald-400">smartphone</span>
                            <div>
                                <strong class="text-white block">Aplicativo Android</strong>
                                <span class="text-slate-400">Coleta de GPS + Bateria + Eventos</span>
                            </div>
                        </div>
                        <span class="text-emerald-400 font-bold">Transmissor</span>
                    </div>

                    <div class="flex justify-center">
                        <span class="material-symbols-outlined text-primary">arrow_downward</span>
                    </div>

                    <div class="p-4 rounded-2xl bg-primary/10 border border-primary/30 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="material-symbols-outlined text-primary">cloud</span>
                            <div>
                                <strong class="text-white block">Motor de Jornadas & WebSocket Hub</strong>
                                <span class="text-slate-300">Validação de Tokens • Geofencing • Despacho de Eventos</span>
                            </div>
                        </div>
                        <span class="text-primary font-bold">Servidor</span>
                    </div>

                    <div class="flex justify-center">
                        <span class="material-symbols-outlined text-primary">arrow_downward</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-4 rounded-2xl bg-black/60 border border-white/10 flex items-center gap-3">
                            <span class="material-symbols-outlined text-sky-400">tv</span>
                            <div>
                                <strong class="text-white block">Smart TV</strong>
                                <span class="text-slate-400 text-[10px]">Modo Acompanhamento de Sala</span>
                            </div>
                        </div>
                        <div class="p-4 rounded-2xl bg-black/60 border border-white/10 flex items-center gap-3">
                            <span class="material-symbols-outlined text-amber-400">devices</span>
                            <div>
                                <strong class="text-white block">PC & Mobile</strong>
                                <span class="text-slate-400 text-[10px]">Navegador Web Sem App</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-4 rounded-2xl bg-white/5 border border-white/5 text-[11px] text-muted">
                    ⚡ <strong>Otimização de Bateria:</strong> O app Android utiliza algoritmos inteligentes de detecção de movimento para evitar consumo desnecessário de bateria quando o veículo está parado.
                </div>
            </div>
        </div>

        <!-- FAQ SECTION -->
        <div class="mb-32 max-w-4xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-6 h-px bg-primary"></span>
                    Perguntas Frequentes
                    <span class="w-6 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-4xl font-black mt-3">Tire suas dúvidas</h2>
            </div>

            <div class="space-y-4">
                <?php
                $faqs = [
                    [
                        'q' => 'Quem recebe o link precisa instalar algum aplicativo ou criar conta?',
                        'a' => 'Não! Esse é um dos maiores diferenciais da plataforma. Quem acompanha a jornada apenas clica no link temporário e visualiza tudo diretamente pelo navegador (Google Chrome, Safari, Edge, etc.) no celular, tablet, computador ou no navegador da Smart TV.'
                    ],
                    [
                        'q' => 'Como funciona o alerta sonoro no Modo Acompanhamento?',
                        'a' => 'Quando você deixa a página de acompanhamento aberta em um computador ou Smart TV com o Modo Acompanhamento ativado, a própria página web emite alertas sonoros caso o viajante inicie movimento, fique parado por mais de 5 minutos, perca conexão ou alcance o destino. Você não precisa ficar olhando o mapa.'
                    ],
                    [
                        'q' => 'O rastreamento é contínuo e permanente como no Life360?',
                        'a' => 'Não. Nosso foco é a temporalidade e a privacidade: você ativa o compartilhamento apenas quando vai de um ponto A a um ponto B. Ao chegar ao destino ou ao atingir o tempo limite estipulado, a jornada se encerra e o link é desativado.'
                    ],
                    [
                        'q' => 'Como as empresas podem se beneficiar do Plano Business?*',
                        'a' => 'O plano Business permite que gestores acompanhem até dezenas de veículos e técnicos em um mapa consolidado. Os colaboradores podem simplesmente escanear um QR Code no veículo para iniciar uma rota de entrega, com histórico e telemetria gerados automaticamente.<br><br><span class="inline-flex items-center gap-1.5 text-amber-400 font-bold text-xs bg-amber-500/10 px-3 py-1 rounded-full border border-amber-500/30"><span class="material-symbols-outlined text-sm">construction</span> * Recurso atualmente em DESENVOLVIMENTO.</span>'
                    ],
                    [
                        'q' => 'O que acontece se a internet do viajante oscilar durante a viagem?',
                        'a' => 'O painel web possui um Indicador de Confiabilidade que informa com precisão a idade da última coordenada recebida (ex: "Atualizado há 1m30s"). Assim que o aparelho recupera sinal, o histórico recente é sincronizado e o status volta a ficar verde.'
                    ]
                ];
                foreach ($faqs as $i => $faq): ?>
                    <details class="glass-card rounded-2xl border border-white/10 p-6 group cursor-pointer transition-all">
                        <summary class="font-bold text-lg text-white list-none flex items-center justify-between gap-4">
                            <span><?php echo $faq['q']; ?></span>
                            <span class="material-symbols-outlined text-primary group-open:rotate-180 transition-transform">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm sm:text-base leading-relaxed mt-4 pt-4 border-t border-white/10">
                            <?php echo $faq['a']; ?>
                        </p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- CTA SECTION (SAME HIGH-IMPACT STYLE AS SENHAS) -->
        <div class="text-center rounded-[3rem] border border-white/10 p-12 sm:p-16 bg-primary/5 relative overflow-hidden shadow-2xl">
            <div class="absolute inset-0 gradient-mesh opacity-20"></div>
            <div class="relative z-10">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2 mb-4">
                    <span class="w-8 h-px bg-primary"></span>
                    Pronto para começar?
                    <span class="w-8 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl lg:text-6xl font-black text-white mb-6 tracking-tighter leading-tight">
                    Acompanhe suas jornadas com <br class="hidden sm:inline" />
                    <span class="text-primary italic">simplicidade e controle total</span>
                </h2>
                <p class="text-muted text-lg sm:text-xl mb-10 max-w-2xl mx-auto leading-relaxed">
                    Seja para proteger sua família em viagens ou para gerenciar a frota e entregas da sua empresa. Fale com nossa equipe técnica.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                    <a href="/contato/"
                        class="bg-white text-black px-10 py-5 rounded-2xl font-bold hover:bg-primary hover:text-white transition-all transform hover:scale-105 shadow-xl w-full sm:w-auto">
                        Falar com Especialista
                    </a>
                    <a href="/ferramentas/"
                        class="text-white px-10 py-5 rounded-2xl font-bold hover:bg-white/5 transition-all w-full sm:w-auto border border-white/10">
                        Outras Ferramentas
                    </a>
                </div>
            </div>
        </div>

    </div>
</div>

<a href="/app/celltracker.apk" class="btn-download-floating">
    <span class="material-symbols-outlined">smartphone</span>
    <span>Baixar App</span>
</a>

<script src="<?= Security::e(ThemeManager::asset('js/tools-jornadas.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/footer.php'; ?>