<?php
session_start();
require_once __DIR__ . '/app/database.php';
/*
require_once __DIR__ . '/app/security/blocker.php';

include __DIR__ . '/app/security/guvenlik.php';

echo "<pre>";
var_dump($_SESSION);
echo "</pre>";


*/

require __DIR__ . '/app/bootstrap.php';

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$isAdmin = !empty($is_admin) || (isset($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true);

require_once __DIR__ . '/app/users.php';

if (isset($_GET["logout"])) {
    session_unset();
    session_destroy();
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"],
        );
    }
    header("Location: index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(ns_lang(), ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title><?= htmlspecialchars(ns_site_name(), ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars(t('tab_file'), ENT_QUOTES, 'UTF-8') ?> &amp; <?= htmlspecialchars(t('tab_text'), ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="/assets/niceshare.css?v=3">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/crypto-js/4.1.1/crypto-js.min.js"></script>
    <link rel="icon" type="image/png" href="fotolar/logo.webp">
    <link rel="apple-touch-icon" href="fotolar/logo.webp">
    <style>
        /* ---- page-specific: dispatch hero + ticket upload panel ---- */
        .hero{ padding:56px 0 40px; display:grid; grid-template-columns:1.05fr 1fr; gap:56px; align-items:start; }
        @media (max-width:980px){ .hero{ grid-template-columns:1fr; gap:36px; padding-top:32px; }  }

        .hero-copy h1{ font-size:clamp(36px,5.6vw,58px); font-weight:600; margin-top:14px; letter-spacing:-.01em; }
        .hero-copy h1 em{ font-style:italic; color:var(--brass); }
        .hero-copy p.lead{ color:var(--text-dim); font-size:16px; max-width:46ch; margin-top:16px; line-height:1.6; }

        .route{ margin-top:34px; display:flex; flex-direction:column; gap:0; }
        .route-step{ display:flex; gap:16px; padding:16px 0; border-top:1px solid var(--line); }
        .route-step:first-child{ border-top:1px solid var(--line); }
        .route-num{ font-family:var(--font-mono); font-size:12px; color:var(--brass); width:26px; flex-shrink:0; padding-top:2px; }
        .route-step h3{ font-size:15px; font-weight:700; font-family:var(--font-body); }
        .route-step p{ color:var(--text-dim); font-size:13px; margin:4px 0 0; }

        .panel{ padding:22px; }
        .panel-tabs{ display:flex; gap:6px; background:var(--surface-2); padding:5px; border-radius:999px; margin-bottom:20px; }
        .panel-tabs button{
            flex:1; border:none; background:transparent; padding:10px 12px; border-radius:999px;
            font-family:var(--font-body); font-weight:700; font-size:13px; color:var(--text-dim); cursor:pointer;
            display:flex; align-items:center; justify-content:center; gap:8px; transition:all .15s ease;
        }
        .panel-tabs button.active{ background:var(--brass); color:#1a1206; }

        .tab-panel{ display:none; flex-direction:column; gap:14px; }
        .tab-panel.active{ display:flex; }

        .panel-title{ display:flex; align-items:center; gap:10px; }
        .panel-title .ico{ width:34px; height:34px; border-radius:10px; background:var(--surface-2); display:flex; align-items:center; justify-content:center; color:var(--brass); flex-shrink:0; }
        .panel-title h2{ font-size:16px; font-family:var(--font-body); font-weight:800; }
        .panel-hint{ font-size:12.5px; color:var(--text-dim); margin:0; }

        .drop-area{
            display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px;
            text-align:center; height:190px; border-radius:var(--radius-sm);
            border:1.5px dashed var(--line-strong); cursor:pointer; padding:18px;
            transition:border-color .2s ease, background .2s ease, transform .2s ease;
        }
        .drop-area:hover{ border-color:var(--brass); background:var(--surface-2); }
        .drop-area.drag-over{ border-color:var(--brass); background:var(--surface-2); transform:scale(1.01); }
        .drop-area.file-selected{ border-color:var(--ok); border-style:solid; background:var(--surface-2); }
        .drop-icon-container{ width:48px; height:48px; border-radius:50%; background:var(--surface-2); display:flex; align-items:center; justify-content:center; color:var(--brass); }
        .drop-area.file-selected .drop-icon-container{ color:var(--ok); }
        #drop-text{ font-weight:700; font-size:14px; }
        #file-name-display{ font-size:12px; color:var(--text-dim); font-family:var(--font-mono); }

        textarea.input{ height:190px; resize:vertical; font-family:var(--font-mono); font-size:13.5px; }

        .stamp-row{ display:grid; grid-template-columns:repeat(3,1fr); gap:8px; }
        .stamp-btn{
            display:flex; flex-direction:column; align-items:center; gap:6px; padding:12px 6px;
            border-radius:var(--radius-sm); border:1px solid var(--line); background:var(--surface-2);
            color:var(--text-dim); font-size:11px; font-weight:700; cursor:pointer; transition:all .15s ease;
            font-family:var(--font-body);
        }
        .stamp-btn:hover{ border-color:var(--brass); color:var(--text); }
        .stamp-btn.set{ border-color:var(--brass); color:var(--brass); background:color-mix(in srgb, var(--brass) 10%, var(--surface-2)); }

        .tear{ display:flex; align-items:center; justify-content:space-between; gap:16px; padding-top:18px; flex-wrap:wrap; }
        .tear .track{ font-family:var(--font-mono); font-size:11px; color:var(--text-dim); }

        .quick-chip{ padding:6px 12px; border-radius:999px; font-size:11px; font-weight:700; border:1px solid var(--line-strong); background:transparent; color:var(--text-dim); cursor:pointer; }
        .quick-chip:hover{ border-color:var(--seal); color:var(--seal); }

        .toggle-row{ display:flex; align-items:center; justify-content:space-between; padding:12px 14px; border-radius:var(--radius-sm); background:var(--surface-2); border:1px solid var(--line); }
        .toggle-row strong{ font-size:13px; display:block; }
        .toggle-row span{ font-size:11px; color:var(--text-dim); }
        .switch{ position:relative; width:42px; height:24px; flex-shrink:0; }
        .switch input{ opacity:0; width:0; height:0; }
        .switch .slider{ position:absolute; inset:0; background:var(--line-strong); border-radius:999px; cursor:pointer; transition:.2s; }
        .switch .slider::before{ content:''; position:absolute; width:18px; height:18px; left:3px; top:3px; background:#fff; border-radius:50%; transition:.2s; }
        .switch input:checked + .slider{ background:var(--brass); }
        .switch input:checked + .slider::before{ transform:translateX(18px); }


        .menu-btn{ display:none; background:var(--surface-2); border:1px solid var(--line); border-radius:10px; cursor:pointer; padding:0; align-items:center; justify-content:center; width:38px; height:38px; }
        .line{ fill:none; stroke:var(--text); stroke-width:6; stroke-linecap:round; transition:stroke-dasharray 400ms cubic-bezier(0.16,1,0.3,1), stroke-dashoffset 400ms cubic-bezier(0.16,1,0.3,1); }
        .line-top{ stroke-dasharray:60 207; } .line-middle{ stroke-dasharray:60 60; } .line-bottom{ stroke-dasharray:60 207; }
        .menu-btn.active .line-top{ stroke-dasharray:90 207; stroke-dashoffset:-134; }
        .menu-btn.active .line-middle{ stroke-dasharray:1 60; stroke-dashoffset:-30; opacity:0; }
        .menu-btn.active .line-bottom{ stroke-dasharray:90 207; stroke-dashoffset:-134; }

        @media (max-width:768px){
            .menu-btn{ display:flex; }
        }

    </style>
</head>
<body>

    <div id="preloader">
        <div class="logo-box">
            <div class="shimmer"></div>
            <img src="/fotolar/logo.webp" alt="Logo" class="loader-logo">
        </div>
    </div>

    <header class="dispatch-nav">
        <div class="container row">
            <a href="/" class="brandmark">
                <img src="/fotolar/logo.webp" alt="NiceShare">

                <span class="word"><?= htmlspecialchars(ns_site_name(), ENT_QUOTES, 'UTF-8') ?></span>

            </a>

            <nav class="nav-links">
                <a href="chat/index.php"><i class="fas fa-comments"></i> <?= htmlspecialchars(t('nav_chat'), ENT_QUOTES, 'UTF-8') ?></a>
                <a href="?lang=<?= ns_lang() === 'tr' ? 'en' : 'tr' ?>" title="Dil / Language"><i class="fas fa-globe"></i> <?= ns_lang() === 'tr' ? 'EN' : 'TR' ?></a>
                <button onclick="toggleTheme()" id="theme-toggle"><i class="fas fa-moon" id="theme-icon"></i> <span id="theme-label"><?= htmlspecialchars(t('theme_dark'), ENT_QUOTES, 'UTF-8') ?></span></button>
                <a href="admin.php" class="accent"><i class="fas fa-user-shield"></i> <?= htmlspecialchars(t('nav_admin'), ENT_QUOTES, 'UTF-8') ?></a>
            </nav>

            <div class="nav-auth">
                <?php if (isLoggedIn()): ?>
                    <a href="user_settings.php" class="btn btn-ghost" title="<?= htmlspecialchars(t('nav_settings'), ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-cog"></i></a>
                    <a href="?logout=1" class="btn btn-outline-seal"><i class="fas fa-sign-out-alt"></i> <?= htmlspecialchars(t('nav_logout'), ENT_QUOTES, 'UTF-8') ?></a>
                <?php else: ?>
                    <button onclick="openModal('login-modal')" class="btn btn-ghost"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES, 'UTF-8') ?></button>
                    <button onclick="openModal('register-modal')" class="btn btn-brass"><?= htmlspecialchars(t('nav_register'), ENT_QUOTES, 'UTF-8') ?></button>
                <?php endif; ?>
            </div>


            <button class="menu-btn" id="hamburger-button" aria-label="Menü">
                <svg width="35" height="35" viewBox="0 0 100 100">
                    <path class="line line-top" d="M 20,29.000046 H 80.000231 C 80.000231,29.000046 94.498839,28.817352 94.532987,66.711331 94.543142,77.980673 90.966081,81.670246 85.259173,81.668997 79.552261,81.667751 75.000211,74.999942 75.000211,74.999942 L 25.000021,25.000058" />
                    <path class="line line-middle" d="M 20,50 H 80" />
                    <path class="line line-bottom" d="M 20,70.999954 H 80.000231 C 80.000231,70.999954 94.498839,71.182648 94.532987,33.288669 94.543142,22.019327 90.966081,18.329754 85.259173,18.331003 79.552261,18.332249 75.000211,25.000058 75.000211,25.000058 L 25.000021,74.999942" />
                </svg>
            </button>
        </div>

        <div id="dropdown-menu" class="container" style="display:none; margin-bottom:14px;">
            <a href="chat/index.php"><i class="fas fa-comments" style="color:var(--brass)"></i><?= htmlspecialchars(t('nav_chat'), ENT_QUOTES, 'UTF-8') ?></a>
            <a href="?lang=<?= ns_lang() === 'tr' ? 'en' : 'tr' ?>"><i class="fas fa-globe" style="color:var(--brass)"></i><?= ns_lang() === 'tr' ? 'English (EN)' : 'Türkçe (TR)' ?></a>
            <button onclick="toggleTheme()"><i class="fas fa-moon"></i><span id="theme-label-m"><?= htmlspecialchars(t('theme_dark_full'), ENT_QUOTES, 'UTF-8') ?></span></button>
            <a href="admin.php"><i class="fas fa-user-shield" style="color:var(--brass)"></i><?= htmlspecialchars(t('nav_admin'), ENT_QUOTES, 'UTF-8') ?></a>
            <div class="divider"></div>
            <?php if (isLoggedIn()): ?>
                <a href="user_settings.php"><i class="fas fa-cog"></i><?= htmlspecialchars(t('nav_settings'), ENT_QUOTES, 'UTF-8') ?></a>
                <a href="?logout=1" style="color:var(--seal)"><i class="fas fa-sign-out-alt"></i><?= htmlspecialchars(t('nav_logout_full'), ENT_QUOTES, 'UTF-8') ?></a>
            <?php else: ?>
                <button onclick="openModal('login-modal')"><i class="fas fa-sign-in-alt"></i><?= htmlspecialchars(t('nav_login'), ENT_QUOTES, 'UTF-8') ?></button>
                <button onclick="openModal('register-modal')"><i class="fas fa-user-plus"></i><?= htmlspecialchars(t('nav_register'), ENT_QUOTES, 'UTF-8') ?></button>
            <?php endif; ?>
        </div>
    </header>

    <main class="container">
        <section class="hero">
            <div class="hero-copy">
                <span class="eyebrow"><?= htmlspecialchars(t('hero_eyebrow'), ENT_QUOTES, 'UTF-8') ?></span>
                <h1><?= htmlspecialchars(t('hero_title_1'), ENT_QUOTES, 'UTF-8') ?><br><em><?= htmlspecialchars(t('hero_title_2'), ENT_QUOTES, 'UTF-8') ?></em></h1>
                <p class="lead"><?= htmlspecialchars(t('hero_lead'), ENT_QUOTES, 'UTF-8') ?></p>

                <div class="route">
                    <div class="route-step">
                        <span class="route-num">01</span>
                        <div><h3><?= htmlspecialchars(t('step1_title'), ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars(t('step1_desc'), ENT_QUOTES, 'UTF-8') ?></p></div>
                    </div>
                    <div class="route-step">
                        <span class="route-num">02</span>
                        <div><h3><?= htmlspecialchars(t('step2_title'), ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars(t('step2_desc'), ENT_QUOTES, 'UTF-8') ?></p></div>
                    </div>
                    <div class="route-step">
                        <span class="route-num">03</span>
                        <div><h3><?= htmlspecialchars(t('step3_title'), ENT_QUOTES, 'UTF-8') ?></h3><p><?= htmlspecialchars(t('step3_desc'), ENT_QUOTES, 'UTF-8') ?></p></div>
                    </div>
                </div>
            </div>

            <div class="ticket panel">
                <div class="panel-tabs">
                    <button class="tab active" onclick="openTab(event, 'file-panel')"><i class="fas fa-file-upload"></i><?= htmlspecialchars(t('tab_file'), ENT_QUOTES, 'UTF-8') ?></button>
                    <button class="tab" onclick="openTab(event, 'text-panel')"><i class="fas fa-font"></i><?= htmlspecialchars(t('tab_text'), ENT_QUOTES, 'UTF-8') ?></button>
                </div>

                <form id="main-form" method="post" enctype="multipart/form-data">
                    <div id="file-panel" class="tab-panel active">
                        <div class="panel-title"><span class="ico"><i class="fas fa-cloud-upload-alt"></i></span><h2><?= htmlspecialchars(t('file_panel_title'), ENT_QUOTES, 'UTF-8') ?></h2></div>
                        <p class="panel-hint"><?= htmlspecialchars(t('file_panel_hint'), ENT_QUOTES, 'UTF-8') ?></p>

                        <label id="drop-area" for="file-upload-input" class="drop-area">
                            <div id="drop-icon-container" class="drop-icon-container">
                                <i id="drop-icon" class="fas fa-cloud-upload-alt" style="font-size:20px;"></i>
                            </div>
                            <p id="drop-text"><?= htmlspecialchars(t('drop_text'), ENT_QUOTES, 'UTF-8') ?></p>
                            <p id="file-name-display"></p>
                        </label>
                        <input class="hidden" name="fileToUpload[]" id="file-upload-input" type="file" multiple />
                    </div>

                    <div id="text-panel" class="tab-panel">
                        <div class="panel-title"><span class="ico"><i class="fas fa-keyboard"></i></span><h2><?= htmlspecialchars(t('text_panel_title'), ENT_QUOTES, 'UTF-8') ?></h2></div>
                        <p class="panel-hint"><?= htmlspecialchars(t('text_panel_hint'), ENT_QUOTES, 'UTF-8') ?></p>
                        <textarea name="textContent" class="input" placeholder="<?= htmlspecialchars(t('text_placeholder'), ENT_QUOTES, 'UTF-8') ?>"></textarea>
                    </div>

                    <input type="hidden" id="form-password-input" name="filePassword" value="">
                    <input type="hidden" id="protection-status-input" name="protectWithPassword" value="0">
                    <input type="hidden" id="expiry-minutes-input" name="expiryMinutes" value="10080">
                    <input type="hidden" id="view-limit-input" name="viewLimit" value="0">

                    <div class="ticket-notch tear">
                        <div class="stamp-row" style="flex:1;">
                            <button id="password-button" type="button" onclick="openModal('set-password-modal')" class="stamp-btn"><i class="fas fa-lock"></i><?= htmlspecialchars(t('btn_password'), ENT_QUOTES, 'UTF-8') ?></button>
                            <button id="expiry-button" type="button" onclick="openModal('set-expiration-modal')" class="stamp-btn"><i class="fas fa-hourglass-half"></i><?= htmlspecialchars(t('btn_expiry'), ENT_QUOTES, 'UTF-8') ?></button>
                            <button id="limit-button" type="button" onclick="openModal('set-limit-modal')" class="stamp-btn"><i class="fas fa-eye"></i><?= htmlspecialchars(t('btn_limit'), ENT_QUOTES, 'UTF-8') ?></button>
                        </div>
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:10px; flex-wrap:wrap;">
                        <button type="button" id="burn-once-btn" class="quick-chip" onclick="toggleBurnAfterReading()" style="display:inline-flex; align-items:center; gap:6px;">
                            <i class="fas fa-fire"></i> <span id="burn-once-label"><?= htmlspecialchars(t('burn_once'), ENT_QUOTES, 'UTF-8') ?></span>
                        </button>
                        <span style="font-family:var(--font-mono); font-size:11px; color:var(--text-dim);">Max: <?= ns_max_upload_mb() ?> MB</span>
                    </div>
                    <button type="submit" id="submit-btn" class="btn btn-brass btn-block is-idle" aria-disabled="true" title="<?= htmlspecialchars(t('tip_need_input'), ENT_QUOTES, 'UTF-8') ?>" data-tip="<?= htmlspecialchars(t('tip_need_input'), ENT_QUOTES, 'UTF-8') ?>" style="height:50px; margin-top:12px; font-size:14px; position:relative;">
                        <?= htmlspecialchars(t('create_link'), ENT_QUOTES, 'UTF-8') ?> <i class="fas fa-arrow-right"></i>
                    </button>
                    <style>
                        #submit-btn.is-idle { opacity: 0.5; cursor: not-allowed; filter: grayscale(0.25); }
                        #submit-btn.is-idle:hover { filter: grayscale(0.25); }
                        #submit-btn.is-idle:active { transform: none; }
                        #submit-btn.is-idle::after {
                            content: attr(data-tip);
                            position: absolute;
                            bottom: calc(100% + 8px);
                            left: 50%;
                            transform: translateX(-50%) translateY(4px);
                            background: var(--surface);
                            color: var(--text);
                            border: 1px solid var(--line-strong);
                            border-radius: 8px;
                            padding: 6px 11px;
                            font-size: 12px;
                            font-weight: 600;
                            white-space: nowrap;
                            box-shadow: var(--shadow);
                            opacity: 0;
                            pointer-events: none;
                            transition: opacity .15s ease, transform .15s ease;
                            z-index: 20;
                        }
                        #submit-btn.is-idle:hover::after {
                            opacity: 1;
                            transform: translateX(-50%) translateY(0);
                        }
                    </style>
                    <script>
                        function toggleBurnAfterReading() {
                            const inp = document.getElementById('view-limit-input');
                            const btn = document.getElementById('burn-once-btn');
                            const lbl = document.getElementById('burn-once-label');
                            const limitBtn = document.getElementById('limit-button');
                            if (!inp || !btn) return;
                            const active = inp.value === '1';
                            inp.value = active ? '0' : '1';
                            btn.style.borderColor = active ? '' : 'var(--seal)';
                            btn.style.color = active ? '' : 'var(--seal)';
                            if (lbl) lbl.textContent = active ? <?= json_encode(t('burn_once')) ?> : <?= json_encode(t('burn_once_active')) ?>;
                            if (limitBtn) limitBtn.classList.toggle('set', !active);
                        }
                    </script>
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION[
                        "csrf_token"
                    ] ?>">
                </form>
            </div>
        </section>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© <?= date("Y") ?> <?= htmlspecialchars(ns_site_name(), ENT_QUOTES, 'UTF-8') ?> — dispatch office</p>
            <div class="links">
                <a href="privacy.php"><?= htmlspecialchars(t('footer_privacy'), ENT_QUOTES, 'UTF-8') ?></a>
                <a href="terms.php"><?= htmlspecialchars(t('footer_terms'), ENT_QUOTES, 'UTF-8') ?></a>
            </div>
        </div>
    </footer>

    <!-- ===== Password modal ===== -->
    <div id="set-password-modal" class="modal">
        <div class="modal-content">
            <div class="modal-head">
                <h2><?= htmlspecialchars(t('pw_modal_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(t('pw_modal_desc'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-body">
                <label class="field"><?= htmlspecialchars(t('pw_new'), ENT_QUOTES, 'UTF-8') ?>
                    <div style="position:relative;">
                        <input class="input password-input" id="new-password" placeholder="<?= htmlspecialchars(t('pw_new_ph'), ENT_QUOTES, 'UTF-8') ?>" type="password">
                        <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility(this)" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; color:var(--text-dim);"><i class="fas fa-eye"></i></button>
                    </div>
                </label>
                <label class="field"><?= htmlspecialchars(t('pw_confirm'), ENT_QUOTES, 'UTF-8') ?>
                    <div style="position:relative;">
                        <input class="input password-input" id="confirm-password" placeholder="<?= htmlspecialchars(t('pw_confirm_ph'), ENT_QUOTES, 'UTF-8') ?>" type="password">
                        <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility(this)" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; color:var(--text-dim);"><i class="fas fa-eye"></i></button>
                    </div>
                    <p id="password-error" class="error-text hidden"><i class="fas fa-circle-exclamation"></i><?= htmlspecialchars(t('pw_mismatch'), ENT_QUOTES, 'UTF-8') ?></p>
                </label>

                <div class="toggle-row">
                    <div>
                        <strong style="color:var(--brass);"><?= htmlspecialchars(t('e2ee_title'), ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars(t('e2ee_desc'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="e2ee-toggle">
                        <span class="slider"></span>
                    </label>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" onclick="resetPassword(); closeModal('set-password-modal')" class="btn btn-ghost"><?= htmlspecialchars(t('btn_reset'), ENT_QUOTES, 'UTF-8') ?></button>
                <button type="button" onclick="applyPassword()" class="btn btn-brass"><?= htmlspecialchars(t('btn_save'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </div>
    </div>

    <!-- ===== Expiration modal ===== -->
    <div id="set-expiration-modal" class="modal">
        <div class="modal-content">
            <div class="modal-head">
                <h2><?= htmlspecialchars(t('exp_modal_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(t('exp_modal_desc'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-body">
                <div style="display:flex; gap:10px;">
                    <label class="field" style="flex:1;"><?= htmlspecialchars(t('exp_days'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" style="text-align:center;" type="number" id="input-days" value="0" min="0" max="365"
                               oninput="if(parseInt(this.value)>365){this.value=365} if(this.value.length>3){this.value=this.value.slice(0,3)}">
                    </label>
                    <label class="field" style="flex:1;"><?= htmlspecialchars(t('exp_hours'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" style="text-align:center;" type="number" id="input-hours" value="0" min="0" max="23"
                               oninput="if(parseInt(this.value)>23){this.value=23} if(this.value.length>2){this.value=this.value.slice(0,2)}">
                    </label>
                    <label class="field" style="flex:1;"><?= htmlspecialchars(t('exp_minutes'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" style="text-align:center;" type="number" id="input-minutes" value="0" min="0" max="59"
                               oninput="if(parseInt(this.value)>59){this.value=59} if(this.value.length>2){this.value=this.value.slice(0,2)}">
                    </label>
                </div>
                <p id="time-error" class="error-text hidden"><i class="fas fa-circle-exclamation"></i><?= htmlspecialchars(t('exp_error'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-foot">
                <button type="button" onclick="resetExpiry(); closeModal('set-expiration-modal')" class="btn btn-ghost"><?= htmlspecialchars(t('btn_reset'), ENT_QUOTES, 'UTF-8') ?></button>
                <button type="button" onclick="applyExpiry()" class="btn btn-brass"><?= htmlspecialchars(t('btn_save'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </div>
    </div>

    <!-- ===== Limit modal ===== -->
    <div id="set-limit-modal" class="modal">
        <div class="modal-content">
            <div class="modal-head">
                <h2><?= htmlspecialchars(t('lim_modal_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(t('lim_modal_desc'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-body">
                <label class="field"><?= htmlspecialchars(t('lim_label'), ENT_QUOTES, 'UTF-8') ?>
                    <input class="input" type="number" id="input-limit" placeholder="<?= htmlspecialchars(t('lim_ph'), ENT_QUOTES, 'UTF-8') ?>" min="1" max="999">
                </label>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" onclick="document.getElementById('input-limit').value = 1" class="quick-chip"><i class="fas fa-fire"></i> <?= htmlspecialchars(t('lim_burn'), ENT_QUOTES, 'UTF-8') ?></button>
                    <button type="button" onclick="document.getElementById('input-limit').value = 5" class="quick-chip"><?= htmlspecialchars(t('lim_5'), ENT_QUOTES, 'UTF-8') ?></button>
                    <button type="button" onclick="document.getElementById('input-limit').value = 10" class="quick-chip"><?= htmlspecialchars(t('lim_10'), ENT_QUOTES, 'UTF-8') ?></button>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" onclick="resetLimit(); closeModal('set-limit-modal')" class="btn btn-ghost"><?= htmlspecialchars(t('btn_reset'), ENT_QUOTES, 'UTF-8') ?></button>
                <button type="button" onclick="applyLimit()" class="btn btn-brass"><?= htmlspecialchars(t('btn_save'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
        </div>
    </div>

    <!-- ===== Login modal ===== -->
    <div id="login-modal" class="modal">
        <div class="modal-content">
            <div class="modal-head" style="text-align:center;">
                <h2 style="font-size:30px;"><?= htmlspecialchars(t('login_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(t('login_desc'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-body">
                <form action="login.php" method="post" style="display:flex; flex-direction:column; gap:16px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="login">
                    <label class="field"><?= htmlspecialchars(t('field_username'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" placeholder="<?= htmlspecialchars(t('field_username_ph'), ENT_QUOTES, 'UTF-8') ?>" type="text" name="username" required>
                    </label>
                    <label class="field"><?= htmlspecialchars(t('field_password'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" placeholder="<?= htmlspecialchars(t('field_password_ph'), ENT_QUOTES, 'UTF-8') ?>" type="password" name="password" required>
                    </label>
                    <button class="btn btn-brass btn-block" style="height:48px;" type="submit"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES, 'UTF-8') ?></button>
                </form>
                <p style="text-align:center; font-size:13px; color:var(--text-dim);"><?= htmlspecialchars(t('no_account'), ENT_QUOTES, 'UTF-8') ?> <button type="button" style="color:var(--brass); font-weight:700; background:none; border:none; cursor:pointer;" onclick="switchModal('login-modal', 'register-modal')"><?= htmlspecialchars(t('nav_register'), ENT_QUOTES, 'UTF-8') ?></button></p>
            </div>
        </div>
    </div>

    <!-- ===== Register modal ===== -->
    <div id="register-modal" class="modal">
        <div class="modal-content">
            <div class="modal-head" style="text-align:center;">
                <h2 style="font-size:30px;"><?= htmlspecialchars(t('reg_title'), ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(t('reg_desc'), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="modal-body">
                <form action="login.php" method="post" style="display:flex; flex-direction:column; gap:14px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="register">
                    <label class="field"><?= htmlspecialchars(t('field_username'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" placeholder="<?= htmlspecialchars(t('field_username_ph'), ENT_QUOTES, 'UTF-8') ?>" type="text" name="username" required>
                    </label>
                    <label class="field"><?= htmlspecialchars(t('field_email'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" placeholder="<?= htmlspecialchars(t('field_email_ph'), ENT_QUOTES, 'UTF-8') ?>" type="email" name="email" required>
                    </label>
                    <label class="field"><?= htmlspecialchars(t('field_password'), ENT_QUOTES, 'UTF-8') ?>
                        <input class="input" placeholder="<?= htmlspecialchars(t('field_password_ph'), ENT_QUOTES, 'UTF-8') ?>" type="password" name="password" required>
                    </label>
                    <button class="btn btn-brass btn-block" style="height:48px;" type="submit"><?= htmlspecialchars(t('reg_title'), ENT_QUOTES, 'UTF-8') ?></button>
                </form>
                <p style="text-align:center; font-size:13px; color:var(--text-dim);"><?= htmlspecialchars(t('has_account'), ENT_QUOTES, 'UTF-8') ?> <button type="button" style="color:var(--brass); font-weight:700; background:none; border:none; cursor:pointer;" onclick="switchModal('register-modal', 'login-modal')"><?= htmlspecialchars(t('nav_login'), ENT_QUOTES, 'UTF-8') ?></button></p>
            </div>
        </div>
    </div>

<script>
    const hamburgerButton = document.getElementById('hamburger-button');
    const dropdownMenu = document.getElementById('dropdown-menu');
    const fileInput = document.getElementById('file-upload-input');
    const dropArea = document.getElementById('drop-area');
    const dropIconContainer = document.getElementById('drop-icon-container');
    const dropIcon = document.getElementById('drop-icon');
    const dropText = document.getElementById('drop-text');
    const fileNameDisplay = document.getElementById('file-name-display');
    const mainForm = document.getElementById('main-form');
    const formPasswordInput = document.getElementById('form-password-input');
    const protectionStatusInput = document.getElementById('protection-status-input');
    let currentTab = 'file-panel';

    hamburgerButton.addEventListener('click', e => {
        e.stopPropagation();
        const isActive = hamburgerButton.classList.toggle('active');
        dropdownMenu.style.display = isActive ? 'flex' : 'none';
        dropdownMenu.style.flexDirection = 'column';
    });
    document.addEventListener('click', () => {
        if (hamburgerButton.classList.contains('active')) {
            hamburgerButton.classList.remove('active');
            dropdownMenu.style.display = 'none';
        }
    });

    function openModal(modalId) {
        closeAllModals();
        const modal = document.getElementById(modalId);
        if (modal) { document.body.style.overflow = 'hidden'; modal.classList.add('active'); }
    }
    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            if (document.querySelectorAll('.modal.active').length === 0) document.body.style.overflow = '';
        }
    }
    function closeAllModals() { document.querySelectorAll('.modal.active').forEach(modal => closeModal(modal.id)); }

    function openTab(event, tabName) {
        document.querySelectorAll('.tab-panel').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
        document.getElementById(tabName).classList.add('active');
        event.currentTarget.classList.add('active');
        currentTab = tabName;
        mainForm.action = currentTab === 'file-panel' ? 'upload_file.php' : 'share_text.php';
        formPasswordInput.name = currentTab === 'file-panel' ? 'filePassword' : 'textPassword';
    }

    function updateFileDisplay() {
        if (fileInput.files.length > 0) {
            if (fileInput.files.length === 1) {
                fileNameDisplay.textContent = fileInput.files[0].name;
                dropText.innerHTML = 'Dosya Seçildi! Değiştirmek için tekrar tıkla.';
            } else {
                fileNameDisplay.textContent = fileInput.files.length + " dosya seçildi";
                dropText.innerHTML = 'Dosyalar Seçildi! Değiştirmek için tekrar tıkla.';
            }
            dropArea.classList.add('file-selected');
            dropIcon.className = 'fas fa-check';
        } else {
            fileNameDisplay.textContent = '';
            dropArea.classList.remove('file-selected');
            dropText.textContent = 'Dosyaları buraya sürükle ya da seç';
            dropIcon.className = 'fas fa-cloud-upload-alt';
        }
    }

    fileInput.addEventListener('change', updateFileDisplay);
    function preventDefaults(e) { e.preventDefault(); e.stopPropagation(); }
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => { dropArea.addEventListener(eventName, preventDefaults, false); });
    ['dragenter', 'dragover'].forEach(eventName => { dropArea.addEventListener(eventName, () => dropArea.classList.add('drag-over'), false); });
    ['dragleave', 'drop'].forEach(eventName => { dropArea.addEventListener(eventName, () => dropArea.classList.remove('drag-over'), false); });
    dropArea.addEventListener('drop', (e) => { fileInput.files = e.dataTransfer.files; updateFileDisplay(); }, false);

    function setStatus(buttonId, isSet) {
        const button = document.getElementById(buttonId);
        if (button) button.classList.toggle('set', isSet);
    }

    function applyPassword() {
        const newPass = document.getElementById('new-password').value;
        const confirmPass = document.getElementById('confirm-password').value;
        const errorMsg = document.getElementById('password-error');
        const e2eeToggle = document.getElementById('e2ee-toggle');
        const isE2EE = e2eeToggle && e2eeToggle.checked;

        errorMsg.classList.add('hidden'); errorMsg.classList.remove('flex');
        if (!newPass || !confirmPass) {
            errorMsg.innerHTML = '<i class="fas fa-circle-exclamation"></i>Lütfen her iki şifre alanını da doldurun.';
            errorMsg.classList.remove('hidden'); errorMsg.classList.add('flex'); return;
        }
        if (newPass === confirmPass) {
            formPasswordInput.value = newPass;
            protectionStatusInput.value = isE2EE ? '2' : '1';
            setStatus('password-button', true);
            closeModal('set-password-modal');
        } else {
            errorMsg.innerHTML = '<i class="fas fa-circle-exclamation"></i>Şifreler eşleşmiyor';
            errorMsg.classList.remove('hidden'); errorMsg.classList.add('flex');
        }
    }

    function resetPassword() {
        setStatus('password-button', false);
        document.getElementById('new-password').value = '';
        document.getElementById('confirm-password').value = '';
        document.getElementById('password-error').classList.add('hidden');
        if(document.getElementById('e2ee-toggle')) document.getElementById('e2ee-toggle').checked = false;
        formPasswordInput.value = '';
        protectionStatusInput.value = '0';
    }

    function applyExpiry() {
        let d = Math.abs(parseInt(document.getElementById('input-days').value) || 0);
        let h = Math.abs(parseInt(document.getElementById('input-hours').value) || 0);
        let m = Math.abs(parseInt(document.getElementById('input-minutes').value) || 0);
        if (d > 365) d = 365; if (h > 23) h = 23; if (m > 59) m = 59;
        document.getElementById('input-days').value = d;
        document.getElementById('input-hours').value = h;
        document.getElementById('input-minutes').value = m;

        const totalMinutes = (d * 24 * 60) + (h * 60) + m;
        const err = document.getElementById('time-error');
        if (totalMinutes < 1) { err.classList.remove('hidden'); err.classList.add('flex'); return; }
        err.classList.add('hidden'); err.classList.remove('flex');
        document.getElementById('expiry-minutes-input').value = totalMinutes;
        setStatus('expiry-button', true);
        closeModal('set-expiration-modal');
    }

    function resetExpiry() {
        document.getElementById('input-days').value = '0';
        document.getElementById('input-hours').value = '0';
        document.getElementById('input-minutes').value = '0';
        document.getElementById('time-error').classList.add('hidden');
        document.getElementById('expiry-minutes-input').value = currentTab === 'file-panel' ? '10080' : '14400';
        setStatus('expiry-button', false);
    }

    function applyLimit() {
        let val = parseInt(document.getElementById('input-limit').value) || 0;
        if(val > 999) val = 999;
        document.getElementById('view-limit-input').value = val;
        if(val === 0) { resetLimit(); }
        else { setStatus('limit-button', true); closeModal('set-limit-modal'); }
    }

    function resetLimit() {
        document.getElementById('input-limit').value = '';
        document.getElementById('view-limit-input').value = '0';
        setStatus('limit-button', false);
    }

    function togglePasswordVisibility(button) {
        const input = button.closest('div').querySelector('.password-input');
        const icon = button.querySelector('i');
        if (input.type === 'password') { input.type = 'text'; icon.className = 'fas fa-eye-slash'; }
        else { input.type = 'password'; icon.className = 'fas fa-eye'; }
    }

    function switchModal(closeModalId, openModalId) {
        closeModal(closeModalId);
        setTimeout(() => openModal(openModalId), 300);
    }

    window.addEventListener('click', e => {
        if (e.target.classList.contains('modal')) {
            e.target.classList.remove('active');
            if (document.querySelectorAll('.modal.active').length === 0) document.body.style.overflow = '';
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        openTab({ currentTarget: document.querySelector('.tab.active') }, 'file-panel');

        const colorSchemeQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) { html.classList.remove('light', 'dark'); html.classList.add(savedTheme); }
        else { html.classList.add(colorSchemeQuery.matches ? 'dark' : 'light'); }
        updateThemeLabel();

        colorSchemeQuery.addEventListener('change', (e) => {
            if (!localStorage.getItem('theme')) {
                html.classList.remove('light', 'dark');
                html.classList.add(e.matches ? 'dark' : 'light');
                updateThemeLabel();
            }
        });

        window.toggleTheme = function() {
            const currentTheme = html.classList.contains('dark') ? 'dark' : 'light';
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            html.classList.remove(currentTheme); html.classList.add(newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeLabel();
        };

        function updateThemeLabel() {
            const isDark = html.classList.contains('dark');
            const label = isDark ? <?= json_encode(t('theme_light')) ?> : <?= json_encode(t('theme_dark')) ?>;
            const icon = isDark ? 'fa-sun' : 'fa-moon';
            const themeIcon = document.getElementById('theme-icon');
            if (themeIcon) themeIcon.className = 'fas ' + icon;
            const l1 = document.getElementById('theme-label'); if (l1) l1.textContent = label;
            const l2 = document.getElementById('theme-label-m'); if (l2) l2.textContent = label + ' Tema';
        }

        window.addEventListener('load', () => {
            const preloader = document.getElementById('preloader');
            if(preloader) preloader.classList.add('hidden');
        });
        setTimeout(() => {
            const preloader = document.getElementById('preloader');
            if(preloader && !preloader.classList.contains('hidden')) preloader.classList.add('hidden');
        }, 4000);

        function hasShareInput() {
            if (currentTab === 'text-panel') {
                const ta = document.querySelector('textarea[name="textContent"]');
                return !!(ta && ta.value.trim().length > 0);
            }
            return !!(fileInput && fileInput.files && fileInput.files.length > 0);
        }

        function updateSubmitState() {
            const btn = document.getElementById('submit-btn');
            if (!btn) return;
            const ready = hasShareInput();
            btn.classList.toggle('is-idle', !ready);
            btn.setAttribute('aria-disabled', ready ? 'false' : 'true');
            const tip = currentTab === 'text-panel'
                ? <?= json_encode(t('tip_need_text')) ?>
                : <?= json_encode(t('tip_need_input')) ?>;
            btn.setAttribute('title', ready ? '' : tip);
            btn.setAttribute('data-tip', ready ? '' : tip);
        }

        const txtAreaEl = document.querySelector('textarea[name="textContent"]');
        if (txtAreaEl) txtAreaEl.addEventListener('input', updateSubmitState);
        if (fileInput) fileInput.addEventListener('change', updateSubmitState);
        if (dropArea) dropArea.addEventListener('drop', () => setTimeout(updateSubmitState, 0));
        document.querySelectorAll('.panel-tabs .tab').forEach(tb => tb.addEventListener('click', () => setTimeout(updateSubmitState, 0)));
        updateSubmitState();

        let isSubmitting = false;
        mainForm.addEventListener('submit', function(e) {
            if (!hasShareInput()) {
                e.preventDefault();
                updateSubmitState();
                return;
            }
            if (isSubmitting) { e.preventDefault(); return; }
            const protection = protectionStatusInput.value;

            if (protection === '2') {
                e.preventDefault();
                isSubmitting = true;
                const pass = formPasswordInput.value;
                formPasswordInput.value = 'E2EE_HIDDEN';
                const submitBtn = document.getElementById('submit-btn');
                const origText = submitBtn.innerHTML;

                const hiddenSubmit = document.createElement('input');
                hiddenSubmit.type = 'hidden'; hiddenSubmit.name = 'submit'; hiddenSubmit.value = '1';
                mainForm.appendChild(hiddenSubmit);

                if (currentTab === 'text-panel') {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Şifreleniyor...';
                    submitBtn.disabled = true;
                    setTimeout(() => {
                        const txtArea = document.querySelector('textarea[name="textContent"]');
                        const originalText = txtArea.value;
                        const encrypted = CryptoJS.AES.encrypt(originalText, pass).toString();
                        const hiddenText = document.createElement('input');
                        hiddenText.type = 'hidden'; hiddenText.name = 'textContent'; hiddenText.value = encrypted;
                        txtArea.name = 'textContent_ignore';
                        mainForm.appendChild(hiddenText);
                        HTMLFormElement.prototype.submit.call(mainForm);
                    }, 50);
                } else {
                    const files = fileInput.files;
                    if (files.length > 0) {
                        if (files.length > 1) {
                            alert("Uçtan uca şifreleme (E2EE) şu an için sadece tekli dosya yüklemelerinde desteklenmektedir.");
                            submitBtn.innerHTML = origText; submitBtn.disabled = false; isSubmitting = false; return;
                        }
                        const file = files[0];
                        if(file.size > 15 * 1024 * 1024) {
                            alert("Uçtan uca şifreleme (E2EE) için dosya boyutu maksimum 15MB olmalıdır.");
                            isSubmitting = false; return;
                        }
                        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Lütfen bekleyin';
                        submitBtn.disabled = true;
                        const reader = new FileReader();
                        reader.onload = function(evt) {
                            setTimeout(() => {
                                try {
                                    const encrypted = CryptoJS.AES.encrypt(evt.target.result, pass).toString();
                                    const blob = new Blob([encrypted], {type: 'text/plain'});
                                    const newFile = new File([blob], file.name + '.enc', {type: 'text/plain'});
                                    const dt = new DataTransfer(); dt.items.add(newFile);
                                    fileInput.files = dt.files;
                                    HTMLFormElement.prototype.submit.call(mainForm);
                                } catch (err) {
                                    alert("Şifreleme sırasında cihazınızın belleği yetersiz kaldı.");
                                    submitBtn.innerHTML = origText; submitBtn.disabled = false; isSubmitting = false;
                                }
                            }, 100);
                        };
                        reader.onerror = function() {
                            alert("Dosya okuma hatası!");
                            submitBtn.innerHTML = origText; submitBtn.disabled = false; isSubmitting = false;
                        };
                        reader.readAsDataURL(file);
                    } else { HTMLFormElement.prototype.submit.call(mainForm); }
                }
            } else {
                const hiddenSubmit = document.createElement('input');
                hiddenSubmit.type = 'hidden'; hiddenSubmit.name = 'submit'; hiddenSubmit.value = '1';
                mainForm.appendChild(hiddenSubmit);
            }
        });
    });
</script>

<?php if (empty($is_admin)): ?>
<script>
(() => {
    let maintBusy = false;
    const pollMaintenance = () => {
        if (document.hidden || maintBusy) return;
        maintBusy = true;
        fetch('/check_maintenance.php', { cache: 'no-store', credentials: 'same-origin' })
            .then(res => (res.ok ? res.json() : null))
            .then(data => { if (data && (data.maintenance || data.data)) window.location.href = '/maintenance.php'; })
            .catch(() => {})
            .finally(() => { maintBusy = false; });
    };
    setInterval(pollMaintenance, 15000);
})();
</script>
<?php endif; ?>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const loginForm = document.querySelector('#login-modal form');
        const registerForm = document.querySelector('#register-modal form');

        const handleFormSubmit = (form) => {
            form.addEventListener('submit', async function(e) {
                e.preventDefault();
                const formData = new FormData(form);
                const submitButton = form.querySelector('button[type="submit"]');
                const originalButtonText = submitButton.innerHTML;
                submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> İşleniyor...';
                submitButton.disabled = true;

                const existingAlert = form.querySelector('.alert-message');
                if (existingAlert) existingAlert.remove();

                try {
                    const response = await fetch('/login.php', {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    });
                    const rawText = await response.text();
                    let data = null;
                    try {
                        data = JSON.parse(rawText);
                    } catch (_) {
                        throw new Error('Geçersiz sunucu yanıtı');
                    }

                    const alertDiv = document.createElement('div');
                    alertDiv.className = 'alert-message alert ' + (data.success ? 'alert-ok' : 'alert-err');
                    alertDiv.style.marginBottom = '14px';
                    alertDiv.textContent = (data.success ? 'Başarılı! ' : 'Hata! ') + (data.message || '');
                    form.prepend(alertDiv);

                    if (data.success) {
                        setTimeout(() => { window.location.reload(); }, 600);
                    } else {
                        submitButton.innerHTML = originalButtonText;
                        submitButton.disabled = false;
                    }
                } catch (error) {
                    console.error('Giriş isteği hatası:', error);
                    const alertDiv = document.createElement('div');
                    alertDiv.className = 'alert-message alert alert-err';
                    alertDiv.style.marginBottom = '14px';
                    alertDiv.textContent = 'Hata! Sunucuya bağlanırken bir sorun oluştu.';
                    form.prepend(alertDiv);
                    submitButton.innerHTML = originalButtonText;
                    submitButton.disabled = false;
                }
            });
        };

        if (loginForm) handleFormSubmit(loginForm);
        if (registerForm) handleFormSubmit(registerForm);
    });
</script>
</body>
</html>
