<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Gerenciador de Usuários e Autores
 * Gestão de repórteres, colunistas, biografias, avatares, senhas e perfis
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\Authorization;
use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\ObjectCache;
use LightPress\Core\Schema;
use LightPress\Core\Security;

$currentUser = Security::requireAuth(Authorization::ACTION_MANAGE_USERS);
Schema::ensureDiscoverSeoSchema(Database::getConnection(), Database::getDriver());

$message = '';
$error = '';
$activationLink = '';

$editUser = null;
$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $editUser = Database::fetchOne("SELECT * FROM users WHERE id = ? LIMIT 1", [$editId]);
}

// 1. Processar Ações POST (Alternar Status, Excluir, Criar ou Editar)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrfToken(Security::getSafeString($_POST, '_csrf_token'))) {
        $error = "Token CSRF inválido ou expirado.";
    } elseif ((int)($_POST['toggle_id'] ?? 0) > 0) {
        $toggleUserId = (int)$_POST['toggle_id'];
        if ($toggleUserId === (int)$currentUser['id']) {
            $error = "Você não pode desativar seu próprio usuário.";
        } else {
            try {
                Database::transaction(function () use ($toggleUserId): void {
                    $forUpdate = Database::getDriver() === 'mysql' ? ' FOR UPDATE' : '';
                    $targetToggle = Database::fetchOne(
                        "SELECT id, role, is_active FROM users WHERE id = ?" . $forUpdate,
                        [$toggleUserId]
                    );

                    if (!$targetToggle) {
                        throw new \RuntimeException("Usuário não encontrado.");
                    }

                    if ($targetToggle['role'] === 'admin' && (int)$targetToggle['is_active'] === 1) {
                        $otherAdmins = (int)Database::fetchValue(
                            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?" . $forUpdate,
                            [$toggleUserId]
                        );
                        if ($otherAdmins === 0) {
                            throw new \RuntimeException("Não é permitido desativar o único administrador ativo do sistema.");
                        }
                    }

                    Database::query(
                        "UPDATE users SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END, session_version = session_version + 1 WHERE id = ?",
                        [$toggleUserId]
                    );
                    Database::query(
                        "UPDATE user_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL",
                        [$toggleUserId]
                    );
                });

                header("Location: /admin/users.php");
                exit;
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
    } elseif (Security::getSafeString($_POST, 'action', 'create') === 'delete') {
        $deleteId = (int)($_POST['delete_id'] ?? 0);
        $reassignToId = (int)($_POST['reassign_to_id'] ?? 0);

        if ($deleteId <= 0) {
            $error = "Usuário inválido para exclusão.";
        } elseif ($deleteId === (int)$currentUser['id']) {
            $error = "Você não pode excluir sua própria conta.";
        } else {
            try {
                $deletedName = '';
                $reassignedToName = '';
                $reassignedCounts = ['posts' => 0, 'revisions' => 0, 'media' => 0];

                Database::transaction(function () use ($deleteId, $reassignToId, &$deletedName, &$reassignedToName, &$reassignedCounts): void {
                    $forUpdate = Database::getDriver() === 'mysql' ? ' FOR UPDATE' : '';
                    $targetRow = Database::fetchOne(
                        "SELECT id, name, role, is_active FROM users WHERE id = ?" . $forUpdate,
                        [$deleteId]
                    );

                    if (!$targetRow) {
                        throw new \RuntimeException("Usuário não encontrado.");
                    }

                    if ($targetRow['role'] === 'admin' && (int)$targetRow['is_active'] === 1) {
                        $otherAdmins = (int)Database::fetchValue(
                            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?" . $forUpdate,
                            [$deleteId]
                        );
                        if ($otherAdmins === 0) {
                            throw new \RuntimeException("Não é permitido excluir o único administrador ativo do sistema.");
                        }
                    }

                    $postsCount = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM posts WHERE user_id = ?" . $forUpdate,
                        [$deleteId]
                    );
                    $revisionsCount = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM post_revisions WHERE editor_id = ?" . $forUpdate,
                        [$deleteId]
                    );
                    $mediaCount = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM media WHERE user_id = ?" . $forUpdate,
                        [$deleteId]
                    );

                    $hasLinkedContent = ($postsCount + $revisionsCount + $mediaCount) > 0;
                    if ($hasLinkedContent) {
                        if ($reassignToId <= 0 || $reassignToId === $deleteId) {
                            throw new \RuntimeException(
                                "Este usuário possui conteúdos vinculados ({$postsCount} matéria(s), {$revisionsCount} revisão(ões), {$mediaCount} mídia(s)). Selecione um usuário para reatribuir a autoria antes de excluir."
                            );
                        }

                        $reassignTarget = Database::fetchOne(
                            "SELECT id, name, is_active FROM users WHERE id = ?" . $forUpdate,
                            [$reassignToId]
                        );
                        if (!$reassignTarget || (int)$reassignTarget['is_active'] !== 1) {
                            throw new \RuntimeException("Usuário de destino para reatribuição não encontrado ou inativo.");
                        }

                        if ($postsCount > 0) {
                            Database::query("UPDATE posts SET user_id = ? WHERE user_id = ?", [$reassignToId, $deleteId]);
                        }
                        if ($revisionsCount > 0) {
                            Database::query("UPDATE post_revisions SET editor_id = ? WHERE editor_id = ?", [$reassignToId, $deleteId]);
                        }
                        if ($mediaCount > 0) {
                            Database::query("UPDATE media SET user_id = ? WHERE user_id = ?", [$reassignToId, $deleteId]);
                        }

                        $reassignedToName = (string)$reassignTarget['name'];
                        $reassignedCounts = [
                            'posts' => $postsCount,
                            'revisions' => $revisionsCount,
                            'media' => $mediaCount,
                        ];
                    }

                    Database::query("DELETE FROM users WHERE id = ?", [$deleteId]);
                    $deletedName = (string)$targetRow['name'];
                });

                ObjectCache::flushGroup('users');
                ObjectCache::flushGroup('post_items');
                if ($editUser && (int)$editUser['id'] === $deleteId) {
                    $editUser = null;
                }

                if ($reassignedToName !== '') {
                    $message = "Usuário '{$deletedName}' excluído com sucesso! Conteúdos vinculados ({$reassignedCounts['posts']} matéria(s), {$reassignedCounts['revisions']} revisão(ões), {$reassignedCounts['media']} mídia(s)) foram reatribuídos para '{$reassignedToName}'.";
                } else {
                    $message = "Usuário '{$deletedName}' excluído com sucesso!";
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
    } else {
        $action = Security::getSafeString($_POST, 'action', 'create');
        $name = Security::getSafeString($_POST, 'name');
        $username = Security::getSafeString($_POST, 'username');
        $email = Security::getSafeString($_POST, 'email');
        $role = Security::getSafeString($_POST, 'role', 'author');
        $bio = Security::getSafeString($_POST, 'bio');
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
        $avatarRaw = Security::getSafeString($_POST, 'avatar');
        $avatar = $avatarRaw !== '' ? BlockCompiler::sanitizeImageUrl($avatarRaw) : null;
        $newPassword = Security::getSafePassword($_POST, 'password');

        if (!in_array($role, ['author', 'editor', 'admin'], true)) {
            $role = 'author';
        }

        if (empty($name) || empty($username) || empty($email)) {
            $error = "Nome, login e e-mail são obrigatórios.";
        } else {
            if ($action === 'edit') {
                $targetId = (int)($_POST['user_id'] ?? 0);
                $existing = Database::fetchOne("SELECT * FROM users WHERE id = ? LIMIT 1", [$targetId]);

                if (!$existing) {
                    $error = "Usuário não encontrado.";
                } else {
                    $editUser = $existing;
                    // Validar se username ou email já existem em outro usuário
                    $duplicate = Database::fetchOne(
                        "SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ? LIMIT 1",
                        [$username, $email, $targetId]
                    );

                    if ($duplicate) {
                        $error = "Nome de usuário ou e-mail já está em uso por outra conta.";
                    } else {
                        try {
                            if (!empty($newPassword) && strlen($newPassword) < 8) {
                                throw new \InvalidArgumentException("A nova senha deve ter no mínimo 8 caracteres.");
                            }
                            $hash = !empty($newPassword) ? Security::hashPassword($newPassword) : null;

                            Database::transaction(function () use ($name, $username, $email, $role, $bio, $jobTitle, $socialX, $socialLinkedin, $socialInstagram, $avatar, $hash, $targetId): void {
                                $forUpdate = Database::getDriver() === 'mysql' ? ' FOR UPDATE' : '';
                                $targetRow = Database::fetchOne(
                                    "SELECT role, is_active FROM users WHERE id = ?" . $forUpdate,
                                    [$targetId]
                                );

                                if (!$targetRow) {
                                    throw new \RuntimeException("Usuário não encontrado.");
                                }

                                if ($targetRow['role'] === 'admin' && (int)$targetRow['is_active'] === 1 && $role !== 'admin') {
                                    $otherAdmins = (int)Database::fetchValue(
                                        "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?" . $forUpdate,
                                        [$targetId]
                                    );
                                    if ($otherAdmins === 0) {
                                        throw new \RuntimeException("Não é permitido rebaixar o único administrador ativo do sistema.");
                                    }
                                }

                                if ($hash !== null) {
                                    Database::query(
                                        "UPDATE users 
                                         SET name = ?, username = ?, email = ?, role = ?, bio = ?, job_title = ?, social_x = ?, social_linkedin = ?, social_instagram = ?, avatar = ?, password_hash = ?, session_version = session_version + 1 
                                         WHERE id = ?",
                                        [$name, $username, $email, $role, $bio, $jobTitle !== '' ? $jobTitle : null, $socialX, $socialLinkedin, $socialInstagram, $avatar, $hash, $targetId]
                                    );
                                    Database::query(
                                        "UPDATE user_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL",
                                        [$targetId]
                                    );
                                } else {
                                    Database::query(
                                        "UPDATE users 
                                         SET name = ?, username = ?, email = ?, role = ?, bio = ?, job_title = ?, social_x = ?, social_linkedin = ?, social_instagram = ?, avatar = ?, session_version = session_version + 1 
                                         WHERE id = ?",
                                        [$name, $username, $email, $role, $bio, $jobTitle !== '' ? $jobTitle : null, $socialX, $socialLinkedin, $socialInstagram, $avatar, $targetId]
                                    );
                                    Database::query(
                                        "UPDATE user_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL",
                                        [$targetId]
                                    );
                                }
                            });

                            ObjectCache::flushGroup('users');
                ObjectCache::flushGroup('post_items');
                            $message = "Perfil de '{$name}' atualizado com sucesso!";
                            $editUser = Database::fetchOne("SELECT * FROM users WHERE id = ? LIMIT 1", [$targetId]);
                        } catch (\Throwable $e) {
                            $error = $e->getMessage();
                        }
                    }
                }
            } else {
                // Criação de novo usuário
                try {
                    $duplicate = Database::fetchOne(
                        "SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1",
                        [$username, $email]
                    );

                    if ($duplicate) {
                        throw new \InvalidArgumentException("Nome de usuário ou e-mail já cadastrado.");
                    }

                    if (!empty($newPassword)) {
                        if (strlen($newPassword) < 8) {
                            throw new \InvalidArgumentException("A senha deve ter no mínimo 8 caracteres.");
                        }
                        $passwordHash = Security::hashPassword($newPassword);
                        $isActive = 1;
                        $resetRequired = 0;
                    } else {
                        // Senha temporária e emissão de link de ativação
                        $tempSecret = bin2hex(random_bytes(16));
                        $passwordHash = Security::hashPassword($tempSecret);
                        $isActive = 0;
                        $resetRequired = 1;
                    }

                    Database::transaction(function (\PDO $pdo) use ($name, $username, $email, $passwordHash, $role, $bio, $jobTitle, $socialX, $socialLinkedin, $socialInstagram, $avatar, $isActive, $resetRequired, $newPassword, &$activationLink, $config): void {
                        Database::query(
                            "INSERT INTO users (name, username, email, password_hash, role, bio, job_title, social_x, social_linkedin, social_instagram, avatar, is_active, password_reset_required, session_version)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
                            [$name, $username, $email, $passwordHash, $role, $bio, $jobTitle !== '' ? $jobTitle : null, $socialX, $socialLinkedin, $socialInstagram, $avatar, $isActive, $resetRequired]
                        );

                        $newUserId = (int)Database::lastInsertId();

                        if (empty($newPassword)) {
                            $rawToken = bin2hex(random_bytes(32));
                            $tokenHash = hash('sha256', $rawToken);
                            $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400);

                            Database::query(
                                "INSERT INTO user_reset_tokens (user_id, token_hash, purpose, expires_at)
                                 VALUES (?, ?, 'activation', ?)",
                                [$newUserId, $tokenHash, $expiresAt]
                            );

                            $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');
                            $activationLink = "{$canonicalOrigin}/admin/activate.php?token={$rawToken}";
                        }
                    });

                    if (!empty($activationLink)) {
                        $message = "Usuário cadastrado com sucesso! Compartilhe o link de ativação abaixo:";
                    } else {
                        $message = "Usuário cadastrado e ativado com a senha definida!";
                    }
                } catch (\Throwable $e) {
                    $error = "Erro ao cadastrar usuário: " . $e->getMessage();
                }
            }
        }
    }
}

// Listar todos os usuários com contagem de matérias, revisões e mídias
$users = Database::fetchAll(
    "SELECT u.*,
            COUNT(p.id) as total_posts,
            (SELECT COUNT(*) FROM posts p2 WHERE p2.user_id = u.id) as total_all_posts,
            (SELECT COUNT(*) FROM post_revisions pr WHERE pr.editor_id = u.id) as total_revisions,
            (SELECT COUNT(*) FROM media m WHERE m.user_id = u.id) as total_media
     FROM users u
     LEFT JOIN posts p ON p.user_id = u.id AND p.status = 'published'
     GROUP BY u.id
     ORDER BY u.name ASC"
);

$activeUsersForReassign = array_values(array_filter($users, static function (array $u): bool {
    return (int)($u['is_active'] ?? 0) === 1;
}));

$csrfToken = Security::generateCsrfToken();
$pageTitle = 'Gerenciador de Usuários e Autores';
$activePage = 'users';
require __DIR__ . '/header.php';
?>
<style>
    .grid { display: grid; grid-template-columns: 1.1fr 2fr; gap: 1.5rem; align-items: flex-start; }
    @media (max-width: 960px) { .grid { grid-template-columns: 1fr; } }
    .card { padding: 1.5rem; }
    .form-group { margin-bottom: 1.15rem; }
    label { display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 0.4rem; color: var(--primary); }
    input, select, textarea { width: 100%; padding: 0.65rem 0.85rem; border: 1px solid var(--border); border-radius: var(--radius-sm); font-size: 0.92rem; font-family: inherit; background: var(--bg); color: var(--text); outline: none; transition: border-color 0.15s, box-shadow 0.15s; }
    input:focus, select:focus, textarea:focus { border-color: var(--primary-accent); box-shadow: 0 0 0 3px var(--primary-focus); }
    .token-box { background: var(--info-bg); border: 1px solid rgba(37, 99, 235, 0.25); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem; }
    .token-input { font-family: monospace; font-size: 0.85rem; background: var(--surface); margin-top: 0.25rem; cursor: pointer; }
    .lp-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55); display: none; align-items: center; justify-content: center; padding: 1rem; z-index: 1000; }
    .lp-modal-backdrop.is-open { display: flex; }
    .lp-modal { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); max-width: 480px; width: 100%; padding: 1.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); }
    .lp-modal-title { font-size: 1.15rem; font-weight: 800; color: var(--primary); margin: 0 0 0.75rem; }
    .lp-modal-summary { font-size: 0.9rem; color: var(--text); line-height: 1.5; margin-bottom: 1rem; }
    .lp-modal-warn { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: var(--radius-sm); padding: 0.75rem; font-size: 0.84rem; margin-bottom: 1rem; }
    .lp-modal-actions { display: flex; gap: 0.65rem; justify-content: flex-end; margin-top: 1.25rem; }
    .btn-danger { background: #dc2626; color: #fff; border: none; padding: 0.6rem 1.1rem; border-radius: var(--radius-sm); font-weight: 700; cursor: pointer; font-size: 0.9rem; }
    .btn-danger:hover { background: #b91c1c; }
</style>

    <div class="container">
        <div class="page-header">
            <div>
                <h1 class="page-title">Equipe Editorial & Gestão de Autores</h1>
                <p class="page-subtitle">Gerencie permissões, convites e contas de acesso ao painel</p>
            </div>
        </div>

        <?php if (!empty($message)): ?><div class="alert-success"><?= Security::e($message) ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert-error"><?= Security::e($error) ?></div><?php endif; ?>

        <?php if (!empty($activationLink)): ?>
            <div class="token-box">
                <strong style="color: #1e40af; display: block; margin-bottom: 0.4rem;">🔗 Link de Ativação de Conta (Válido por 24 horas):</strong>
                <input type="text" readonly value="<?= Security::e($activationLink) ?>" class="token-input" onclick="this.select()">
                <p style="font-size: 0.8rem; color: var(--primary-accent); margin-top: 0.4rem;">
                    Copie e envie este link para o repórter. Ele definirá a própria senha e ativará o acesso com segurança.
                </p>
            </div>
        <?php endif; ?>

        <div class="grid">
            <!-- Formulário de Usuário / Autor -->
            <div class="card">
                <h2 style="font-size: 1.2rem; font-weight: 800; margin-bottom: 1.25rem; color: var(--primary);">
                    <?= $editUser ? 'Editar Perfil de Autor' : 'Novo Membro da Redação' ?>
                </h2>

                <form method="POST" action="/admin/users.php">
                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $editUser ? 'edit' : 'create' ?>">
                    <?php if ($editUser): ?>
                        <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="name">Nome Público de Autor</label>
                        <input type="text" id="name" name="name" required value="<?= Security::e($editUser['name'] ?? '') ?>" placeholder="Ex: Ayrton Senna">
                        <span style="font-size: 0.75rem; color: var(--text-muted);">Assinatura exibida no topo e no box de autor das matérias.</span>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="username">Login de Acesso</label>
                            <input type="text" id="username" name="username" required value="<?= Security::e($editUser['username'] ?? '') ?>" placeholder="ayrton">
                        </div>

                        <div class="form-group">
                            <label for="role">Perfil de Acesso</label>
                            <select id="role" name="role">
                                <option value="author" <?= ($editUser['role'] ?? '') === 'author' ? 'selected' : '' ?>>Autor (Escreve)</option>
                                <option value="editor" <?= ($editUser['role'] ?? '') === 'editor' ? 'selected' : '' ?>>Editor (Publica/Revisa)</option>
                                <option value="admin" <?= ($editUser['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrador Total</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">E-mail Corporativo</label>
                        <input type="email" id="email" name="email" required value="<?= Security::e($editUser['email'] ?? '') ?>" placeholder="autor@speedpress.com">
                    </div>

                    <div class="form-group">
                        <label for="bio">Biografia do Autor</label>
                        <textarea id="bio" name="bio" rows="3" placeholder="Jornalista esportivo especializado em automobilismo internacional e coberturas de GPs..."><?= Security::e($editUser['bio'] ?? '') ?></textarea>
                        <span style="font-size: 0.75rem; color: var(--text-muted);">Apresentada automaticamente na caixa de autor de cada publicação.</span>
                    </div>

                    <div class="form-group">
                        <label for="avatar">URL do Avatar / Foto de Perfil</label>
                        <input type="text" id="avatar" name="avatar" value="<?= Security::e($editUser['avatar'] ?? '') ?>" placeholder="Ex: /uploads/2026/11/foto-autor.avif">
                    </div>

                    <div class="form-group">
                        <label for="job_title">Cargo / Especialidade Editorial (E-E-A-T)</label>
                        <input type="text" id="job_title" name="job_title" value="<?= Security::e($editUser['job_title'] ?? '') ?>" placeholder="Ex: Editor-Chefe">
                    </div>

                    <div class="form-group">
                        <label for="social_x">X / Twitter (URL)</label>
                        <input type="url" id="social_x" name="social_x" value="<?= Security::e($editUser['social_x'] ?? '') ?>" placeholder="https://x.com/...">
                    </div>

                    <div class="form-group">
                        <label for="social_linkedin">LinkedIn (URL)</label>
                        <input type="url" id="social_linkedin" name="social_linkedin" value="<?= Security::e($editUser['social_linkedin'] ?? '') ?>" placeholder="https://www.linkedin.com/in/...">
                    </div>

                    <div class="form-group">
                        <label for="social_instagram">Instagram (URL)</label>
                        <input type="url" id="social_instagram" name="social_instagram" value="<?= Security::e($editUser['social_instagram'] ?? '') ?>" placeholder="https://www.instagram.com/...">
                    </div>

                    <div class="form-group">
                        <label for="password">
                            <?= $editUser ? 'Nova Senha (Opcional - preencha apenas para alterar)' : 'Senha Inicial (Opcional - deixe em branco para gerar link de ativação)' ?>
                        </label>
                        <input type="password" id="password" name="password" placeholder="Mínimo de 8 caracteres" autocomplete="new-password">
                    </div>

                    <div style="display: flex; gap: 0.5rem; margin-top: 1.5rem;">
                        <button type="submit" class="btn" style="flex: 1;">
                            <?= $editUser ? 'Salvar Perfil' : 'Cadastrar Membro' ?>
                        </button>
                        <?php if ($editUser): ?>
                            <a href="/admin/users.php" class="btn btn-secondary">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Listagem de Usuários -->
            <div class="card">
                <h2 style="font-size: 1.2rem; font-weight: 800; margin-bottom: 1.25rem; color: var(--primary);">
                    Equipe da Redação
                </h2>
                <table>
                    <thead>
                        <tr>
                            <th>Autor</th>
                            <th>Perfil</th>
                            <th style="text-align: center;">Artigos</th>
                            <th>Status</th>
                            <th style="text-align: right;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                                        <?php if (!empty($u['avatar'])): ?>
                                            <img src="<?= Security::e($u['avatar']) ?>" alt="<?= Security::e($u['name']) ?>" class="user-avatar">
                                        <?php else: ?>
                                            <div class="user-avatar">
                                                <?= mb_strtoupper(mb_substr($u['name'], 0, 1)) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <strong style="color: var(--primary); display: block;"><?= Security::e($u['name']) ?></strong>
                                            <span style="font-size: 0.8rem; color: var(--text-muted);">@<?= Security::e($u['username']) ?> &bull; <?= Security::e($u['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span style="display: inline-block; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: var(--primary-light); color: var(--primary-accent); text-transform: uppercase;">
                                        <?= Security::e($u['role']) ?>
                                    </span>
                                </td>
                                <td style="text-align: center; font-weight: 700;">
                                    <?= (int)$u['total_posts'] ?>
                                </td>
                                <td>
                                    <span style="display: inline-block; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: <?= $u['is_active'] ? '#dcfce7' : '#fee2e2' ?>; color: <?= $u['is_active'] ? '#166534' : '#991b1b' ?>;">
                                        <?= $u['is_active'] ? 'Ativo' : 'Bloqueado' ?>
                                    </span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a href="/autor/<?= Security::e($u['username']) ?>/" target="_blank" style="color: var(--text-muted); text-decoration: none; font-weight: 600; font-size: 0.82rem; margin-right: 0.5rem;" title="Ver página pública do autor">
                                        Perfil ↗
                                    </a>
                                    <a href="/admin/users.php?edit_id=<?= (int)$u['id'] ?>" style="color: var(--primary-accent); text-decoration: none; font-weight: 700; font-size: 0.85rem; margin-right: 0.5rem;">
                                        Editar
                                    </a>

                                    <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                                        <form method="POST" action="/admin/users.php" style="display:inline; margin-right: 0.5rem;" onsubmit="return confirm('Alternar status deste usuário? Se for bloqueado, suas sessões ativas serão canceladas imediatamente.');">
                                            <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                            <input type="hidden" name="toggle_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" style="background:none; border:none; cursor:pointer; color: <?= $u['is_active'] ? '#d97706' : '#16a34a' ?>; font-size: 0.85rem; font-weight: 600; padding:0;">
                                                <?= $u['is_active'] ? 'Bloquear' : 'Ativar' ?>
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="js-open-delete-user"
                                                data-id="<?= (int)$u['id'] ?>"
                                                data-name="<?= Security::e($u['name']) ?>"
                                                data-username="<?= Security::e($u['username']) ?>"
                                                data-posts="<?= (int)$u['total_all_posts'] ?>"
                                                data-revisions="<?= (int)$u['total_revisions'] ?>"
                                                data-media="<?= (int)$u['total_media'] ?>"
                                                style="background:none; border:none; cursor:pointer; color: #dc2626; font-size: 0.85rem; font-weight: 700; padding:0;">
                                            Excluir
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal de Exclusão e Reatribuição de Autoria -->
    <div id="delete-user-modal" class="lp-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
        <div class="lp-modal">
            <h3 id="delete-modal-title" class="lp-modal-title">Excluir Conta de Usuário</h3>
            <form method="POST" action="/admin/users.php" id="delete-user-form">
                <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="delete_id" id="delete-user-id" value="">

                <p class="lp-modal-summary" id="delete-modal-summary"></p>

                <div id="delete-reassign-box" style="display:none;">
                    <div class="lp-modal-warn" id="delete-linked-info"></div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="reassign-to-id">Reatribuir autoria para:</label>
                        <select name="reassign_to_id" id="reassign-to-id">
                            <?php foreach ($activeUsersForReassign as $candidate): ?>
                                <option value="<?= (int)$candidate['id'] ?>" <?= (int)$candidate['id'] === (int)$currentUser['id'] ? 'selected' : '' ?>>
                                    <?= Security::e($candidate['name']) ?> (@<?= Security::e($candidate['username']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span style="font-size: 0.75rem; color: var(--text-muted); display: block; margin-top: 0.35rem;">
                            Todas as matérias, revisões editoriais e mídias deste usuário passarão para o autor selecionado antes da exclusão.
                        </span>
                    </div>
                </div>

                <div class="lp-modal-actions">
                    <button type="button" class="btn btn-secondary" id="delete-modal-cancel">Cancelar</button>
                    <button type="submit" class="btn-danger" id="delete-modal-submit">Confirmar Exclusão</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            var modal = document.getElementById('delete-user-modal');
            var deleteIdInput = document.getElementById('delete-user-id');
            var summaryEl = document.getElementById('delete-modal-summary');
            var reassignBox = document.getElementById('delete-reassign-box');
            var linkedInfoEl = document.getElementById('delete-linked-info');
            var reassignSelect = document.getElementById('reassign-to-id');
            var cancelBtn = document.getElementById('delete-modal-cancel');
            var submitBtn = document.getElementById('delete-modal-submit');
            var currentUserId = <?= (int)$currentUser['id'] ?>;

            function closeModal() {
                modal.classList.remove('is-open');
            }

            document.querySelectorAll('.js-open-delete-user').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = parseInt(btn.getAttribute('data-id'), 10);
                    var name = btn.getAttribute('data-name') || '';
                    var username = btn.getAttribute('data-username') || '';
                    var posts = parseInt(btn.getAttribute('data-posts'), 10) || 0;
                    var revisions = parseInt(btn.getAttribute('data-revisions'), 10) || 0;
                    var media = parseInt(btn.getAttribute('data-media'), 10) || 0;
                    var hasLinked = (posts + revisions + media) > 0;

                    deleteIdInput.value = String(id);
                    summaryEl.textContent = 'Tem certeza que deseja excluir permanentemente a conta de ' + name + ' (@' + username + ')? Esta ação não pode ser desfeita.';

                    var firstValidValue = '';
                    Array.prototype.forEach.call(reassignSelect.options, function (opt) {
                        var isSameUser = parseInt(opt.value, 10) === id;
                        opt.disabled = isSameUser;
                        opt.hidden = isSameUser;
                        if (!isSameUser && firstValidValue === '') {
                            firstValidValue = opt.value;
                        }
                    });

                    if (hasLinked) {
                        reassignBox.style.display = 'block';
                        reassignSelect.required = true;
                        reassignSelect.value = (currentUserId !== id) ? String(currentUserId) : firstValidValue;
                        linkedInfoEl.textContent = 'Este usuário possui conteúdos vinculados: ' + posts + ' matéria(s), ' + revisions + ' revisão(ões) e ' + media + ' mídia(s).';
                        submitBtn.textContent = 'Reatribuir e Excluir';
                    } else {
                        reassignBox.style.display = 'none';
                        reassignSelect.required = false;
                        submitBtn.textContent = 'Confirmar Exclusão';
                    }

                    modal.classList.add('is-open');
                });
            });

            cancelBtn.addEventListener('click', closeModal);
            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    closeModal();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeModal();
                }
            });
        })();
    </script>
    <?php require __DIR__ . '/footer.php'; ?>
