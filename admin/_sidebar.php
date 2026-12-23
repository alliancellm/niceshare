<?php
// Shared unified sidebar menu across all admin/* pages
$__curAdminPage = basename($_SERVER['PHP_SELF'] ?? '');
$__adminNavItems = [
    ['file' => 'adminpaneli.php', 'label' => 'Genel Panel', 'icon' => 'fa-gauge-high', 'god_only' => false],
    ['file' => 'dosya.php', 'label' => 'Dosyalar', 'icon' => 'fa-folder-open', 'god_only' => false],
    ['file' => 'sohbetadmin.php', 'label' => 'Sohbet Kontrol', 'icon' => 'fa-comments', 'god_only' => false],
    ['file' => 'kullanicilariyonet.php', 'label' => 'Kullanıcı Yönetimi', 'icon' => 'fa-users-cog', 'god_only' => false],
    ['file' => 'mesajlari_yonet.php', 'label' => 'Gelen Kutusu', 'icon' => 'fa-envelope', 'god_only' => false],
    ['file' => 'toplusil.php', 'label' => 'Toplu Silici', 'icon' => 'fa-trash', 'god_only' => false],
    ['file' => 'sql_sorgu.php', 'label' => 'SQL Sorgusu', 'icon' => 'fa-database', 'god_only' => false],
    ['file' => 'cmd.php', 'label' => 'CMD', 'icon' => 'fa-terminal', 'god_only' => false],
    ['file' => 'slmmm.php', 'label' => 'Ban Sayfası', 'icon' => 'fa-user-slash', 'god_only' => false],
    ['file' => 'searchalltables.php', 'label' => 'Tablo Arayıcı', 'icon' => 'fa-magnifying-glass', 'superadmin_only' => true],
    ['file' => 'yetkili_yonetim.php', 'label' => 'Yetkili Yönetimi', 'icon' => 'fa-crown', 'superadmin_only' => true],
];
?>
<ul class="sidebar-menu">
<?php foreach ($__adminNavItems as $__item):
    $__allowed = !empty($__item['superadmin_only'])
        ? !empty($is_superadmin)
        : (function_exists('can_access_page') ? can_access_page($__item['file']) : true);
    if (!$__allowed) continue;
    $__active = ($__curAdminPage === $__item['file']);
?>
    <li>
        <a href="<?= htmlspecialchars($__item['file'], ENT_QUOTES, 'UTF-8') ?>" class="<?= $__active ? 'active' : '' ?>">
            <i class="fas <?= htmlspecialchars($__item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
            <?= htmlspecialchars($__item['label'], ENT_QUOTES, 'UTF-8') ?>
        </a>
    </li>
<?php endforeach; ?>
    <li style="margin-top:8px; padding-top:8px; border-top:1px solid var(--line, rgba(239,232,214,0.12));">
        <a href="/index.php"><i class="fas fa-arrow-left"></i> Siteye Dön</a>
    </li>
</ul>
