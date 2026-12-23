<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title>Gizlilik Politikası - NiceShare</title>
    <link rel="stylesheet" href="/assets/niceshare.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="fotolar/logo.webp">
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
                <img src="/fotolar/logo.webp" alt="NiceShare">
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
                <span class="eyebrow" style="justify-content:center;">Sözleşme &middot; Fiş No 001</span>
                <h1>Gizlilik Politikası</h1>
                <p>Son Güncelleme: 25 Ekim 2025</p>
            </div>
            <div class="ticket policy-content">
                <p>NiceShare olarak, kullanıcılarımızın gizliliğine büyük önem veriyoruz. Bu gizlilik politikası, hangi kişisel bilgileri topladığımızı ve bu bilgileri nasıl kullandığımızı açıklamaktadır.</p>

                <h2>Topladığımız Bilgiler</h2>
                <p>Hizmetlerimizi kullandığınızda aşağıdaki bilgileri toplayabiliriz:</p>
                <ul>
                    <li><strong>Yüklenen Dosyalar ve Metinler:</strong> Paylaşım amacıyla yüklediğiniz dosyalar ve metinler sunucularımızda geçici olarak saklanır. Bu içerikler, belirtilen süre sonunda otomatik olarak silinir.</li>
                    <li><strong>Erişim Kayıtları (Loglar):</strong> Hizmetlerimize yapılan her erişim, IP adresi, tarayıcı türü ve erişim zamanı gibi standart sunucu log bilgileriyle kaydedilebilir. Bu bilgiler, hizmetin güvenliğini sağlamak ve olası sorunları teşhis etmek amacıyla kullanılır.</li>
                    <li><strong>Kayıt Bilgileri:</strong> Eğer bir hesap oluşturursanız, kullanıcı adınız, e-posta adresiniz ve şifreniz (güvenli bir şekilde hash'lenmiş olarak) saklanır.</li>
                </ul>

                <h2>Bilgilerin Kullanımı</h2>
                <p>Topladığımız bilgileri şu amaçlarla kullanırız:</p>
                <ul>
                    <li>Hizmeti sağlamak, sürdürmek ve iyileştirmek.</li>
                    <li>Yasadışı veya kötüye kullanım faaliyetlerini önlemek ve tespit etmek.</li>
                    <li>Hizmetin güvenliğini ve bütünlüğünü korumak.</li>
                </ul>

                <h2>Bilgilerin Paylaşımı</h2>
                <p>Kullanıcı verilerini, yasal bir zorunluluk olmadıkça üçüncü taraflarla asla paylaşmayız veya satmayız. Yüklediğiniz içeriklere yalnızca benzersiz URL'ye sahip olan kişiler erişebilir. Eğer bir şifre belirlerseniz, içeriğe erişim yalnızca bu şifreye sahip kişilerle sınırlıdır.</p>

                <h2>Çerezler (Cookies)</h2>
                <p>Hizmetimizin temel işlevselliği için (örneğin, kullanıcı oturumunu açık tutmak) çerezler kullanabiliriz. Reklam veya izleme amacıyla üçüncü taraf çerezleri kullanmıyoruz.</p>

                <h2>Politika Değişiklikleri</h2>
                <p>Bu gizlilik politikasını zaman zaman güncelleyebiliriz. Değişiklikler bu sayfada yayınlandığı andan itibaren geçerli olacaktır.</p>
            </div>
        </div>
    </main>

    <footer class="dispatch-footer">
        <div class="container row">
            <p>© 2025 NiceShare. Tüm hakları saklıdır.</p>
            <div class="links">
                <a href="privacy.php" style="color:var(--brass);">Gizlilik Politikası</a>
                <a href="terms.php">Hizmet Şartları</a>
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