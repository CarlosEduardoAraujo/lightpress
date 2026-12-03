<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Meu Perfil e Alteração de Senha Segura
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\ObjectCache;
use LightPress\Core\Schema;
use LightPress\Core\Security;

$currentUser = Security::requireAuth(null, null, $config, true);
Schema::ensureDiscoverSeoSchema(Database::getConnection(), Database::getDriver());

$message = '';
$error = '';
$isPasswordResetRequired = ((int)($currentUser['password_reset_required'] ?? 0) === 1);

// Atualizar Perfil ou Trocar Senha
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrfToken(Security::getSafeString($_POST, '_csrf_token'))) {
        $error = "Token CSRF inválido ou expirado.";
    } else {
        $action = Security::getSafeString($_POST, 'form_action', 'update_profile');

        if ($action === 'update_profile') {
            if ($isPasswordResetRequired) {
                $error = "Redefinição de senha obrigatória: você deve alterar sua senha antes de atualizar as informações de perfil.";
            } else {
                $name = trim(strip_tags(Security::getSafeString($_POST, 'name')));
                $bio = trim(strip_tags(Security::getSafeString($_POST, 'bio')));
                $jobTitle = mb_substr(trim(strip_tags(Security::getSafeString($_POST, 'job_title'))), 0, 120);
                $sanitizeSocial = static function (string $key): ?string {
                    $raw = Security::getSafeString($_POST, $key);
                    if ($raw === '') return null;
                    $safe = BlockCompiler::sanitizeUrl($raw);
                    return ($safe !== '' && (str_starts_with(strtolower($safe), 'https://') || str_starts_with(strtolower($safe), 'http://'))) ? $safe : null;
                };
                $socialX = $sanitizeSocial('social_x');
                $socialLinkedin = $sanitizeSocial('social_linkedin');
                $socialInstagram = $sanitizeSocial('social_instagram');

                if (empty($name)) {
                    $error = "O nome não pode ficar em branco.";
                } else {
                    Database::query(
                        "UPDATE users SET name = ?, bio = ?, job_title = ?, social_x = ?, social_linkedin = ?, social_instagram = ? WHERE id = ?",
                        [$name, $bio, $jobTitle !== '' ? $jobTitle : null, $socialX, $socialLinkedin, $socialInstagram, (int)$currentUser['id']]
                    );
                    ObjectCache::flushGroup('users');
                    ObjectCache::flushGroup('post_items');
                    $_SESSION['user_name'] = $name;
                    $message = "Perfil atualizado com sucesso!";
                    $currentUser['name'] = $name;
                    $currentUser['bio'] = $bio;
                    $currentUser['job_title'] = $jobTitle;
                    $currentUser['social_x'] = $socialX;
                    $currentUser['social_linkedin'] = $socialLinkedin;
                    $currentUser['social_instagram'] = $socialInstagram;
                }
            }
        } elseif ($action === 'change_password') {
            $currentPass = Security::getSafePassword($_POST, 'current_password');
            $newPass = Security::getSafePassword($_POST, 'new_password');
            $confirmPass = Security::getSafePassword($_POST, 'confirm_password');

            if (!Security::verifyPassword($currentPass, $currentUser['password_hash'])) {
                $error = "A senha atual informada está incorreta.";
            } elseif (strlen($newPass) < 8) {
                $error = "A nova senha deve ter no mínimo 8 caracteres.";
            } elseif ($newPass !== $confirmPass) {
                $error = "A confirmação da nova senha não confere.";
            } else {
                $newHash = Security::hashPassword($newPass);
                $newVersion = (int)$currentUser['session_version'] + 1;
                $userId = (int)$currentUser['id'];

                Database::transaction(function () use ($newHash, $newVersion, $userId): void {
                    Database::query(
                        "UPDATE users SET password_hash = ?, session_version = ?, password_reset_required = 0 WHERE id = ?",
                        [$newHash, $newVersion, $userId]
                    );
                    Database::query(
                        "UPDATE user_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL",
                        [$userId]
                    );
                });

                $_SESSION['session_version'] = $newVersion;
                $message = "Senha alterada com sucesso! Suas outras sessões ativas foram desconectadas por segurança.";
                $currentUser['password_hash'] = $newHash;
                $currentUser['session_version'] = $newVersion;
                $currentUser['password_reset_required'] = 0;
                $isPasswordResetRequired = false;
            }
        }
    }
}

$csrfToken = Security::generateCsrfToken();
$pageTitle = 'Meu Perfil';
$activePage = 'profile';
require __DIR__ . '/header.php';
?>
<style>
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
    @media (max-width: 768px) { .grid { grid-template-columns: 1fr; } }
    .card { padding: 1.75rem; }
    .card-title { font-size: 1.12rem; font-weight: 800; margin-bottom: 1.35rem; color: var(--primary); }
    .form-group { margin-bottom: 1.15rem; }
    label { display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 0.4rem; color: var(--primary); }
    input, textarea { width: 100%; padding: 0.68rem 0.85rem; border: 1px solid var(--border); border-radius: var(--radius-sm); font-size: 0.92rem; font-family: inherit; background: var(--bg); color: var(--text); outline: none; transition: border-color 0.15s, box-shadow 0.15s; }
    input:focus, textarea:focus { border-color: var(--primary-accent); box-shadow: 0 0 0 3px var(--primary-focus); }
    input:disabled { background: var(--surface-hover); color: var(--text-muted); cursor: not-allowed; }
</style>

    <div class="container">
        <div class="page-header">
            <div>
                <h1 class="page-title">Configurações de Perfil</h1>
                <p class="page-subtitle">Gerencie suas informações de exibição e credenciais de acesso</p>
            </div>
        </div>

        <?php if (!empty($isPasswordResetRequired)): ?>
            <div class="alert-error" style="border-left: 4px solid var(--danger); font-weight: 600;">
                <strong>Ação Obrigatória:</strong> Sua conta requer a definição de uma nova senha antes de liberar o acesso às demais áreas do painel.
            </div>
        <?php endif; ?>

        <?php if (!empty($message)): ?><div class="alert-success"><?= Security::e($message) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert-error"><?= Security::e($error) ?></div><?php endif; ?>

        <div class="grid">
            <!-- Dados do Perfil -->
            <div class="card">
                <h2 class="card-title">Informações Pessoais</h2>
                <form method="POST">
                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <input type="hidden" name="form_action" value="update_profile">

                    <div class="form-group">
                        <label for="username">Nome de Usuário (Imutável)</label>
                        <input type="text" id="username" value="<?= Security::e($currentUser['username']) ?>" disabled>
                    </div>

                    <div class="form-group">
                        <label for="email">E-mail</label>
                        <input type="email" id="email" value="<?= Security::e($currentUser['email']) ?>" disabled>
                    </div>

                    <div class="form-group">
                        <label for="name">Nome de Exibição</label>
                        <input type="text" id="name" name="name" value="<?= Security::e($currentUser['name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="bio">Biografia / Assinatura</label>
                        <textarea id="bio" name="bio" rows="3"><?= Security::e($currentUser['bio'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="job_title">Cargo / Especialidade Editorial (E-E-A-T)</label>
                        <input type="text" id="job_title" name="job_title" value="<?= Security::e($currentUser['job_title'] ?? '') ?>" placeholder="Ex: Jornalista Especializado em Motorsport">
                    </div>

                    <div class="form-group">
                        <label for="social_x">X / Twitter (URL completa)</label>
                        <input type="url" id="social_x" name="social_x" value="<?= Security::e($currentUser['social_x'] ?? '') ?>" placeholder="https://x.com/seu_perfil">
                    </div>

                    <div class="form-group">
                        <label for="social_linkedin">LinkedIn (URL completa)</label>
                        <input type="url" id="social_linkedin" name="social_linkedin" value="<?= Security::e($currentUser['social_linkedin'] ?? '') ?>" placeholder="https://www.linkedin.com/in/seu_perfil/">
                    </div>

                    <div class="form-group">
                        <label for="social_instagram">Instagram (URL completa)</label>
                        <input type="url" id="social_instagram" name="social_instagram" value="<?= Security::e($currentUser['social_instagram'] ?? '') ?>" placeholder="https://www.instagram.com/seu_perfil/">
                    </div>

                    <button type="submit" class="btn" style="width: 100%;">Salvar Perfil</button>
                </form>
            </div>

            <!-- Troca de Senha Segura -->
            <div class="card">
                <h2 class="card-title">Segurança e Senha</h2>
                <form method="POST">
                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <input type="hidden" name="form_action" value="change_password">

                    <div class="form-group">
                        <label for="current_password">Senha Atual</label>
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                    </div>

                    <div class="form-group">
                        <label for="new_password">Nova Senha (Mínimo 8 caracteres)</label>
                        <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirme a Nova Senha</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn" style="width: 100%;">Atualizar Senha (Argon2id)</button>
                </form>
            </div>
        </div>
    </div>

    <?php require __DIR__ . '/footer.php'; ?>
