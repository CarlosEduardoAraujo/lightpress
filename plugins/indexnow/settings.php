<?php
declare(strict_types=1);

/**
 * Tela de Configurações - IndexNow Nativo
 */

use LightPress\Core\Security;
use LightPress\Core\Settings;
use LightPress\Plugin\IndexNow\IndexNowService;

if (!class_exists(IndexNowService::class, false)) {
    require_once __DIR__ . '/indexnow.php';
}

$message = null;
$error = null;
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['_csrf_token'] ?? '');
    if (!Security::validateCsrfToken($submittedToken)) {
        $error = 'Token de segurança CSRF inválido ou expirado.';
    } elseif (isset($_POST['save_settings'])) {
        $enabled = isset($_POST['indexnow_enabled']) ? '1' : '0';
        Settings::set('indexnow_enabled', $enabled);

        $key = IndexNowService::getKey();
        if (!IndexNowService::isValidKey($key)) {
            $key = IndexNowService::generateKey();
            Settings::set('indexnow_key', $key);
        }
        IndexNowService::purgeKeyCache($key, null, $config);
        $message = 'Configurações do IndexNow salvas com sucesso!';
    } elseif (isset($_POST['regenerate_key'])) {
        $oldKey = IndexNowService::getKey();
        $newKey = IndexNowService::generateKey();
        Settings::set('indexnow_key', $newKey);
        IndexNowService::purgeKeyCache($newKey, $oldKey, $config);
        $message = 'Nova chave IndexNow gerada e cache da rota de verificação purgado!';
    } elseif (isset($_POST['test_url_submit'])) {
        $rawUrl = trim((string)($_POST['test_url'] ?? ''));
        $origin = IndexNowService::resolveSiteOrigin($config);
        $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
        $targetHost = strtolower((string)parse_url($rawUrl, PHP_URL_HOST));
        $targetScheme = strtolower((string)parse_url($rawUrl, PHP_URL_SCHEME));

        if ($rawUrl === '' || !filter_var($rawUrl, FILTER_VALIDATE_URL) || !in_array($targetScheme, ['http', 'https'], true)) {
            $error = 'Informe uma URL completa válida (http:// ou https://).';
        } elseif ($originHost === '' || $targetHost !== $originHost) {
            $error = 'A URL de teste deve pertencer ao mesmo domínio configurado no site (' . Security::e($originHost ?: 'indefinido') . ').';
        } else {
            $testResult = IndexNowService::submitUrls([$rawUrl], $config);
            if (!empty($testResult['skipped'])) {
                $message = (string)($testResult['error'] ?? 'Envio ignorado em ambiente local.');
            } elseif (!empty($testResult['ok'])) {
                $message = 'Notificação IndexNow enviada com sucesso (HTTP ' . (int)$testResult['status'] . ').';
            } else {
                $error = 'Falha ao enviar para o IndexNow (HTTP ' . (int)$testResult['status'] . '): ' . (string)($testResult['error'] ?? 'Erro desconhecido');
            }
        }
    }
}

$isEnabled = IndexNowService::isEnabled();
$currentKey = IndexNowService::getKey();
if (!IndexNowService::isValidKey($currentKey)) {
    $currentKey = IndexNowService::generateKey();
    Settings::set('indexnow_key', $currentKey);
}
$origin = IndexNowService::resolveSiteOrigin($config);
$keyUrl = ($origin !== '' ? $origin : '') . '/' . $currentKey . '.txt';
$lastStatus = IndexNowService::readStatus();

$pageTitle = 'Configurações - IndexNow Nativo';
$activePage = 'plugin-settings';
require dirname(__DIR__, 2) . '/public/admin/header.php';
?>
<style>
    .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.75rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03); margin-bottom: 1.5rem; }
    .alert-success { background: #dcfce7; color: #166534; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; font-weight: 600; font-size: 0.9rem; }
    .alert-error { background: #fee2e2; color: #991b1b; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; font-weight: 600; font-size: 0.9rem; }
    [data-theme="dark"] .alert-success { background: #064e3b; color: #6ee7b7; }
    [data-theme="dark"] .alert-error { background: #7f1d1d; color: #fca5a5; }
    .mono-box { font-family: monospace; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 0.65rem 0.85rem; font-size: 0.9rem; word-break: break-all; }
</style>

<div class="page-header">
    <div>
        <h1 class="page-title">IndexNow Nativo</h1>
        <p class="page-subtitle">Notificação instantânea em lote para Bing, Yandex, DuckDuckGo e outros buscadores.</p>
    </div>
    <a href="/admin/plugins.php" class="btn btn-secondary">Voltar para Plugins</a>
</div>

<?php if ($message !== null): ?>
    <div class="alert-success"><?= Security::e($message) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
    <div class="alert-error"><?= Security::e($error) ?></div>
<?php endif; ?>

<div class="card">
    <h2 style="margin-top:0; font-size:1.1rem;">Configuração e Chave de Verificação</h2>
    <form method="POST" action="">
        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
        <div style="margin-bottom: 1.25rem;">
            <label style="display:flex; align-items:center; gap:0.6rem; font-weight:600; cursor:pointer;">
                <input type="checkbox" name="indexnow_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
                Habilitar notificações automáticas via IndexNow (publicação, alteração de slug, despublicação e exclusão)
            </label>
        </div>

        <div style="margin-bottom: 1rem;">
            <label style="display:block; font-weight:600; margin-bottom:0.4rem;">Chave IndexNow Ativa</label>
            <div class="mono-box"><?= Security::e($currentKey) ?></div>
        </div>

        <div style="margin-bottom: 1.25rem;">
            <label style="display:block; font-weight:600; margin-bottom:0.4rem;">URL de Verificação Dinâmica (keyLocation)</label>
            <div class="mono-box">
                <a href="<?= Security::e($keyUrl) ?>" target="_blank" rel="noopener noreferrer"><?= Security::e($keyUrl) ?></a>
            </div>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:0.75rem;">
            <button type="submit" name="save_settings" value="1" class="btn">Salvar Configurações</button>
            <button type="submit" name="regenerate_key" value="1" class="btn btn-secondary" onclick="return confirm('Gerar uma nova chave invalidará a anterior e purgará o cache da rota .txt. Continuar?');">Regenerar Chave</button>
        </div>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0; font-size:1.1rem;">Teste Manual de Notificação</h2>
    <form method="POST" action="" style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:center;">
        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
        <input type="url" name="test_url" class="form-input" style="flex:1; min-width:260px;" placeholder="<?= Security::e(($origin !== '' ? $origin : 'https://www.exemplo.com.br') . '/') ?>" value="<?= Security::e((string)($_POST['test_url'] ?? ($origin !== '' ? $origin . '/' : ''))) ?>" required>
        <button type="submit" name="test_url_submit" value="1" class="btn btn-secondary">Enviar URL de Teste</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0; font-size:1.1rem;">Último Status Registrado</h2>
    <?php if ($lastStatus === null): ?>
        <p style="color:var(--text-muted); margin-bottom:0;">Nenhum envio registrado ainda.</p>
    <?php else: ?>
        <div class="mono-box">
            <strong>Data (UTC):</strong> <?= Security::e((string)($lastStatus['updated_at'] ?? '-')) ?><br>
            <strong>Status HTTP:</strong> <?= (int)($lastStatus['status'] ?? 0) ?> (<?= !empty($lastStatus['skipped']) ? 'Ignorado (Host Local)' : (!empty($lastStatus['ok']) ? 'OK' : 'Falha') ?>)<br>
            <strong>URLs no lote:</strong> <?= (int)($lastStatus['count'] ?? 0) ?><br>
            <?php if (!empty($lastStatus['error'])): ?>
                <strong>Detalhe:</strong> <?= Security::e((string)$lastStatus['error']) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__, 2) . '/public/admin/footer.php'; ?>
