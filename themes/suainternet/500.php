<?php
declare(strict_types=1);

require __DIR__ . '/header.php';
?>

<div class="max-w-4xl mx-auto px-6 py-24 text-center">
    <div class="text-8xl font-black text-red-500 leading-none mb-4">500</div>
    <h1 class="text-3xl md:text-5xl font-black text-white mb-4">Instabilidade Temporária</h1>
    <p class="text-muted text-lg max-w-xl mx-auto mb-10">
        Ocorreu um erro inesperado ao processar esta solicitação. Nossa equipe técnica já foi notificada.
    </p>
    <div class="flex justify-center">
        <a href="/" class="bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl font-bold transition-all">
            Voltar para a Home
        </a>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
