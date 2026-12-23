<?php
declare(strict_types=1);

/**
 * Complete TR / EN localization and site-settings helper for NiceShare.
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
            'nav_settings' => 'Ayarlar',
            'nav_login' => 'Giriş Yap',
            'nav_register' => 'Kayıt Ol',
            'nav_logout' => 'Çıkış',
            'nav_logout_full' => 'Çıkış Yap',
            'theme_dark' => 'Koyu',
            'theme_light' => 'Açık',
            'theme_dark_full' => 'Koyu Tema',
            'theme_light_full' => 'Açık Tema',
            'hero_eyebrow' => 'Kargo Fişi · Şifreli Depo',
            'hero_title_1' => 'Dosyanı bırak,',
            'hero_title_2' => 'iz bırakma.',
            'hero_lead' => 'İçeriğini yükle, bir bağlantı al, süresi dolunca kendiliğinden buharlaşsın. Kayıt zorunlu değil — istersen tamamen anonim gönder.',
            'step1_title' => 'Yükle',
            'step1_desc' => 'Dosya sürükle ya da metnini yapıştır.',
            'step2_title' => 'Mühürle',
            'step2_desc' => 'İstersen şifre, süre veya görüntülenme sınırı ekle.',
            'step3_title' => 'Gönder',
            'step3_desc' => 'Tek bağlantı — süresi dolunca sunucudan silinir.',
            'tab_file' => 'Dosya',
            'tab_text' => 'Metin',
            'file_panel_title' => 'Dosya Paylaş',
            'file_panel_hint' => 'Varsayılan olarak 7 gün sonra silinir.',
            'drop_text' => 'Dosyaları buraya sürükle ya da seç',
            'text_panel_title' => 'Metin Paylaş',
            'text_panel_hint' => 'Varsayılan olarak 10 gün sonra silinir.',
            'text_placeholder' => 'Paylaşmak istediğin metni buraya yaz…',
            'burn_once' => '1 kez açılınca sil (Yak)',
            'burn_once_active' => 'Yak aktif (1 görüntüleme)',
            'create_link' => 'Bağlantı Oluştur',
            'tip_need_input' => 'Lütfen önce dosya seçin veya metin girin',
            'tip_need_text' => 'Lütfen önce metin girin',
            'btn_password' => 'Şifre',
            'btn_expiry' => 'Süre',
            'btn_limit' => 'Sınır',
            'btn_reset' => 'Sıfırla',
            'btn_save' => 'Kaydet',
            'footer_privacy' => 'Gizlilik Politikası',
            'footer_terms' => 'Hizmet Şartları',
            'pw_modal_title' => 'Şifre Belirle',
            'pw_modal_desc' => 'Bu öğeyi güvence altına almak için bir şifre oluştur.',
            'pw_new' => 'Yeni Şifre',
            'pw_new_ph' => 'Yeni şifre girin',
            'pw_confirm' => 'Yeni Şifreyi Onayla',
            'pw_confirm_ph' => 'Yeni şifreyi onayla',
            'pw_mismatch' => 'Şifreler eşleşmiyor',
            'e2ee_title' => 'Uçtan Uca Şifreleme',
            'e2ee_desc' => 'Tarayıcıda şifrelenir',
            'exp_modal_title' => 'Sona Erme Süresi',
            'exp_modal_desc' => 'İçeriğin ne zaman tamamen silineceğini belirle.',
            'exp_days' => 'Gün',
            'exp_hours' => 'Saat',
            'exp_minutes' => 'Dakika',
            'exp_error' => 'Geçerli bir süre girin (En az 1 dakika)',
            'lim_modal_title' => 'Görüntülenme Sınırı',
            'lim_modal_desc' => 'İçerik kaç kez görüldükten sonra imha edilsin?',
            'lim_label' => 'Sınır (Maks. 999)',
            'lim_ph' => 'Sınırsız olması için boş bırakın',
            'lim_burn' => 'Okuduktan Sonra Yok Et',
            'lim_5' => '5 Kez',
            'lim_10' => '10 Kez',
            'login_title' => 'Tekrar Hoş Geldin',
            'login_desc' => 'Devam etmek için giriş yap',
            'field_username' => 'Kullanıcı Adı',
            'field_username_ph' => 'Kullanıcı adınızı girin',
            'field_email' => 'E-posta',
            'field_email_ph' => 'E-posta adresinizi girin',
            'field_password' => 'Şifre',
            'field_password_ph' => 'Şifrenizi girin',
            'no_account' => 'Hesabın yok mu?',
            'has_account' => 'Zaten hesabın var mı?',
            'reg_title' => 'Hesap Oluştur',
            'reg_desc' => 'Katılmak için formu doldur',
        ],
        'en' => [
            'nav_chat' => 'Chat',
            'nav_admin' => 'Admin',
            'nav_settings' => 'Settings',
            'nav_login' => 'Sign In',
            'nav_register' => 'Sign Up',
            'nav_logout' => 'Sign Out',
            'nav_logout_full' => 'Sign Out',
            'theme_dark' => 'Dark',
            'theme_light' => 'Light',
            'theme_dark_full' => 'Dark Theme',
            'theme_light_full' => 'Light Theme',
            'hero_eyebrow' => 'Dispatch Ticket · Encrypted Vault',
            'hero_title_1' => 'Drop your file,',
            'hero_title_2' => 'leave no trace.',
            'hero_lead' => 'Upload files or text, get a short link, and let it vanish automatically on expiry. No account required — share anonymously anytime.',
            'step1_title' => 'Upload',
            'step1_desc' => 'Drag and drop files or paste your text.',
            'step2_title' => 'Seal',
            'step2_desc' => 'Optionally add a password, expiry timer, or view limit.',
            'step3_title' => 'Send',
            'step3_desc' => 'One link — automatically purged from the server on expiry.',
            'tab_file' => 'File',
            'tab_text' => 'Text',
            'file_panel_title' => 'Share Files',
            'file_panel_hint' => 'Expires automatically after 7 days by default.',
            'drop_text' => 'Drag files here or click to browse',
            'text_panel_title' => 'Share Text',
            'text_panel_hint' => 'Expires automatically after 10 days by default.',
            'text_placeholder' => 'Write or paste the text you want to share…',
            'burn_once' => 'Burn after reading (1 view)',
            'burn_once_active' => 'Burn active (1 view)',
            'create_link' => 'Create Share Link',
            'tip_need_input' => 'Please select a file or enter text first',
            'tip_need_text' => 'Please enter some text first',
            'btn_password' => 'Password',
            'btn_expiry' => 'Expiry',
            'btn_limit' => 'Limit',
            'btn_reset' => 'Reset',
            'btn_save' => 'Save',
            'footer_privacy' => 'Privacy Policy',
            'footer_terms' => 'Terms of Service',
            'pw_modal_title' => 'Set Password',
            'pw_modal_desc' => 'Create a password to protect this shared item.',
            'pw_new' => 'New Password',
            'pw_new_ph' => 'Enter a password',
            'pw_confirm' => 'Confirm Password',
            'pw_confirm_ph' => 'Confirm your password',
            'pw_mismatch' => 'Passwords do not match',
            'e2ee_title' => 'End-to-End Encryption',
            'e2ee_desc' => 'Encrypted locally in your browser',
            'exp_modal_title' => 'Expiration Time',
            'exp_modal_desc' => 'Choose when this content will be permanently deleted.',
            'exp_days' => 'Days',
            'exp_hours' => 'Hours',
            'exp_minutes' => 'Minutes',
            'exp_error' => 'Enter a valid duration (at least 1 minute)',
            'lim_modal_title' => 'View Limit',
            'lim_modal_desc' => 'Destroy content automatically after how many views?',
            'lim_label' => 'Limit (Max 999)',
            'lim_ph' => 'Leave empty for unlimited',
            'lim_burn' => 'Burn After Reading',
            'lim_5' => '5 Views',
            'lim_10' => '10 Views',
            'login_title' => 'Welcome Back',
            'login_desc' => 'Sign in to continue',
            'field_username' => 'Username',
            'field_username_ph' => 'Enter your username',
            'field_email' => 'Email',
            'field_email_ph' => 'Enter your email address',
            'field_password' => 'Password',
            'field_password_ph' => 'Enter your password',
            'no_account' => "Don't have an account?",
            'has_account' => 'Already have an account?',
            'reg_title' => 'Create Account',
            'reg_desc' => 'Fill out the form to get started',
        ],
    ];
    $lang = ns_lang();
    return $dict[$lang][$key] ?? $dict['tr'][$key] ?? $key;
}
