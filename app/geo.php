<?php
declare(strict_types=1);

/**
 * Centralized, efficient country access restriction middleware.
 *
 * - O(1) zero-network lookup via HTTP_CF_IPCOUNTRY when GEO_TRUST_CLOUDFLARE_HEADER is true.
 * - 6-hour file-cached fallback with 1.5s timeout for non-Cloudflare self-host deployments.
 * - Always exempts CLI, localhost/private LAN IPs, authenticated admins, and system endpoints.
 */
function geo_is_private_or_local_ip(string $ip): bool
{
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
        return true;
    }
    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) === false;
}

function geo_resolve_client_ip(): string
{
    $trustCf = defined('GEO_TRUST_CLOUDFLARE_HEADER') && GEO_TRUST_CLOUDFLARE_HEADER === true;
    if ($trustCf && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cfIp = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
            return $cfIp;
        }
    }
    return trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
}

function geo_lookup_country(string $ip): ?string
{
    // 1. O(1) Cloudflare header when explicitly trusted
    $trustCf = defined('GEO_TRUST_CLOUDFLARE_HEADER') && GEO_TRUST_CLOUDFLARE_HEADER === true;
    if ($trustCf && !empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
        $cc = strtoupper(trim((string)$_SERVER['HTTP_CF_IPCOUNTRY']));
        if (preg_match('/^[A-Z]{2}$/', $cc) && $cc !== 'XX' && $cc !== 'T1') {
            return $cc;
        }
    }

    // 2. Local temp-file cache (TTL: 6 hours) to avoid repeated external API calls
    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/niceshare_geo_cache';
    $cacheFile = $cacheDir . '/' . hash('sha256', $ip) . '.json';
    $ttl = 21600;

    if (is_file($cacheFile)) {
        $cached = @json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['ts'], $cached['cc']) && (time() - (int)$cached['ts']) < $ttl) {
            return is_string($cached['cc']) && $cached['cc'] !== '' ? $cached['cc'] : null;
        }
    }

    // 3. Lightweight external lookup with strict 1.5s timeout
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 1.5,
            'ignore_errors' => true,
            'header' => "User-Agent: NiceShare-GeoCheck/1.0\r\n",
        ],
    ]);
    $raw = @file_get_contents('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode', false, $ctx);
    $cc = null;
    if (is_string($raw) && $raw !== '') {
        $data = @json_decode($raw, true);
        if (is_array($data) && ($data['status'] ?? '') === 'success' && !empty($data['countryCode'])) {
            $candidate = strtoupper(trim((string)$data['countryCode']));
            if (preg_match('/^[A-Z]{2}$/', $candidate)) {
                $cc = $candidate;
            }
        }
    }

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0750, true);
    }
    if (is_dir($cacheDir) && is_writable($cacheDir)) {
        @file_put_contents($cacheFile, json_encode(['ts' => time(), 'cc' => $cc]), LOCK_EX);
    }

    return $cc;
}

function enforceGeoRestriction(array $ayarlar, bool $isAdmin): void
{
    if (PHP_SAPI === 'cli' || $isAdmin) {
        return;
    }
    $enabled = isset($ayarlar['only_tr']) && (string)$ayarlar['only_tr'] === '1';
    if (!$enabled) {
        return;
    }

    // Exempt admin login, install wizard, maintenance endpoints, and error page
    $script = basename($_SERVER['PHP_SELF'] ?? '');
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (
        in_array($script, ['admin.php', 'install.php', 'check_maintenance.php', 'maintenance.php', 'error.php'], true)
        || str_starts_with($uri, '/admin/')
    ) {
        return;
    }

    $ip = geo_resolve_client_ip();
    if (geo_is_private_or_local_ip($ip)) {
        return;
    }

    $allowed = defined('GEO_ALLOWED_COUNTRIES') && is_array(GEO_ALLOWED_COUNTRIES) && !empty(GEO_ALLOWED_COUNTRIES)
        ? GEO_ALLOWED_COUNTRIES
        : ['TR'];
    $failMode = defined('GEO_FAIL_MODE') ? strtolower((string)GEO_FAIL_MODE) : 'open';

    $country = geo_lookup_country($ip);
    if ($country === null) {
        if ($failMode !== 'closed') {
            return;
        }
    } elseif (in_array($country, $allowed, true)) {
        return;
    }

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $isApi = isset($_GET['api'])
        || isset($_GET['ajax_count'])
        || $xhr === 'xmlhttprequest'
        || str_contains($accept, 'application/json');

    http_response_code(403);
    if ($isApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'code' => 'GEO_RESTRICTED',
            'message' => 'Bu hizmet bulunduğunuz bölgeden erişime kapalıdır.',
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="tr" class="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 — Bölgesel Kısıtlama</title><link rel="stylesheet" href="/assets/niceshare.css?v=3"></head><body><main class="container" style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;"><div class="ticket" style="max-width:480px;width:100%;padding:32px;text-align:center;"><span class="eyebrow">403 · Bölgesel Erişim Kısıtlaması</span><h1 style="font-size:28px;margin-top:12px;">Erişim Kısıtlandı</h1><p style="color:var(--text-dim);margin-top:12px;line-height:1.6;">Bu sunucu şu anda yalnızca izinli ülke/bölge bağlantıları kabul etmektedir.</p></div></main></body></html>';
    exit();
}
