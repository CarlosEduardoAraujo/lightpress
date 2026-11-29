<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Contatos & Newsletter
 */

use LightPress\Core\Database;
use LightPress\Core\Security;
use LightPress\Plugin\ContatosNewsletter\LeadsService;

if (!class_exists(LeadsService::class, false)) {
    require_once __DIR__ . '/src/LeadsService.php';
}

LeadsService::ensureTablesSchema();
$csrfToken = isset($csrfToken) && is_string($csrfToken) ? $csrfToken : '';

// Exportação CSV segura de inscritos da Newsletter
if (isset($_GET['export']) && $_GET['export'] === 'newsletter') {
    $rows = Database::fetchAll("SELECT id, email, origem, status, created_at FROM newsletter ORDER BY created_at DESC");
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="newsletter-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
    }
    $out = fopen('php://output', 'wb');
    if ($out) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Email', 'Origem', 'Status', 'Data']);
        foreach ($rows as $row) {
            fputcsv($out, [
                (string)$row['id'],
                LeadsService::sanitizeCsvCell((string)$row['email']),
                LeadsService::sanitizeCsvCell((string)$row['origem']),
                LeadsService::sanitizeCsvCell((string)$row['status']),
                LeadsService::sanitizeCsvCell((string)$row['created_at']),
            ]);
        }
        fclose($out);
    }
    exit;
}

$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = Security::getSafeString($_POST, '_csrf_token');
    if (!Security::validateCsrfToken($submittedToken)) {
        $error = 'Token de segurança CSRF inválido ou expirado.';
    } else {
        $action = Security::getSafeString($_POST, 'lead_action');

        if ($action === 'update_contact') {
            $contactId = (int)($_POST['contact_id'] ?? 0);
            $respondida = !empty($_POST['respondida']) ? 1 : 0;
            $anotacoes = Security::getSafeString($_POST, 'anotacoes');
            if ($contactId > 0) {
                Database::query(
                    "UPDATE contatos SET respondida = ?, anotacoes = ?, horario_resposta = ? WHERE id = ?",
                    [$respondida, $anotacoes !== '' ? $anotacoes : null, $respondida ? gmdate('H:i:s') : null, $contactId]
                );
                $message = "Contato #{$contactId} atualizado com sucesso!";
            }
        } elseif ($action === 'delete_contact') {
            $contactId = (int)($_POST['contact_id'] ?? 0);
            if ($contactId > 0) {
                Database::query("DELETE FROM contatos WHERE id = ?", [$contactId]);
                $message = "Contato #{$contactId} removido.";
            }
        } elseif ($action === 'delete_newsletter') {
            $subId = (int)($_POST['subscriber_id'] ?? 0);
            if ($subId > 0) {
                Database::query("DELETE FROM newsletter WHERE id = ?", [$subId]);
                $message = "Inscrito #{$subId} removido da newsletter.";
            }
        }
    }
}

$tab = Security::getSafeString($_GET, 'tab', 'contatos');
if (!in_array($tab, ['contatos', 'newsletter'], true)) {
    $tab = 'contatos';
}

$totalContacts = (int)Database::fetchValue("SELECT COUNT(*) FROM contatos");
$pendingContacts = (int)Database::fetchValue("SELECT COUNT(*) FROM contatos WHERE respondida = 0");
$totalSubscribers = (int)Database::fetchValue("SELECT COUNT(*) FROM newsletter");

$contacts = Database::fetchAll("SELECT * FROM contatos ORDER BY created_at DESC LIMIT 100");
$subscribers = Database::fetchAll("SELECT * FROM newsletter ORDER BY created_at DESC LIMIT 200");

$pageTitle = 'Contatos & Newsletter';
$activePage = 'plugin-settings';
require dirname(__DIR__, 2) . '/public/admin/header.php';
?>
<style>
    .cn-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.5rem; margin-bottom: 1.5rem; }
    .cn-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
    .cn-stat { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.25rem; }
    .cn-stat-num { font-size: 1.75rem; font-weight: 800; color: var(--text); }
    .cn-stat-label { font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem; }
    .cn-tabs { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; }
    .cn-tab { padding: 0.55rem 1.1rem; border-radius: var(--radius); text-decoration: none; font-weight: 700; font-size: 0.88rem; border: 1px solid var(--border); color: var(--text-muted); background: var(--surface); }
    .cn-tab.active { background: var(--primary-accent); border-color: var(--primary-accent); color: #fff; }
    .cn-badge-ok { background: #dcfce7; color: #166534; padding: 0.2rem 0.55rem; border-radius: 999px; font-size: 0.75rem; font-weight: 700; }
    .cn-badge-wait { background: #fef3c7; color: #92400e; padding: 0.2rem 0.55rem; border-radius: 999px; font-size: 0.75rem; font-weight: 700; }
    .alert-success { background: #dcfce7; color: #166534; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; font-weight: 600; }
    .alert-error { background: #fee2e2; color: #991b1b; padding: 0.85rem 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
    th { text-align: left; padding: 0.75rem 1rem; border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; }
    td { padding: 0.85rem 1rem; border-bottom: 1px solid var(--border); vertical-align: top; }
</style>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <a href="/admin/plugins.php" style="color: var(--primary-accent); text-decoration: none; font-size: 0.85rem; font-weight: 700;">&larr; Voltar para Plugins</a>
            <h1 style="font-size: 1.6rem; font-weight: 800; margin-top: 0.35rem;">📬 Contatos &amp; Newsletter</h1>
        </div>
        <a href="/admin/plugin-settings.php?plugin=contatos-newsletter&export=newsletter" class="btn btn-secondary">
            ⬇️ Exportar Newsletter (CSV)
        </a>
    </div>

    <?php if (!empty($message)): ?><div class="alert-success"><?= Security::e($message) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert-error"><?= Security::e($error) ?></div><?php endif; ?>

    <div class="cn-stats">
        <div class="cn-stat">
            <div class="cn-stat-num"><?= $totalContacts ?></div>
            <div class="cn-stat-label">Total de Contatos</div>
        </div>
        <div class="cn-stat">
            <div class="cn-stat-num"><?= $pendingContacts ?></div>
            <div class="cn-stat-label">Aguardando Resposta</div>
        </div>
        <div class="cn-stat">
            <div class="cn-stat-num"><?= $totalSubscribers ?></div>
            <div class="cn-stat-label">Inscritos na Newsletter</div>
        </div>
    </div>

    <div class="cn-tabs">
        <a href="/admin/plugin-settings.php?plugin=contatos-newsletter&tab=contatos" class="cn-tab <?= $tab === 'contatos' ? 'active' : '' ?>">
            Contatos (<?= $totalContacts ?>)
        </a>
        <a href="/admin/plugin-settings.php?plugin=contatos-newsletter&tab=newsletter" class="cn-tab <?= $tab === 'newsletter' ? 'active' : '' ?>">
            Newsletter (<?= $totalSubscribers ?>)
        </a>
    </div>

    <?php if ($tab === 'contatos'): ?>
        <div class="cn-card" style="padding: 0; overflow-x: auto;">
            <?php if (empty($contacts)): ?>
                <div style="padding: 2.5rem; text-align: center; color: var(--text-muted);">Nenhum contato recebido até o momento.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Contato</th>
                            <th>Serviço / Mensagem</th>
                            <th>Status &amp; Anotações</th>
                            <th style="text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contacts as $c): ?>
                            <tr>
                                <td style="min-width: 210px;">
                                    <strong><?= Security::e((string)$c['nome']) ?></strong><br>
                                    <?php if (!empty($c['empresa'])): ?>
                                        <span style="font-size: 0.8rem; color: var(--text-muted);"><?= Security::e((string)$c['empresa']) ?></span><br>
                                    <?php endif; ?>
                                    <?php if (!empty($c['email'])): ?>
                                        <span style="font-size: 0.82rem;">✉️ <?= Security::e((string)$c['email']) ?></span><br>
                                    <?php endif; ?>
                                    <?php if (!empty($c['telefone'])): ?>
                                        <span style="font-size: 0.82rem;">📞 <?= Security::e((string)$c['telefone']) ?></span><br>
                                    <?php endif; ?>
                                    <span style="font-size: 0.75rem; color: var(--text-muted);"><?= Security::e((string)$c['created_at']) ?></span>
                                </td>
                                <td style="max-width: 380px;">
                                    <?php if (!empty($c['servico'])): ?>
                                        <div style="font-weight: 700; font-size: 0.8rem; color: var(--primary-accent); margin-bottom: 0.25rem;">
                                            <?= Security::e((string)$c['servico']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div style="white-space: pre-wrap; font-size: 0.84rem; line-height: 1.45;"><?= Security::e((string)$c['mensagem']) ?></div>
                                </td>
                                <td style="min-width: 240px;">
                                    <form method="POST" style="display: flex; flex-direction: column; gap: 0.45rem;">
                                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                        <input type="hidden" name="lead_action" value="update_contact">
                                        <input type="hidden" name="contact_id" value="<?= (int)$c['id'] ?>">
                                        <label style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; cursor: pointer;">
                                            <input type="checkbox" name="respondida" value="1" <?= !empty($c['respondida']) ? 'checked' : '' ?>>
                                            <span class="<?= !empty($c['respondida']) ? 'cn-badge-ok' : 'cn-badge-wait' ?>">
                                                <?= !empty($c['respondida']) ? 'Respondida' : 'Pendente' ?>
                                            </span>
                                        </label>
                                        <textarea name="anotacoes" rows="2" placeholder="Anotações internas..." style="width: 100%; padding: 0.4rem; border: 1px solid var(--border); border-radius: 6px; font-size: 0.8rem; background: var(--bg); color: var(--text);"><?= Security::e((string)($c['anotacoes'] ?? '')) ?></textarea>
                                        <button type="submit" class="btn btn-secondary" style="padding: 0.3rem 0.6rem; font-size: 0.78rem; align-self: flex-start;">Salvar</button>
                                    </form>
                                </td>
                                <td style="text-align: right;">
                                    <form method="POST" onsubmit="return confirm('Remover este contato?');">
                                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                        <input type="hidden" name="lead_action" value="delete_contact">
                                        <input type="hidden" name="contact_id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="btn btn-secondary" style="color: #dc2626; padding: 0.35rem 0.65rem; font-size: 0.78rem;">Excluir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="cn-card" style="padding: 0; overflow-x: auto;">
            <?php if (empty($subscribers)): ?>
                <div style="padding: 2.5rem; text-align: center; color: var(--text-muted);">Nenhum inscrito na newsletter até o momento.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>E-mail</th>
                            <th>Origem</th>
                            <th>Status</th>
                            <th>Data</th>
                            <th style="text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subscribers as $sub): ?>
                            <tr>
                                <td>#<?= (int)$sub['id'] ?></td>
                                <td><strong><?= Security::e((string)$sub['email']) ?></strong></td>
                                <td><?= Security::e((string)$sub['origem']) ?></td>
                                <td><span class="cn-badge-ok"><?= Security::e((string)$sub['status']) ?></span></td>
                                <td style="color: var(--text-muted);"><?= Security::e((string)$sub['created_at']) ?></td>
                                <td style="text-align: right;">
                                    <form method="POST" onsubmit="return confirm('Remover este inscrito?');">
                                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                        <input type="hidden" name="lead_action" value="delete_newsletter">
                                        <input type="hidden" name="subscriber_id" value="<?= (int)$sub['id'] ?>">
                                        <button type="submit" class="btn btn-secondary" style="color: #dc2626; padding: 0.35rem 0.65rem; font-size: 0.78rem;">Excluir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__, 2) . '/public/admin/footer.php'; ?>
