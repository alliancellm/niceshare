<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Hizmet Şartları - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="fotolar/logo.png">
    <style>
        .policy-wrap{ max-width:760px; margin:0 auto; padding:48px 0 80px; }
        .policy-head{ text-align:center; margin-bottom:34px; }
        .policy-head h1{ font-size:clamp(32px,6vw,48px); font-weight:600; margin-top:12px; }
        .policy-head p{ color:var(--text-dim); font-size:13px; margin-top:10px; font-family:var(--font-mono); }
        .policy-content{ padding:34px; }
        .policy-content h2{ font-family:var(--font-display); font-size:22px; font-weight:600; margin-top:30px; margin-bottom:12px; color:var(--brass); }
        .policy-content h2:first-child{ margin-top:0; }
        .policy-content p{ margin-bottom:14px; line-height:1.75; color:var(--text); }
        .policy-content ul{ margin:0 0 14px 20px; padding:0; }
        .policy-content li{ margin-bottom:8px; line-height:1.6; }
    </style>
</head>
<body>
    <header class="dispatch-nav">
        <div class="container row">
            <a href="index.php" class="brandmark">
                <img src="/fotolar/logo.png" alt="NiceShare">
                <span class="word">NiceShare</span>
              
            </a>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-arrow-left"></i> Anasayfaya Dön</a>
            </nav>
            <button id="hamburger-button" aria-label="Menü" class="hamburger-menu">
                <div class="hamburger-line"></div>
                <div class="hamburger-line"></div>
                <div class="hamburger-line"></div>
            </button>
        </div>
        <div id="dropdown-menu" class="container" style="display:none; margin-bottom:14px;">
            <a href="index.php"><i class="fas fa-arrow-left" style="color:var(--brass)"></i>Anasayfaya Dön</a>
        </div>
    </header>

    <main class="container">
        <div class="policy-wrap">
            <div class="policy-head">
                <span class="eyebrow" style="justify-content:center;">Sözleşme &middot; Fiş No 002</span>
                <h1>Hizmet Şartları</h1>
                <p>Son Güncelleme: 25 Ekim 2025</p>
            </div>
            <div class="ticket policy-content">
                <p>NiceShare hizmetlerini kullanarak, aşağıda belirtilen şartları ve koşulları kabul etmiş sayılırsınız. Lütfen bu şartları dikkatlice okuyun.</p>

                <h2>1. Hizmetin Kullanımı</h2>
                <p>NiceShare, kullanıcıların geçici olarak dosya ve metin paylaşmasına olanak tanıyan bir platformdur. Hizmeti yasal ve amaçlarına uygun şekilde kullanmayı kabul edersiniz.</p>

                <h2>2. Yasaklanmış İçerikler</h2>
                <p>Aşağıdaki türde içeriklerin yüklenmesi, paylaşılması veya dağıtılması kesinlikle yasaktır:</p>
                <ul>
                    <li>Telif hakkıyla korunan ve yasal hakkınız olmayan materyaller.</li>
                    <li>Yasadışı, taciz edici, iftira niteliğinde, müstehcen veya nefret söylemi içeren içerikler.</li>
                    <li>Virüsler, kötü amaçlı yazılımlar veya diğer zararlı kodları içeren dosyalar.</li>
                    <li>Herhangi bir kişinin gizliliğini ihlal eden kişisel bilgiler.</li>
                </ul>

                <h2>3. Sorumluluk</h2>
                <p>Paylaştığınız tüm içeriklerin sorumluluğu tamamen size aittir. NiceShare, kullanıcı tarafından yüklenen içeriklerden sorumlu tutulamaz. Yasadışı faaliyetler tespit edildiğinde, ilgili içerikleri silme ve yetkili makamlarla iş birliği yapma hakkını saklı tutarız.</p>

                <h2>4. Hizmetin Sona Erdirilmesi</h2>
                <p>Bu hizmet şartlarını ihlal etmeniz durumunda, hesabınıza veya hizmete erişiminize önceden haber vermeksizin son verme hakkımızı saklı tutarız.</p>

                <h2>5. Garanti Reddi</h2>
                <p>NiceShare, "olduğu gibi" sunulmaktadır. Hizmetin kesintisiz veya hatasız olacağını garanti etmiyoruz. Veri kaybından veya hizmet kesintisinden kaynaklanabilecek herhangi bir zarardan sorumlu değiliz.</p>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© 2025 NiceShare. Tüm hakları saklıdır.</p>
            <div class="links">
                <a href="privacy.php">Gizlilik Politikası</a>
                <a href="terms.php" style="color:var(--brass);">Hizmet Şartları</a>
            </div>
        </div>
    </footer>

<script>
    const hamburgerButton = document.getElementById('hamburger-button');
    const dropdownMenu = document.getElementById('dropdown-menu');
    hamburgerButton.addEventListener('click', (e) => {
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
    document.addEventListener('DOMContentLoaded', () => {
        const html = document.documentElement;
        const saved = localStorage.getItem('theme');
        html.classList.add(saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
    });
</script>
</body>
</html>