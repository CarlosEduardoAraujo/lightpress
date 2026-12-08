<?php
declare(strict_types=1);

/**
 * Tela de Configurações - Google Indexing API
 */

use LightPress\Core\Security;
use LightPress\Core\Settings;
use LightPress\Plugin\GoogleIndexing\GoogleAuthClient;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingRepository;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingService;

if (!class_exists(GoogleIndexingService::class, false)) {
    require_once __DIR__ . '/google-indexing.php';
}

GoogleIndexingRepository::ensureTableSchema();

/** @var array<string, mixed> $config */
$config = (isset($config) && is_array($config)) ? $config : (is_array($GLOBALS['config'] ?? null) ? $GLOBALS['config'] : []);
$csrfToken = (isset($csrfToken) && is_string($csrfToken) && $csrfToken !== '') ? $csrfToken : Security::generateCsrfToken();

$message = null;
$error = null;
$manualResult = null;
$metadataResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['_csrf_token'] ?? '');
    if (!Security::validateCsrfToken($submittedToken)) {
        $error = 'Token de segurança CSRF inválido ou expirado.';
    } elseif (isset($_POST['save_credentials'])) {
        if (GoogleAuthClient::isCredentialsFromConfig()) {
            $error = 'As credenciais estão travadas por constante em config.local.php.';
        } else {
            $rawJson = '';
            $hasUpload = isset($_FILES['service_account_file'])
                && is_array($_FILES['service_account_file'])
                && (int)($_FILES['service_account_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($hasUpload) {
                $uploadErr = (int)($_FILES['service_account_file']['error'] ?? UPLOAD_ERR_NO_FILE);
                $tmpName = (string)($_FILES['service_account_file']['tmp_name'] ?? '');
                $fileSize = (int)($_FILES['service_account_file']['size'] ?? 0);

                if ($uploadErr !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName)) {
                    $error = 'Falha no upload do arquivo JSON da Service Account.';
                } elseif ($fileSize <= 0 || $fileSize > GoogleAuthClient::MAX_JSON_BYTES) {
                    $error = 'O arquivo JSON deve ter entre 1 byte e 64 KB.';
                } else {
                    $content = @file_get_contents($tmpName);
                    if (!is_string($content)) {
                        $error = 'Não foi possível ler o arquivo JSON enviado.';
                    } else {
                        $rawJson = $content;
                    }
                }
            } else {
                $rawJson = trim((string)($_POST['service_account_json'] ?? ''));
            }

            if ($error === null) {
                try {
                    $savedMeta = GoogleAuthClient::saveCredentials($rawJson);
                    $message = 'Credenciais da Service Account (' . $savedMeta['client_email'] . ') salvas com sucesso!';
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }
    } elseif (isset($_POST['clear_credentials'])) {
        if (GoogleAuthClient::isCredentialsFromConfig()) {
            $error = 'As credenciais estão definidas em config.local.php e não podem ser removidas pelo painel.';
        } else {
            GoogleAuthClient::clearCredentials();
            Settings::set('google_indexing_enabled', '0');
            $message = 'Credenciais da Service Account removidas e notificações automáticas pausadas.';
        }
    } elseif (isset($_POST['test_oauth'])) {
        $testRes = GoogleAuthClient::testConnection();
        if ($testRes['ok']) {
            $mins = max(1, (int)round($testRes['expires_in'] / 60));
            $message = "Autenticação OAuth2 com o Google validada com sucesso! Token gerado (validade ~{$mins} min, sem consumo da cota diária de URLs).";
        } else {
            $error = 'Falha ao autenticar no Google OAuth2 (HTTP ' . $testRes['status'] . '): ' . $testRes['error'];
        }
    } elseif (isset($_POST['save_settings'])) {
        $enabled = isset($_POST['google_indexing_enabled']) ? '1' : '0';
        $notifyPublish = isset($_POST['google_indexing_notify_publish']) ? '1' : '0';
        $notifyUpdate = isset($_POST['google_indexing_notify_update']) ? '1' : '0';
        $notifyDelete = isset($_POST['google_indexing_notify_delete']) ? '1' : '0';
        $dailyLimit = max(1, min(10000, (int)($_POST['google_indexing_daily_limit'] ?? GoogleIndexingService::DEFAULT_DAILY_LIMIT)));

        Settings::setMany([
            'google_indexing_enabled' => $enabled,
            'google_indexing_notify_publish' => $notifyPublish,
            'google_indexing_notify_update' => $notifyUpdate,
            'google_indexing_notify_delete' => $notifyDelete,
            'google_indexing_daily_limit' => (string)$dailyLimit,
        ]);

        if ($enabled === '1' && !GoogleAuthClient::hasValidCredentials()) {
            $message = 'Configurações salvas! Atenção: adicione o JSON da Service Account abaixo para iniciar os envios ao Google.';
        } else {
            $message = 'Configurações do Google Indexing API salvas com sucesso!';
        }
    } elseif (isset($_POST['manual_submit'])) {
        $rawLines = preg_split('/\r\n|\r|\n/', (string)($_POST['manual_urls'] ?? '')) ?: [];
        $actionType = (string)($_POST['manual_action_type'] ?? GoogleIndexingService::TYPE_UPDATED);
        if (!GoogleIndexingService::isValidActionType($actionType)) {
            $actionType = GoogleIndexingService::TYPE_UPDATED;
        }

        $origin = GoogleIndexingService::resolveSiteOrigin($config);
        $validItems = [];
        $invalidUrls = [];

        foreach ($rawLines as $line) {
            $url = trim($line);
            if ($url === '') {
                continue;
            }
            if (!GoogleIndexingService::isUrlAllowedForSite($url, $config)) {
                $invalidUrls[] = $url;
                continue;
            }
            $validItems[] = ['url' => $url, 'type' => $actionType];
        }

        if (!empty($invalidUrls)) {
            $error = 'URL(s) inválida(s) ou fora do domínio configurado (' . ($origin !== '' ? $origin : 'indefinido') . '): ' . implode(', ', array_slice($invalidUrls, 0, 5));
        } elseif (empty($validItems)) {
            $error = 'Informe pelo menos uma URL válida do site para enviar.';
        } elseif (count($validItems) > GoogleIndexingService::MAX_BATCH_SIZE) {
            $error = 'Limite máximo de ' . GoogleIndexingService::MAX_BATCH_SIZE . ' URLs por envio manual.';
        } else {
            $manualResult = GoogleIndexingService::submitItems($validItems, 'manual', $config);
            if ($manualResult['skipped']) {
                if ($manualResult['reason'] === 'daily_limit_reached') {
                    $error = $manualResult['error'];
                } else {
                    $message = $manualResult['error'];
                }
            } elseif ($manualResult['ok']) {
                $extra = $manualResult['skipped_quota'] > 0
                    ? " ({$manualResult['skipped_quota']} ignorada(s) pelo limite diário)"
                    : '';
                $message = "Notificação enviada com sucesso para {$manualResult['succeeded']} URL(s) ({$actionType}){$extra}.";
            } else {
                $error = sprintf(
                    'Envio concluído com falhas: %d sucesso(s), %d falha(s). %s',
                    $manualResult['succeeded'],
                    $manualResult['failed'],
                    $manualResult['error']
                );
            }
        }
    } elseif (isset($_POST['check_metadata'])) {
        $metaUrl = trim((string)($_POST['metadata_url'] ?? ''));
        if (!GoogleIndexingService::isUrlAllowedForSite($metaUrl, $config)) {
            $origin = GoogleIndexingService::resolveSiteOrigin($config);
            $error = 'Informe uma URL válida pertencente ao domínio configurado (' . ($origin !== '' ? $origin : 'indefinido') . ').';
        } else {
            $metadataResult = GoogleIndexingService::getUrlMetadata($metaUrl, $config);
            if ($metadataResult['ok']) {
                $message = 'Metadados consultados com sucesso no Google Indexing API.';
            } else {
                $error = $metadataResult['error'];
            }
        }
    } elseif (isset($_POST['clear_logs'])) {
        GoogleIndexingRepository::clearLogs();
        $message = 'Histórico de envios do Google Indexing API limpo com sucesso.';
    }
}

$isEnabled = GoogleIndexingService::isEnabled();
$notifyPublish = GoogleIndexingService::shouldNotifyPublish();
$notifyUpdate = GoogleIndexingService::shouldNotifyUpdate();
$notifyDelete = GoogleIndexingService::shouldNotifyDelete();
$dailyLimit = GoogleIndexingService::getDailyLimit();

$credMeta = GoogleAuthClient::getPublicMetadata();
$credFromConfig = GoogleAuthClient::isCredentialsFromConfig();
$origin = GoogleIndexingService::resolveSiteOrigin($config);
$isPublicOrigin = GoogleIndexingService::isPublicHost($origin);

$todayStats = GoogleIndexingRepository::getTodayStats();
$recentLogs = GoogleIndexingRepository::getRecentLogs(50);
$quotaPct = min(100, (int)round(($todayStats['consumed'] / max(1, $dailyLimit)) * 100));

$pageTitle = 'Configurações - Google Indexing API';
$activePage = 'plugin-settings';
require dirname(__DIR__, 2) . '/public/admin/header.php';
?>
<style>
    .gi-container { max-width: 1040px; }
    .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03); margin-bottom: 1.5rem; }
    .alert-success { background: #dcfce7; color: #166534; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; }
    .alert-error { background: #fee2e2; color: #991b1b; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; }
    .alert-info { background: #e0f2fe; color: #075985; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.25rem; font-size: 0.86rem; line-height: 1.5; }
    [data-theme="dark"] .alert-success { background: #064e3b; color: #6ee7b7; }
    [data-theme="dark"] .alert-error { background: #7f1d1d; color: #fca5a5; }
    [data-theme="dark"] .alert-info { background: #0c4a6e; color: #bae6fd; }
    .mono-box { font-family: monospace; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 0.65rem 0.85rem; font-size: 0.86rem; word-break: break-all; }
    .gi-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
    .gi-stat-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.1rem 1.25rem; }
    .gi-stat-label { font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted); font-weight: 700; margin-bottom: 0.35rem; }
    .gi-stat-value { font-size: 1.35rem; font-weight: 800; color: var(--text); }
    .gi-stat-sub { font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem; }
    .gi-progress { height: 6px; border-radius: 999px; background: var(--border); overflow: hidden; margin-top: 0.5rem; }
    .gi-progress-bar { height: 100%; background: var(--primary-accent, #2563eb); transition: width 0.2s ease; }
    .gi-progress-bar.warn { background: #d97706; }
    .gi-progress-bar.danger { background: #dc2626; }
    .gi-badge { display: inline-block; padding: 0.18rem 0.55rem; border-radius: 999px; font-size: 0.74rem; font-weight: 700; }
    .gi-badge-ok { background: #dcfce7; color: #166534; }
    .gi-badge-err { background: #fee2e2; color: #991b1b; }
    .gi-badge-warn { background: #fef3c7; color: #92400e; }
    .gi-badge-info { background: #e0f2fe; color: #0369a1; }
    [data-theme="dark"] .gi-badge-ok { background: #064e3b; color: #6ee7b7; }
    [data-theme="dark"] .gi-badge-err { background: #7f1d1d; color: #fca5a5; }
    [data-theme="dark"] .gi-badge-warn { background: #78350f; color: #fde68a; }
    [data-theme="dark"] .gi-badge-info { background: #0c4a6e; color: #7dd3fc; }
    .gi-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
    @media(max-width: 820px) { .gi-grid-2 { grid-template-columns: 1fr; } }
    .gi-field { margin-bottom: 1rem; }
    .gi-field label { display: block; font-weight: 600; font-size: 0.88rem; margin-bottom: 0.35rem; }
    .gi-hint { font-size: 0.79rem; color: var(--text-muted); margin-top: 0.3rem; }
    .gi-input, .gi-textarea, .gi-select { width: 100%; padding: 0.65rem 0.8rem; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg); color: var(--text); font-size: 0.9rem; font-family: inherit; }
    .gi-textarea { font-family: monospace; font-size: 0.84rem; resize: vertical; }
    .gi-check { display: flex; align-items: flex-start; gap: 0.6rem; font-weight: 600; font-size: 0.9rem; cursor: pointer; margin-bottom: 0.65rem; }
    .gi-check input { margin-top: 0.22rem; }
    .gi-table-wrap { overflow-x: auto; }
    .gi-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
    .gi-table th, .gi-table td { padding: 0.65rem 0.75rem; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
    .gi-table th { font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--text-muted); }
    .gi-url-cell { max-width: 340px; word-break: break-all; font-family: monospace; font-size: 0.8rem; }
    .gi-details { background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 0.85rem 1rem; margin-top: 1rem; font-size: 0.86rem; }
    .gi-details summary { cursor: pointer; font-weight: 700; }
    .gi-details ol { margin: 0.65rem 0 0 1.2rem; padding: 0; line-height: 1.65; }
    .btn-danger-soft { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
    [data-theme="dark"] .btn-danger-soft { background: #7f1d1d; color: #fca5a5; border-color: #991b1b; }
</style>

<div class="gi-container">
    <div class="page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1.5rem;">
        <div>
            <h1 class="page-title" style="margin:0;">Google Indexing API</h1>
            <p class="page-subtitle" style="margin:0.25rem 0 0; color:var(--text-muted);">
                Notificação instantânea e em lote para o Google via OAuth2 Service Account (Indexing API v3).
            </p>
        </div>
        <a href="/admin/plugins.php" class="btn btn-secondary">Voltar para Plugins</a>
    </div>

    <?php if ($message !== null): ?>
        <div class="alert-success"><?= Security::e($message) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="alert-error"><?= Security::e($error) ?></div>
    <?php endif; ?>

    <?php if (!$isPublicOrigin): ?>
        <div class="alert-info">
            <strong>Ambiente local detectado (<?= Security::e($origin !== '' ? $origin : 'indefinido') ?>):</strong>
            envios automáticos e manuais são ignorados automaticamente enquanto <code>app.canonical_origin</code> apontar para um host local/privado.
        </div>
    <?php endif; ?>

    <div class="gi-stats-grid">
        <div class="gi-stat-card">
            <div class="gi-stat-label">Credencial Google</div>
            <div class="gi-stat-value">
                <?php if ($credMeta !== null): ?>
                    <span class="gi-badge gi-badge-ok">Configurada</span>
                <?php else: ?>
                    <span class="gi-badge gi-badge-warn">Pendente</span>
                <?php endif; ?>
            </div>
            <div class="gi-stat-sub">
                <?php if ($credMeta !== null): ?>
                    <?= $credMeta['source'] === 'config' ? 'Via config.local.php' : ($credMeta['encrypted'] ? 'Cifrada em repouso (enc:)' : 'Salva em Settings') ?>
                <?php else: ?>
                    Envie o JSON da Service Account abaixo
                <?php endif; ?>
            </div>
        </div>

        <div class="gi-stat-card">
            <div class="gi-stat-label">Cota Consumida Hoje (UTC)</div>
            <div class="gi-stat-value"><?= $todayStats['consumed'] ?> / <?= $dailyLimit ?></div>
            <div class="gi-progress">
                <div class="gi-progress-bar <?= $quotaPct >= 95 ? 'danger' : ($quotaPct >= 75 ? 'warn' : '') ?>" style="width: <?= $quotaPct ?>%;"></div>
            </div>
            <div class="gi-stat-sub">
                <?= $todayStats['quota_exceeded'] ? 'Alerta: HTTP 429 recebido hoje' : 'Cota padrão Google: 200 req/dia' ?>
            </div>
        </div>

        <div class="gi-stat-card">
            <div class="gi-stat-label">Resultados Hoje</div>
            <div class="gi-stat-value">
                <span style="color:#16a34a;"><?= $todayStats['success'] ?> OK</span>
                <span style="color:var(--text-muted); font-size:0.95rem; font-weight:600;"> / <?= $todayStats['failed'] ?> erro(s)</span>
            </div>
            <div class="gi-stat-sub">Total registrado hoje: <?= $todayStats['total'] ?></div>
        </div>

        <div class="gi-stat-card">
            <div class="gi-stat-label">Automação</div>
            <div class="gi-stat-value">
                <?php if ($isEnabled && $credMeta !== null): ?>
                    <span class="gi-badge gi-badge-ok">Ativa</span>
                <?php elseif ($isEnabled): ?>
                    <span class="gi-badge gi-badge-warn">Aguardando JSON</span>
                <?php else: ?>
                    <span class="gi-badge gi-badge-info">Pausada</span>
                <?php endif; ?>
            </div>
            <div class="gi-stat-sub">Origem: <?= Security::e($origin !== '' ? $origin : 'não definida') ?></div>
        </div>
    </div>

    <!-- Card 1: Credenciais da Service Account -->
    <div class="card">
        <h2 style="margin-top:0; font-size:1.1rem;">1. Credenciais da Google Service Account</h2>

        <?php if ($credMeta !== null): ?>
            <div class="mono-box" style="margin-bottom:1rem;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem;">
                    <div>
                        <strong>client_email:</strong> <span id="giClientEmail"><?= Security::e($credMeta['client_email']) ?></span>
                    </div>
                    <button type="button" class="btn btn-secondary" style="padding:0.3rem 0.65rem; font-size:0.8rem;" onclick="copyServiceAccountEmail(this)">Copiar e-mail</button>
                </div>
                <?php if ($credMeta['project_id'] !== ''): ?>
                    <div style="margin-top:0.35rem;"><strong>project_id:</strong> <?= Security::e($credMeta['project_id']) ?></div>
                <?php endif; ?>
                <?php if ($credMeta['private_key_id_masked'] !== ''): ?>
                    <div style="margin-top:0.35rem;"><strong>private_key_id:</strong> <?= Security::e($credMeta['private_key_id_masked']) ?></div>
                <?php endif; ?>
                <div style="margin-top:0.35rem;"><strong>Chave privada:</strong> •••••••••••••••••••••••• (nunca exibida no navegador)</div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.25rem;">
                <form method="POST" action="" style="display:inline;">
                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <button type="submit" name="test_oauth" value="1" class="btn btn-secondary">Testar Autenticação OAuth2</button>
                </form>
                <?php if (!$credFromConfig): ?>
                    <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Remover a credencial da Service Account e pausar o envio automático?');">
                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <button type="submit" name="clear_credentials" value="1" class="btn btn-danger-soft">Remover Credencial</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($credFromConfig): ?>
            <div class="alert-info" style="margin-bottom:0;">
                Credenciais definidas via constante em <code>config.local.php</code> (<code>GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON</code> ou <code>GOOGLE_INDEXING_KEY_FILE</code>).
            </div>
        <?php else: ?>
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

                <div class="gi-field">
                    <label for="service_account_file">Enviar arquivo JSON da Service Account (.json)</label>
                    <input type="file" id="service_account_file" name="service_account_file" accept=".json,application/json" class="gi-input">
                    <div class="gi-hint">Limite máximo de 64 KB. O arquivo é validado, cifrado em repouso e armazenado com segurança na tabela <code>settings</code>.</div>
                </div>

                <div class="gi-field">
                    <label for="service_account_json">Ou cole o conteúdo JSON diretamente</label>
                    <textarea id="service_account_json" name="service_account_json" rows="5" class="gi-textarea" placeholder='{"type": "service_account", "project_id": "...", "private_key": "-----BEGIN PRIVATE KEY-----\n...", "client_email": "...@....iam.gserviceaccount.com", "token_uri": "https://oauth2.googleapis.com/token"}'></textarea>
                    <div class="gi-hint">Se um arquivo for anexado acima, ele terá prioridade sobre o campo de texto.</div>
                </div>

                <button type="submit" name="save_credentials" value="1" class="btn"><?= $credMeta !== null ? 'Substituir Credencial' : 'Salvar Credencial JSON' ?></button>
            </form>
        <?php endif; ?>

        <details class="gi-details">
            <summary>Como criar a Service Account e autorizar no Google Search Console</summary>
            <ol>
                <li>No <strong>Google Cloud Console</strong>, crie ou selecione um projeto e ative a API <strong>Web Search Indexing API</strong>.</li>
                <li>Acesse <strong>IAM e administrador &rarr; Contas de serviço</strong>, crie uma conta de serviço e gere uma chave do tipo <strong>JSON</strong>.</li>
                <li>Faça upload (ou cole) o arquivo JSON acima e clique em <strong>Testar Autenticação OAuth2</strong>.</li>
                <li>Copie o <code>client_email</code> exibido acima e acesse o <strong>Google Search Console</strong> da propriedade do site.</li>
                <li>Em <strong>Configurações &rarr; Usuários e permissões &rarr; Adicionar usuário</strong>, adicione o <code>client_email</code> com permissão de <strong>Proprietário (Owner)</strong>. Sem essa permissão, o Google retornará <code>HTTP 403</code>.</li>
            </ol>
            <p style="margin:0.65rem 0 0; color:var(--text-muted); font-size:0.82rem;">
                <em>Nota:</em> A Google Indexing API atua em conjunto com os Sitemaps XML do LightPress (<code>/sitemap.xml</code> e <code>/news-sitemap.xml</code>). A cota padrão do Google Cloud é de 200 solicitações de publicação por dia.
            </p>
        </details>
    </div>

    <!-- Card 2: Automação e Limites -->
    <div class="card">
        <h2 style="margin-top:0; font-size:1.1rem;">2. Regras de Automação e Limite Diário</h2>
        <form method="POST" action="">
            <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

            <label class="gi-check">
                <input type="checkbox" name="google_indexing_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
                <span>Habilitar notificações automáticas para a Google Indexing API</span>
            </label>

            <div style="margin-left:1.5rem; margin-bottom:1.15rem;">
                <label class="gi-check" style="font-weight:500;">
                    <input type="checkbox" name="google_indexing_notify_publish" value="1" <?= $notifyPublish ? 'checked' : '' ?>>
                    <span>Notificar <code>URL_UPDATED</code> na primeira publicação de matérias (incluindo agendadas promovidas)</span>
                </label>

                <label class="gi-check" style="font-weight:500;">
                    <input type="checkbox" name="google_indexing_notify_update" value="1" <?= $notifyUpdate ? 'checked' : '' ?>>
                    <span>Notificar <code>URL_UPDATED</code> também ao editar matérias já publicadas (desmarque para economizar cota diária)</span>
                </label>

                <label class="gi-check" style="font-weight:500;">
                    <input type="checkbox" name="google_indexing_notify_delete" value="1" <?= $notifyDelete ? 'checked' : '' ?>>
                    <span>Notificar <code>URL_DELETED</code> ao despublicar, excluir ou alterar o slug de matérias publicadas</span>
                </label>
            </div>

            <div class="gi-field" style="max-width:280px;">
                <label for="google_indexing_daily_limit">Limite diário local de segurança (UTC)</label>
                <input type="number" id="google_indexing_daily_limit" name="google_indexing_daily_limit" min="1" max="10000" value="<?= $dailyLimit ?>" class="gi-input" required>
                <div class="gi-hint">Padrão do Google Cloud: 200/dia. Aumente apenas se sua cota oficial foi expandida.</div>
            </div>

            <button type="submit" name="save_settings" value="1" class="btn">Salvar Configurações</button>
        </form>
    </div>

    <!-- Card 3: Console Manual (Envio e Metadados) -->
    <div class="gi-grid-2">
        <div class="card">
            <h2 style="margin-top:0; font-size:1.1rem;">3. Envio Manual (Individual ou Lote)</h2>
            <form method="POST" action="">
                <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

                <div class="gi-field">
                    <label for="manual_urls">URLs do site (uma por linha, até 100 por envio)</label>
                    <textarea id="manual_urls" name="manual_urls" rows="5" class="gi-textarea" placeholder="<?= Security::e(($origin !== '' ? $origin : 'https://www.exemplo.com.br') . '/minha-materia/') ?>" required><?= Security::e((string)($_POST['manual_urls'] ?? '')) ?></textarea>
                    <div class="gi-hint">Com 2 ou mais URLs, o plugin usa automaticamente o endpoint <code>/batch</code> do Google.</div>
                </div>

                <div class="gi-field">
                    <label for="manual_action_type">Tipo de notificação</label>
                    <select id="manual_action_type" name="manual_action_type" class="gi-select">
                        <option value="<?= GoogleIndexingService::TYPE_UPDATED ?>" <?= (($_POST['manual_action_type'] ?? '') !== GoogleIndexingService::TYPE_DELETED) ? 'selected' : '' ?>>URL_UPDATED (Indexar / Atualizar)</option>
                        <option value="<?= GoogleIndexingService::TYPE_DELETED ?>" <?= (($_POST['manual_action_type'] ?? '') === GoogleIndexingService::TYPE_DELETED) ? 'selected' : '' ?>>URL_DELETED (Remover do índice)</option>
                    </select>
                </div>

                <button type="submit" name="manual_submit" value="1" class="btn btn-secondary">Enviar para o Google</button>
            </form>

            <?php if (is_array($manualResult) && !empty($manualResult['results'])): ?>
                <div class="mono-box" style="margin-top:1rem; max-height:220px; overflow:auto;">
                    <?php foreach ($manualResult['results'] as $resItem): ?>
                        <div style="margin-bottom:0.35rem;">
                            <strong>[HTTP <?= (int)$resItem['status'] ?>]</strong>
                            <?= Security::e((string)$resItem['url']) ?>
                            <?php if (!empty($resItem['ok'])): ?>
                                &mdash; OK<?= !empty($resItem['notify_time']) ? ' (' . Security::e((string)$resItem['notify_time']) . ')' : '' ?>
                            <?php else: ?>
                                &mdash; <?= Security::e((string)$resItem['error']) ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2 style="margin-top:0; font-size:1.1rem;">4. Consultar Metadados no Google</h2>
            <p style="font-size:0.86rem; color:var(--text-muted); margin-top:0;">
                Verifica a última notificação (<code>URL_UPDATED</code> / <code>URL_DELETED</code>) registrada pelo Google para uma URL do site.
            </p>
            <form method="POST" action="">
                <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

                <div class="gi-field">
                    <label for="metadata_url">URL completa do site</label>
                    <input type="url" id="metadata_url" name="metadata_url" class="gi-input" placeholder="<?= Security::e(($origin !== '' ? $origin : 'https://www.exemplo.com.br') . '/minha-materia/') ?>" value="<?= Security::e((string)($_POST['metadata_url'] ?? ($origin !== '' ? $origin . '/' : ''))) ?>" required>
                </div>

                <button type="submit" name="check_metadata" value="1" class="btn btn-secondary">Consultar Metadados</button>
            </form>

            <?php if (is_array($metadataResult) && !empty($metadataResult['ok'])): ?>
                <div class="mono-box" style="margin-top:1rem;">
                    <div><strong>URL:</strong> <?= Security::e($metadataResult['url']) ?></div>
                    <div style="margin-top:0.4rem;">
                        <strong>Último URL_UPDATED:</strong>
                        <?php if ($metadataResult['latest_update'] !== null): ?>
                            <?= Security::e($metadataResult['latest_update']['notifyTime']) ?>
                        <?php else: ?>
                            Nenhum registrado
                        <?php endif; ?>
                    </div>
                    <div style="margin-top:0.4rem;">
                        <strong>Último URL_DELETED:</strong>
                        <?php if ($metadataResult['latest_remove'] !== null): ?>
                            <?= Security::e($metadataResult['latest_remove']['notifyTime']) ?>
                        <?php else: ?>
                            Nenhum registrado
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Card 4: Histórico de Envios -->
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
            <div>
                <h2 style="margin:0; font-size:1.1rem;">5. Histórico Recente de Envios</h2>
                <p style="margin:0.2rem 0 0; font-size:0.82rem; color:var(--text-muted);">
                    Exibindo os últimos 50 registros (retenção automática: 30 dias / até 1.000 entradas).
                </p>
            </div>
            <?php if (!empty($recentLogs)): ?>
                <form method="POST" action="" onsubmit="return confirm('Deseja limpar todo o histórico de envios registrado no banco?');">
                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <button type="submit" name="clear_logs" value="1" class="btn btn-secondary" style="font-size:0.82rem;">Limpar Histórico</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($recentLogs)): ?>
            <p style="color:var(--text-muted); margin:0;">Nenhum envio registrado ainda.</p>
        <?php else: ?>
            <div class="gi-table-wrap">
                <table class="gi-table">
                    <thead>
                        <tr>
                            <th>Data (UTC)</th>
                            <th>URL</th>
                            <th>Tipo</th>
                            <th>Origem</th>
                            <th>Status</th>
                            <th>Detalhe / NotifyTime</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentLogs as $row): ?>
                            <?php $ok = !empty($row['is_success']); ?>
                            <tr>
                                <td style="white-space:nowrap; font-family:monospace; font-size:0.8rem;"><?= Security::e((string)($row['created_at'] ?? '-')) ?></td>
                                <td class="gi-url-cell"><?= Security::e((string)($row['url'] ?? '')) ?></td>
                                <td>
                                    <span class="gi-badge <?= ($row['action_type'] ?? '') === GoogleIndexingService::TYPE_DELETED ? 'gi-badge-warn' : 'gi-badge-info' ?>">
                                        <?= Security::e((string)($row['action_type'] ?? '')) ?>
                                    </span>
                                </td>
                                <td><?= Security::e((string)($row['source'] ?? 'auto')) ?></td>
                                <td style="white-space:nowrap;">
                                    <span class="gi-badge <?= $ok ? 'gi-badge-ok' : 'gi-badge-err' ?>">
                                        HTTP <?= (int)($row['http_status'] ?? 0) ?> <?= $ok ? 'OK' : 'Erro' ?>
                                    </span>
                                </td>
                                <td style="font-size:0.8rem; color:var(--text-muted);">
                                    <?php if ($ok && !empty($row['notify_time'])): ?>
                                        <code><?= Security::e((string)$row['notify_time']) ?></code>
                                    <?php elseif (!empty($row['error_message'])): ?>
                                        <?= Security::e((string)$row['error_message']) ?>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function copyServiceAccountEmail(btn) {
    var el = document.getElementById('giClientEmail');
    if (!el) return;
    var text = el.textContent || '';
    if (!text) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
            var old = btn.textContent;
            btn.textContent = 'Copiado!';
            setTimeout(function() { btn.textContent = old; }, 1800);
        });
    } else {
        var ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        var old = btn.textContent;
        btn.textContent = 'Copiado!';
        setTimeout(function() { btn.textContent = old; }, 1800);
    }
}
</script>

<?php require dirname(__DIR__, 2) . '/public/admin/footer.php'; ?>
