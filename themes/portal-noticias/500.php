<?php
declare(strict_types=1);

require __DIR__ . '/header.php';
?>

<div class="text-center py-20 px-4">
    <h1 class="font-display-hero text-6xl font-bold text-racing-red-text dark:text-racing-red-text-dark mb-4">500</h1>
    <h2 class="font-headline-lg text-2xl font-bold text-carbon-black dark:text-pure-white mb-4">Instabilidade Temporária</h2>
    <p class="font-body-md text-secondary dark:text-secondary-fixed-dim max-w-lg mx-auto mb-8">
        Nosso servidor encontrou uma inconsistência ao processar esta requisição. O evento foi registrado para análise da equipe técnica.
    </p>
    <a href="/" class="inline-flex items-center justify-center px-6 py-3 bg-racing-red hover:bg-primary text-pure-white font-label-category uppercase tracking-wider rounded-lg transition-colors shadow-xs">
        Voltar para a Página Inicial
    </a>
</div>

<?php require __DIR__ . '/footer.php'; ?>
