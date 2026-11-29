<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

// Ajustar CSP apenas para a página /tracker/ permitindo Leaflet (unpkg.com) e chamadas ao endpoint Android (suainternet.com)
if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; script-src 'self' https://unpkg.com https://static.cloudflareinsights.com; connect-src 'self' https://suainternet.com https://cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; font-src 'self' data: https://fonts.gstatic.com; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com; frame-ancestors 'self';");
}

$extraHeadHtml = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">' . "\n"
    . '    <link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">';

if (!function_exists('tracker_aes_decrypt')) {
    function tracker_aes_decrypt(string $str, string $key, string $iv): string|false
    {
        $rawKey = hash('MD5', $key, true);
        $rawIv = $iv !== '' ? hash('MD5', $iv, true) : str_repeat(chr(0), 16);
        $raw = base64_decode($str, true);
        if ($raw === false) {
            return false;
        }
        return openssl_decrypt($raw, 'AES-128-CBC', $rawKey, OPENSSL_RAW_DATA, $rawIv);
    }
}

if (!function_exists('tracker_mask_email')) {
    function tracker_mask_email(string $email): string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return '';
        }
        $parts = explode('@', $email, 2);
        if (empty($parts[0]) || empty($parts[1])) {
            return '';
        }
        $visible = substr($parts[0], 0, 2);
        return $visible . '***@' . $parts[1];
    }
}

$mapMode = 'none';
$displayTitle = '';
$endpointGps = '';
$trackingToken = '';

if (isset($_GET['ID']) && is_string($_GET['ID']) && trim($_GET['ID']) !== '') {
    $shareHash = Security::getSafeString($_GET, 'ID');
    $mapMode = 'public';
    $displayTitle = ' - Acompanhamento ao vivo';
    $endpointGps = 'https://suainternet.com/android/gpsconsulta.php?share_id=' . urlencode($shareHash);
} elseif (isset($_GET['user']) && is_string($_GET['user']) && trim($_GET['user']) !== '') {
    $emailUser = Security::getSafeString($_GET, 'user');
    $decoded = tracker_aes_decrypt($emailUser, 'phace1326suainte', 'suainternet1326p');
    if (is_string($decoded) && $decoded !== '' && filter_var($decoded, FILTER_VALIDATE_EMAIL)) {
        $mapMode = 'other';
        $trackingToken = $emailUser;
        $displayTitle = ' - ' . tracker_mask_email($decoded);
        $endpointGps = 'https://suainternet.com/android/gpsconsulta.php?user=' . urlencode($trackingToken);
    } else {
        $displayTitle = ' - Link inválido ou expirado';
    }
}

require dirname(__DIR__) . '/header.php';
?>

<div class="si-tracker-page max-w-7xl mx-auto w-full px-4 py-10">
    <div class="mb-6">
        <h1 class="text-2xl md:text-3xl font-black text-white">
            <?= Security::e((string)($page['title'] ?? 'Rastreador GPS')) ?><?= Security::e($displayTitle) ?>
        </h1>
    </div>

    <?php if (!empty($page['content_html'])): ?>
        <div class="si-prose mb-6 text-sm text-muted">
            <?= BlockCompiler::sanitizeHtml((string)$page['content_html']) ?>
        </div>
    <?php endif; ?>

    <?php if ($mapMode !== 'none' && $endpointGps !== ''): ?>
        <div class="audio-control-wrapper">
            <span class="audio-label">Notificação Sonora:</span>
            <label class="switch">
                <input type="checkbox" id="audioToggle" checked>
                <span class="slider"></span>
            </label>
        </div>

        <div class="map-wrapper">
            <div id="map"></div>
        </div>

        <audio id="demo" src="/uploads/2026/09/beep_short.mp3"></audio>

        <div id="tracker-config" class="hidden"
             data-endpoint="<?= Security::e($endpointGps) ?>"
             data-token="<?= Security::e($trackingToken) ?>"></div>

        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer></script>
        <script src="<?= Security::e(ThemeManager::asset('js/tracker.js')) ?>" defer></script>
    <?php else: ?>
        <div class="glass-card rounded-3xl p-12 text-center border border-white/10 max-w-2xl mx-auto my-8">
            <span class="material-symbols-outlined text-5xl text-primary mb-4 inline-block">share_location</span>
            <h2 class="text-2xl font-bold text-white mb-3">Acompanhamento de Jornada em Tempo Real</h2>
            <p class="text-muted mb-6">
                Utilize um link de compartilhamento ativo (<code class="text-primary">?ID=...</code> ou <code class="text-primary">?user=...</code>) gerado pelo aplicativo para visualizar a posição ao vivo no mapa.
            </p>
            <a href="/jornadas/" class="inline-flex items-center gap-2 bg-primary hover:bg-red-700 text-white px-6 py-3 rounded-xl font-bold transition-all">
                <span>Conhecer Plataforma de Jornadas</span>
                <span class="material-symbols-outlined text-sm">arrow_forward</span>
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
