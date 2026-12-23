<?php
declare(strict_types=1);

/**
 * Lightweight TR / EN localization and site-settings helper for NiceShare.
 */
function ns_lang(): string
{
    global $ayarlar;
    $lang = strtolower((string)($_GET['lang'] ?? $_SESSION['site_lang'] ?? ($ayarlar['site_lang'] ?? 'tr')));
    if (isset($_GET['lang']) && in_array($lang, ['tr', 'en'], true)) {
        $_SESSION['site_lang'] = $lang;
    }
    return in_array($lang, ['tr', 'en'], true) ? $lang : 'tr';
}

function ns_site_name(): string
{
    global $ayarlar;
    $name = trim((string)($ayarlar['site_name'] ?? 'NiceShare'));
    return $name !== '' ? $name : 'NiceShare';
}

function ns_max_upload_mb(): int
{
    global $ayarlar;
    $mb = (int)($ayarlar['max_upload_mb'] ?? 10);
    if ($mb < 1) {
        $mb = 10;
    }
    if ($mb > 135) {
        $mb = 135;
    }
    return $mb;
}

function t(string $key): string
{
    static $dict = [
        'tr' => [
            'nav_chat' => 'Sohbet',
            'nav_admin' => 'Admin',
            'nav_login' => 'Giriş Yap',
            'nav_register' => 'Kayıt Ol',
            'nav_logout' => 'Çıkış',
            'hero_eyebrow' => 'Kargo Fişi · Şifreli Depo',
            'hero_title_1' => 'Dosyanı bırak,',
            'hero_title_2' => 'iz bırakma.',
            'hero_lead' => 'İçeriğini yükle, bir bağlantı al, süresi dolunca kendiliğinden buharlaşsın. Kayıt zorunlu değil — istersen tamamen anonim gönder.',
            'tab_file' => 'Dosya',
            'tab_text' => 'Metin',
            'burn_once' => '1 kez açılınca sil (Yak)',
            'burn_once_active' => 'Yak aktif (1 görüntüleme)',
            'create_link' => 'Bağlantı Oluştur',
            'btn_password' => 'Şifre',
            'btn_expiry' => 'Süre',
            'btn_limit' => 'Sınır',
        ],
        'en' => [
            'nav_chat' => 'Chat',
            'nav_admin' => 'Admin',
            'nav_login' => 'Sign In',
            'nav_register' => 'Sign Up',
            'nav_logout' => 'Sign Out',
            'hero_eyebrow' => 'Dispatch Ticket · Encrypted Vault',
            'hero_title_1' => 'Drop your file,',
            'hero_title_2' => 'leave no trace.',
            'hero_lead' => 'Upload files or text, get a short link, and let it vanish automatically on expiry. No account required — share anonymously anytime.',
            'tab_file' => 'File',
            'tab_text' => 'Text',
            'burn_once' => 'Burn after reading (1 view)',
            'burn_once_active' => 'Burn active (1 view)',
            'create_link' => 'Create Share Link',
            'btn_password' => 'Password',
            'btn_expiry' => 'Expiry',
            'btn_limit' => 'Limit',
        ],
    ];
    $lang = ns_lang();
    return $dict[$lang][$key] ?? $dict['tr'][$key] ?? $key;
}
