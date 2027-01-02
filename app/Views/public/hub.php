<?php
use App\Core\Config;
use App\Core\QrCode;
use App\Core\Security;

$businessName = trim((string) ($card['business_name'] ?: Config::appName()));
$address = trim((string) ($card['business_address'] ?? ''));
$bio = trim((string) ($card['hub_bio'] ?? ''));
$wifiSsid = trim((string) ($card['wifi_ssid'] ?? ''));
$wifiPass = trim((string) ($card['wifi_password'] ?? ''));
$logoUrl = !empty($card['hub_logo_url']) ? Security::validateHubUrl((string) $card['hub_logo_url']) : null;

$iconSvg = static function (string $type): string {
    switch ($type) {
        case 'menu':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><line x1="9" y1="7" x2="16" y2="7"/><line x1="9" y1="11" x2="14" y2="11"/></svg>';
        case 'instagram':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="0.9" fill="currentColor" stroke="none"/></svg>';
        case 'tiktok':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/></svg>';
        case 'website':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';
        case 'maps':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
        case 'google_review':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
    }
};

$starSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2l2.9 6.26 6.86.72-5.12 4.65 1.44 6.75L12 17.16 5.92 20.58l1.44-6.75L2.24 9.18l6.86-.72L12 2.2z"/></svg>';
$googleGSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.27 14.29a7.18 7.18 0 0 1 0-4.58V6.62H1.29a12 12 0 0 0 0 10.76l3.98-3.09z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/></svg>';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($businessName) ?> — Ulasan Google</title>
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= e(url('/public/assets/img/favicon-16x16.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(Config::asset('/public/assets/css/hub.css')) ?>">
</head>
<body>
<main class="hub-shell">
    <div class="hub-stack">

        <!-- 1. Hero Store Card (Universal — logo hanya tampil bila diisi) -->
        <section class="hero-card">
            <svg class="hero-arcs" viewBox="0 0 200 200" fill="none" aria-hidden="true">
                <circle cx="120" cy="100" r="88" stroke="rgba(191,240,117,0.12)" stroke-width="1"/>
                <circle cx="120" cy="100" r="64" stroke="rgba(191,240,117,0.16)" stroke-width="1"/>
                <circle cx="120" cy="100" r="40" stroke="rgba(191,240,117,0.22)" stroke-width="1"/>
                <circle cx="120" cy="100" r="14" fill="rgba(191,240,117,0.12)"/>
            </svg>

            <div class="hero-inner">
                <div class="hero-top">
                    <span class="hero-pill">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1" fill="currentColor"/></svg>
                        <span>Kartu Ulasan</span>
                    </span>

                    <?php if ($logoUrl !== null): ?>
                        <div class="hero-logo">
                            <img src="<?= e($logoUrl) ?>" alt="<?= e($businessName) ?>">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="hero-body">
                    <div class="hero-copy">
                        <h1 class="hero-title"><?= e($businessName) ?><span class="hero-dot">.</span></h1>

                        <?php if ($address !== '' || $bio !== ''): ?>
                            <div class="hero-meta">
                                <?php if ($address !== ''): ?>
                                    <div class="hero-meta-row">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                        <span><?= e($address) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($bio !== ''): ?>
                                    <div class="hero-meta-row">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                        <span><?= e($bio) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="hero-mascot" aria-hidden="true">
                        <img src="<?= e(Config::asset('/public/assets/img/desadroid-mascot.png')) ?>" alt="" width="96" height="109" loading="eager">
                    </div>
                </div>
            </div>
        </section>

        <!-- 2. Primary Google Review CTA (Tanpa review gating, teks universal) -->
        <section class="mod-card">
            <div class="review-head">
                <span class="review-pill">Ulasan Google</span>
                <div class="review-stars" aria-hidden="true">
                    <?= $starSvg . $starSvg . $starSvg . $starSvg . $starSvg ?>
                </div>
            </div>

            <h2 class="review-title">Bagaimana pengalaman Anda?</h2>
            <p class="review-desc">Ceritakan pengalaman Anda. Ulasan jujur Anda membantu kami menjadi lebih baik.</p>

            <a class="review-cta" href="<?= e($reviewUrl) ?>" rel="noopener noreferrer">
                <span class="g-badge"><?= $googleGSvg ?></span>
                <span class="review-cta-label">Tulis Ulasan di Google</span>
                <svg class="review-cta-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
            </a>
        </section>

        <!-- 3. WiFi Tamu (Dinamis: hanya tampil jika Nama WiFi diisi) -->
        <?php if ($wifiSsid !== ''):
            $wifiQrSvg = QrCode::svg(QrCode::wifiPayload($wifiSsid, $wifiPass), 220, 3, '#13342a', '#ffffff');
        ?>
            <section class="mod-card wifi-card">
                <div class="wifi-row">
                    <div class="wifi-left">
                        <span class="wifi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1" fill="currentColor"/></svg>
                        </span>
                        <div class="wifi-meta">
                            <div class="wifi-kicker">Wi-Fi Tamu</div>
                            <div class="wifi-ssid"><?= e($wifiSsid) ?></div>
                            <?php if ($wifiPass !== ''): ?>
                                <div class="wifi-pass" id="wifiPassVal"><?= e($wifiPass) ?></div>
                            <?php else: ?>
                                <div class="wifi-pass">Tanpa password</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="wifi-actions">
                    <button type="button" class="copy-btn qr-wifi-btn" id="openWifiQrBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3z"/><path d="M18 18h3v3h-3z"/><path d="M21 14h-1"/><path d="M14 21v-1"/></svg>
                        <span>Scan QR Wi-Fi</span>
                    </button>
                    <?php if ($wifiPass !== ''): ?>
                        <button type="button" class="copy-btn" id="copyWifiBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span>Salin</span>
                        </button>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Modal QR Wi-Fi Auto-Connect -->
            <div class="wifi-modal" id="wifiQrModal" role="dialog" aria-modal="true" aria-labelledby="wifiModalTitle">
                <div class="wifi-modal-card">
                    <h3 class="wifi-modal-title" id="wifiModalTitle">Hubungkan Wi-Fi Otomatis</h3>
                    <p class="wifi-modal-sub">Arahkan kamera HP lain ke QR ini untuk langsung terhubung tanpa ketik password.</p>
                    <div class="wifi-qr-frame"><?= $wifiQrSvg ?></div>
                    <div class="wifi-modal-ssid"><?= e($wifiSsid) ?></div>
                    <div class="wifi-modal-pass"><?= $wifiPass !== '' ? e($wifiPass) : 'Terbuka (tanpa password)' ?></div>
                    <button type="button" class="wifi-modal-close" id="closeWifiQrBtn">Tutup</button>
                </div>
            </div>
        <?php endif; ?>

        <!-- 4. Tautan Tambahan (Dinamis: hanya tampil jika minimal ada 1 link aktif) -->
        <?php if (!empty($links)): ?>
            <section class="mod-card links-card">
                <h2 class="links-title">Tautan lainnya</h2>
                <nav class="links-list" aria-label="Tautan Bisnis">
                    <?php foreach ($links as $lnk): ?>
                        <a class="link-row" href="<?= e(url('/r/' . $code . '/link/' . (int) $lnk['id'])) ?>" rel="noopener noreferrer">
                            <span class="link-icon" aria-hidden="true"><?= $iconSvg((string) $lnk['type']) ?></span>
                            <span class="link-label"><?= e((string) $lnk['label']) ?></span>
                            <svg class="link-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </section>
        <?php endif; ?>

        <!-- 5. Footer: Powered by Desadroid -->
        <footer class="hub-footer">
            <span class="hub-powered">
                <span class="hub-powered-mark" aria-hidden="true">D</span>
                <span>Powered by <strong>Desadroid</strong></span>
            </span>
            <span class="hub-code-chip"><?= e($code) ?></span>
        </footer>

    </div>
</main>

<?php if ($wifiSsid !== ''): ?>
<script>
(function () {
  // Modal QR Wi-Fi Auto-Connect
  var modal = document.getElementById('wifiQrModal');
  var openBtn = document.getElementById('openWifiQrBtn');
  var closeBtn = document.getElementById('closeWifiQrBtn');
  function setModal(open) {
    if (!modal) return;
    modal.classList.toggle('open', open);
    document.body.style.overflow = open ? 'hidden' : '';
  }
  if (openBtn) openBtn.addEventListener('click', function () { setModal(true); });
  if (closeBtn) closeBtn.addEventListener('click', function () { setModal(false); });
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) setModal(false);
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setModal(false);
  });

  // Salin password Wi-Fi
  var btn = document.getElementById('copyWifiBtn');
  var val = document.getElementById('wifiPassVal');
  if (!btn || !val) return;
  var copyHtml = btn.innerHTML;
  var doneHtml = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg><span>Disalin</span>';

  function finish() {
    btn.innerHTML = doneHtml;
    setTimeout(function () { btn.innerHTML = copyHtml; }, 1600);
  }
  btn.addEventListener('click', function () {
    var text = val.textContent || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(finish).catch(function () {
        var ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        finish();
      });
    } else {
      var ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
      finish();
    }
  });
})();
</script>
<?php endif; ?>
</body>
</html>
