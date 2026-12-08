<?php
declare(strict_types=1);

$seoContext = $seoContext ?? ['type' => '404'];
require __DIR__ . '/header.php';
?>

<div class="max-w-4xl mx-auto px-6 py-24 text-center">
    <div class="text-8xl font-black text-primary leading-none mb-4">404</div>
    <h1 class="text-3xl md:text-5xl font-black text-white mb-4">Página Não Encontrada</h1>
    <p class="text-muted text-lg max-w-xl mx-auto mb-10">
        O endereço solicitado não existe, foi movido ou está temporariamente indisponível.
    </p>
    <div class="flex flex-wrap justify-center gap-4">
        <a href="/" class="bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl font-bold transition-all shadow-lg shadow-red-600/20">
            Ir para a Home
        </a>
        <a href="/blog/" class="glass-card border border-white/10 hover:border-primary/40 text-white px-8 py-4 rounded-xl font-bold transition-all">
            Acessar o Blog
        </a>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
