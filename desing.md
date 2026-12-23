# NiceShare — "Dispatch" Tasarım Sistemi
### Görsel Analiz & Uygulama Rehberi

Bu doküman, NiceShare'in sohbet, kimlik doğrulama ve bakım sayfalarında kullanılan ortak tema mimarisinin ("Dispatch" tasarım dili) teknik dökümüdür. Amaç: başka bir geliştirici veya yapay zekanın bu temayı sıfırdan, birebir kopyalayabilmesi.

---

## 1. Görsel Tema ve Tasarım Dili

**Kimlik:** *Kurye / depo fişi (dispatch ticket) estetiği.* Tasarım, fiziksel bir gönderi makbuzu, gümrük mührü veya eski tip depo fişi metaforu üzerine kurulu. Bu, üç somut mimari kararla ortaya çıkıyor:

- **.ticket bileşeni** — köşeleri yuvarlatılmış, hafif gölgeli "fiş" kartı; tüm içerik blokları (auth formu, bakım kartı, mesaj kutuları) bu kart içine oturuyor.
- **Perforasyon çizgisi** — .ticket-notch: üstte kesikli çizgi + iki yanda dairesel "delik" (::before/::after), fiş koparma hissi veriyor.
- **Mühür/pul renk paleti** — pirinç (brass) + kırmızı mühür (seal) ikilisi, resmi evrak/gümrük damgası çağrışımı yapıyor.

**Stil sınıflandırması:** Minimalist zemin + karakterli serif başlıklar + mono veri etiketleri. Glassmorphism yok, neo-brutalism yok — bunun yerine "editorial / analog-dijital hibrit" denebilecek, dokümante edilmiş bir kimlik.

**Mimari yaklaşım:**
- Koyu/açık tema tamamen CSS custom property üzerinden yönetiliyor (html.dark / html.light), JS sadece class toggle + prefers-color-scheme fallback yapıyor.
- Görsel hiyerarşi üç katman: **nav (sabit üst şerit)** → **içerik (ticket kartları)** → **footer (sticky alt bant)**.
- Sohbet gibi uygulama-tipi ekranlarda hiyerarşi değişir: **sidebar (sabit)** → **mesaj akışı (scroll)** → **input bar (sabit, pill-shaped)**.
- Tipografi üç rol üstleniyor: display (başlık kimliği), body (okunabilirlik), mono (veri/durum/timestamp hissi) — bu üçlü ayrım temanın omurgası.

---

## 2. Teknik Renk Paleti

### Marka / Vurgu Renkleri (tema-bağımsız, sabit)

| Token | HEX | RGB | Kullanım |
|---|---|---|---|
| --brass | #c68a3d | rgb(198,138,61) | Ana marka rengi — butonlar, aktif durumlar, linkler, eyebrow etiketleri |
| --brass-hi | #e7ab5f | rgb(231,171,95) | Brass'ın açık/vurgu varyantı (hover parlaklığı, gradient uçları) |
| --seal | #a13f34 | rgb(161,63,52) | İkincil vurgu — uyarı, çıkış/logout hover, tehlike aksiyonları |
| --seal-hi | #c65648 | rgb(198,86,72) | Seal'in açık varyantı |
| --ok | #6f9c76 | rgb(111,156,118) | Başarı / çevrimiçi durumu (status dot, success feedback) |

> Not: Bu 5 renk **tema değişmeden sabit kalır** — sadece arka plan/yüzey/metin renkleri dark↔light arasında değişir. Bu, markanın her iki modda da tutarlı kalmasını sağlıyor.

### Arka Plan ve Yüzey Renkleri (tema-bağımlı)

| Token | Dark | Light | Kullanım |
|---|---|---|---|
| --bg | #0f131a | #f3efe4 | Sayfa zemini |
| --bg-2 | #0b0e13 | #eae4d3 | Zeminin daha koyu/derin varyantı (gradient, ikincil alan) |
| --surface | #171d26 | #fffdf8 | Kart, ticket, sidebar, input-bar zemini |
| --surface-2 | #1e2530 | #f7f2e6 | Kart içi ikincil yüzey (input alanları, hover zemini) |

### Metin Renkleri

| Token | Dark | Light | Kullanım |
|---|---|---|---|
| --text | #efe8d6 | #181410 | Birincil metin, başlıklar |
| --text-dim | #9c9686 | #6f6a5b | İkincil/pasif metin, meta bilgiler, placeholder |

### Çizgi / Kenarlık Renkleri

| Token | Dark | Light | Kullanım |
|---|---|---|---|
| --line | rgba(239,232,214,0.12) | rgba(24,20,16,0.12) | Standart ayraç, kart kenarlığı |
| --line-strong | rgba(239,232,214,0.22) | rgba(24,20,16,0.22) | Vurgulu kenarlık (input, buton outline) |

### Etkileşim Durumları (Hover / Active / Focus / Disabled)

| Durum | Kural |
|---|---|
| **Hover (birincil buton)** | filter: brightness(1.08) — rengi değiştirmeden parlaklık artırımı |
| **Hover (ghost/ikincil buton)** | background: var(--surface-2) |
| **Active (tıklama anı)** | transform: scale(.97) — tüm .btn sınıfında ortak |
| **Focus (input)** | border-color: var(--brass) — nötr kenarlıktan marka rengine geçiş |
| **Focus-within (input-bar)** | box-shadow: 0 0 0 2px color-mix(in srgb, var(--brass) 45%, transparent) — halka efekti |
| **Aktif liste öğesi** (sidebar user-item) | background: var(--brass) + içerik rengi #1a1206'ya döner (kontrast garantisi) |
| **Disabled** | Belirgin bir disabled stili tanımlı değil — eklenecekse opacity:.5; pointer-events:none; önerilir |

### Gölge (Shadow) Tokenları

| Token | Dark | Light |
|---|---|---|
| --shadow | 0 18px 40px -18px rgba(0,0,0,0.65) | 0 18px 40px -18px rgba(24,20,16,0.25) |

---

## 3. Tipografi ve Yazı Tipi Sistemi

### Font Aileleri (3 rol)

| Rol | Token | Font | Kaynak | Kullanım |
|---|---|---|---|---|
| **Display** | --font-display | 'Fraunces', ui-serif, Georgia, serif | Google Fonts (opsz eksenli, 400–700) | H1–H3, marka wordmark, büyük başlıklar |
| **Body** | --font-body | 'Public Sans', ui-sans-serif, system-ui, sans-serif | Google Fonts (400–800) | Paragraf, buton, form, nav metni |
| **Mono** | --font-mono | 'JetBrains Mono', ui-monospace, monospace | Google Fonts (400–600) | Eyebrow etiketleri, kullanıcı adları, durum metinleri, timestamp/meta veri |

Yükleme: tek @import ile üçü birden çekiliyor:
```css
@import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Public+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap');
```

### Font Ağırlıkları

| Ağırlık | Kullanıldığı yer |
|---|---|
| 400 (regular) | Gövde metni, açıklamalar |
| 500 (medium) | Nav linkleri (aktif olmayan) |
| 600 (semibold) | Başlıklar (h1–h3), kullanıcı adı, marka wordmark |
| 700 (bold) | Butonlar, eyebrow, footer linkleri |
| 800/900 (black) — sadece body ailesinde mevcut | Kullanılmıyor ama Public Sans paletinde hazır (gerekirse büyük istatistik rakamları için) |

### Metin Hiyerarşisi

| Eleman | font-size | font-weight | letter-spacing | Notlar |
|---|---|---|---|---|
| Marka H1 (gate sayfası) | clamp(38px, 9vw, 64px) | 600 | normal | Fraunces, akışkan (fluid) boyutlandırma |
| Sayfa H1 (bakım kartı) | clamp(28px, 6vw, 38px) | 600 | -0.01em | Fraunces |
| Chat strip başlığı (h-benzeri) | 21px | 600 | normal | Fraunces |
| Gövde metni | 14–15px | 400 | normal | Public Sans, line-height: 1.55–1.7 |
| Eyebrow (üst etiket) | 11px | 600 | 0.14em | JetBrains Mono, text-transform: uppercase, önünde 14px'lik yatay çizgi dekorasyonu |
| Meta / durum metni | 10–10.5px | 400–600 | 0.06–0.1em | JetBrains Mono, uppercase |
| Buton metni | 13px | 700 | normal | Public Sans |

**Satır yüksekliği kuralı:** Başlıklarda sıkı (line-height: 1.08), gövde metninde geniş (1.55–1.7) — serif başlık/sans gövde kontrastını güçlendiriyor.

---

## 4. Bileşen Mimari Kuralları

### Kenarlık ve Köşeler (border-radius)

| Token | Değer | Kullanım |
|---|---|---|
| --radius | 16px | Kartlar, ticket, modal, mesaj input-bar dış çerçevesi |
| --radius-sm | 10px | Input alanları, dropdown menü öğeleri, hamburger buton |
| *(tanımsız, sabit değer)* | 999px (pill) | Butonlar, nav linkleri, badge/dot, input-bar (chat) |
| *(tanımsız, sabit değer)* | 50% | Avatar, preloader logo çemberi, status dot, mühür ikon dairesi |
| Mesaj balonu (me/them) | 14px, konuşma yönüne göre bir köşe 4px'e düşer | WhatsApp-vari "kuyruk" hissi |

### Gölgelendirme ve Derinlik (z-index mantığı)

| Katman | z-index | Bileşen |
|---|---|---|
| İçerik akışı | auto (0) | Sayfa gövdesi, kartlar |
| Sticky nav | 50 | .dispatch-nav |
| Mobil sidebar overlay | 999 | .overlay |
| Toast | 999 | .toast |
| Sidebar (mobilde fixed) | 1000 | .sidebar |
| Modal | 80 | .modal |
| Preloader | 9999 | #preloader (her zaman en üstte) |

Gölge her zaman tek token: var(--shadow) — bileşen bazlı farklı gölge tanımlanmıyor, bu tutarlılığı garanti ediyor.

### Boşluklandırma (Spacing) Sistemi

Sabit bir spacing-scale değişken seti **yok** — değerler context'e göre serbest ama tekrar eden bir ölçek izliyor:

| Ölçek | Değerler | Kullanım |
|---|---|---|
| XS | 4–8px | İkon-metin arası, badge içi |
| S | 10–14px | Buton iç padding, form alanları arası gap |
| M | 16–20px | Kart iç padding (küçük), sidebar item padding |
| L | 26–28px | Ticket/modal iç padding, mesaj alanı padding |
| XL | 40–48px | Sayfa üst/alt boşluk, bakım kartı padding |

**Layout mantığı:**
- Genel sayfalar: .container { max-width: 1120px; margin: 0 auto; padding: 0 20px; } — merkezi, tek sütun.
- Sohbet uygulaması: iki panelli yatay Flexbox (sidebar sabit 290px + chat-col: flex:1), üç bölgeli dikey Flexbox (chat-strip sabit → messages: flex:1, overflow-y:auto → input-bar sabit).
- **Kritik kural:** Scroll olması gereken flex çocuklarına her zaman min-height:0 verilir; sabit kalması gerekenlere flex-shrink:0. Bu olmadan flex konteynerler taşar.
- Sticky footer: body{display:flex;flex-direction:column;min-height:100dvh} + içerik flex:1 0 auto + footer margin-top:auto.

### Responsive Kırılım

Tek breakpoint: 768px. Altında: sidebar position:fixed + transform:translateX(-100%)'den translateX(0)'a geçiş (cubic-bezier(0.16,1,0.3,1), 400ms), nav linkleri hamburger menüye toplanır (900px kırılımında nav için).

---

## 5. Uygulanabilir Kod Çıktısı

### 5.1 — CSS Custom Properties (:root)

```css
@import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Public+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap');

:root{
  /* Marka / vurgu — tema bağımsız */
  --brass:#c68a3d;
  --brass-hi:#e7ab5f;
  --seal:#a13f34;
  --seal-hi:#c65648;
  --ok:#6f9c76;

  /* Radius */
  --radius:16px;
  --radius-sm:10px;

  /* Tipografi */
  --font-display:'Fraunces', ui-serif, Georgia, serif;
  --font-body:'Public Sans', ui-sans-serif, system-ui, sans-serif;
  --font-mono:'JetBrains Mono', ui-monospace, monospace;
}

html.dark{
  --bg:#0f131a;
  --bg-2:#0b0e13;
  --surface:#171d26;
  --surface-2:#1e2530;
  --text:#efe8d6;
  --text-dim:#9c9686;
  --line:rgba(239,232,214,0.12);
  --line-strong:rgba(239,232,214,0.22);
  --shadow:0 18px 40px -18px rgba(0,0,0,0.65);
}

html.light{
  --bg:#f3efe4;
  --bg-2:#eae4d3;
  --surface:#fffdf8;
  --surface-2:#f7f2e6;
  --text:#181410;
  --text-dim:#6f6a5b;
  --line:rgba(24,20,16,0.12);
  --line-strong:rgba(24,20,16,0.22);
  --shadow:0 18px 40px -18px rgba(24,20,16,0.25);
}
```

### 5.2 — Tailwind CSS Config Karşılığı

> Not: Orijinal sohbet/ticket sayfaları saf CSS değişkeni kullanıyor; bakım sayfası ise Tailwind CDN + tailwind.config kullanıyordu. Aşağıdaki config, Dispatch paletini Tailwind projelerine taşımak isteyenler için hazırlanmıştır.

```js
tailwind.config = {
  darkMode: "class",
  theme: {
    extend: {
      colors: {
        brass: { DEFAULT: "#c68a3d", hi: "#e7ab5f" },
        seal:  { DEFAULT: "#a13f34", hi: "#c65648" },
        ok: "#6f9c76",
        bg: { light: "#f3efe4", dark: "#0f131a" },
        "bg-2": { light: "#eae4d3", dark: "#0b0e13" },
        surface: { light: "#fffdf8", dark: "#171d26" },
        "surface-2": { light: "#f7f2e6", dark: "#1e2530" },
        text: { light: "#181410", dark: "#efe8d6" },
        "text-dim": { light: "#6f6a5b", dark: "#9c9686" },
      },
      fontFamily: {
        display: ["Fraunces", "ui-serif", "Georgia", "serif"],
        body: ["Public Sans", "ui-sans-serif", "system-ui", "sans-serif"],
        mono: ["JetBrains Mono", "ui-monospace", "monospace"],
      },
      borderRadius: {
        DEFAULT: "10px",   // --radius-sm
        lg: "16px",        // --radius
        full: "9999px",
      },
      boxShadow: {
        dispatch: "0 18px 40px -18px rgba(0,0,0,0.65)",
        "dispatch-light": "0 18px 40px -18px rgba(24,20,16,0.25)",
      },
    },
  },
};
```

### 5.3 — Temel Bileşen İskeletleri (referans)

```css
/* Ticket kart — sistemin imza bileşeni */
.ticket{
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
}

/* Eyebrow etiket */
.eyebrow{
  display:inline-flex; align-items:center; gap:8px;
  font-family:var(--font-mono); font-size:11px; letter-spacing:.14em;
  text-transform:uppercase; color:var(--brass); font-weight:600;
}
.eyebrow::before{ content:''; width:14px; height:1px; background:var(--brass); }

/* Birincil buton */
.btn-brass{
  font-family:var(--font-body); font-weight:700; font-size:13px;
  background:var(--brass); color:#1a1206;
  border-radius:999px; padding:10px 18px; border:none; cursor:pointer;
  transition:transform .12s ease, filter .15s ease;
}
.btn-brass:hover{ filter:brightness(1.08); }
.btn-brass:active{ transform:scale(.97); }

/* Input */
.input{
  font-family:var(--font-body); font-size:15px; color:var(--text);
  background:var(--surface-2); border:1px solid var(--line-strong);
  border-radius:var(--radius-sm); padding:12px 14px; outline:none;
  transition:border-color .15s ease;
}
.input:focus{ border-color:var(--brass); }
```

---

## Hızlı Referans — Kopyala/Yapıştır Kontrol Listesi

Bu temayı başka bir sayfaya uygularken sırasıyla:

1. Google Fonts @import'unu (Fraunces + Public Sans + JetBrains Mono) ekle.
2. :root + html.dark + html.light blok(lar)ını CSS'e ekle.
3. <html> etiketine class="light" veya class="dark" ver (JS ile prefers-color-scheme + localStorage senkronu kur).
4. Ana içerik kartlarını .ticket sınıfıyla sar.
5. Üst etiketlerde .eyebrow, meta/durum metinlerinde var(--font-mono) + uppercase + letter-spacing kullan.
6. Butonlarda pill (999px) radius + scale(.97) active state'i uygula.
7. Sayfa iskeletini body{display:flex;flex-direction:column;min-height:100dvh} yap, footer'ı margin-top:auto ile sabitle.
8. Scroll edilecek flex çocuklarına min-height:0, sabit şeritlere flex-shrink:0 eklemeyi unutma.