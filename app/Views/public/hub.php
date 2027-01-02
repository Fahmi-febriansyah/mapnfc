<?php
use App\Core\Config;
use App\Core\Package;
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

// Deteksi kanal kritik/saran pemilik (WhatsApp & Email) tanpa butuh migrasi DB.
$ownerWaNum = '';
$rawOwnerWa = trim((string) ($card['owner_wa'] ?? ''));
if ($rawOwnerWa !== '') {
    $normWa = Security::normalizeWa($rawOwnerWa);
    if (preg_match('/^[0-9]{9,15}$/', $normWa)) {
        $ownerWaNum = $normWa;
    }
}
if ($ownerWaNum === '' && !empty($links)) {
    foreach ($links as $lnk) {
        if (($lnk['type'] ?? '') !== 'whatsapp') {
            continue;
        }
        $lnkUrl = trim((string) ($lnk['url'] ?? ''));
        $parts = @parse_url($lnkUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $query = (string) ($parts['query'] ?? '');
        $candidate = '';
        if ($host === 'wa.me' || $host === 'www.wa.me') {
            $candidate = preg_replace('/[^0-9]/', '', $path) ?? '';
        } elseif ($host === 'api.whatsapp.com' || $host === 'web.whatsapp.com') {
            parse_str($query, $qs);
            $candidate = preg_replace('/[^0-9]/', '', (string) ($qs['phone'] ?? '')) ?? '';
        }
        if ($candidate !== '' && preg_match('/^[0-9]{9,15}$/', $candidate)) {
            $ownerWaNum = $candidate;
            break;
        }
    }
}

$ownerEmail = '';
$rawOwnerEmail = trim((string) ($card['owner_email'] ?? ''));
if ($rawOwnerEmail !== '' && filter_var($rawOwnerEmail, FILTER_VALIDATE_EMAIL)) {
    $ownerEmail = $rawOwnerEmail;
}

// Form masukan tersimpan ke DB & upload foto khusus Paket 3 (Pro / Full Service)
$isProFeedback = Package::allowsManage((string) ($card['plan'] ?? 'basic'));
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

        <!-- 2. Ulasan Google: Pro = 5 Bintang Interaktif + Masukan; Medium = Tombol Langsung Google Review -->
        <?php if ($isProFeedback): ?>
        <section class="mod-card review-card" id="reviewCard">
            <div class="review-head">
                <span class="review-pill">Ulasan Google</span>
                <span class="review-hint" id="ratingLabel">Ketuk bintang</span>
            </div>

            <h2 class="review-title">Bagaimana pengalaman Anda?</h2>
            <p class="review-desc">Pilih jumlah bintang sesuai pengalaman Anda hari ini.</p>

            <!-- Tombol 1–5 bintang interaktif (khusus Pro) -->
            <div class="star-picker" role="group" aria-label="Pilih rating bintang 1 sampai 5">
                <?php for ($s = 1; $s <= 5; $s++): ?>
                    <button
                        type="button"
                        class="star-btn"
                        data-rating="<?= $s ?>"
                        aria-label="<?= $s ?> bintang"
                        aria-pressed="false"
                    >
                        <?= $starSvg ?>
                    </button>
                <?php endfor; ?>
            </div>

            <!-- Panel hasil bintang 4–5 (langsung arahkan ke Google Review) -->
            <div class="rating-panel rating-panel-high" id="panelHigh" hidden>
                <p class="rating-msg" id="highMsg">Terima kasih! Membuka halaman ulasan Google...</p>
                <a class="review-cta" id="highReviewLink" href="<?= e($reviewUrl) ?>" rel="noopener noreferrer">
                    <span class="g-badge"><?= $googleGSvg ?></span>
                    <span class="review-cta-label">Tulis Ulasan di Google</span>
                    <svg class="review-cta-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                </a>
                <button type="button" class="rating-cancel-btn" id="cancelRedirectBtn">Batal, ganti bintang</button>
            </div>

            <!-- Panel hasil bintang 1–3 (khusus Pro: form DB + foto + WA/Email + tetap ada Google Review) -->
            <div class="rating-panel rating-panel-low" id="panelLow" hidden>
                <div class="feedback-head">
                    <strong class="feedback-title">Maaf belum sesuai harapan Anda.</strong>
                    <p class="feedback-sub">Sampaikan masukan langsung ke pemilik agar segera kami perbaiki — atau tetap tulis ulasan di Google.</p>
                </div>

                <form id="feedbackForm" action="<?= e(url('/r/' . $code . '/feedback')) ?>" method="post" enctype="multipart/form-data" novalidate>
                    <!-- Honeypot anti-bot -->
                    <input type="text" name="website_hp" id="feedbackHp" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;width:0;" aria-hidden="true">

                    <div class="feedback-row">
                        <label class="sr-only" for="feedbackName">Nama Anda (opsional)</label>
                        <input type="text" id="feedbackName" class="feedback-input" maxlength="80" placeholder="Nama Anda (opsional)">
                        <label class="sr-only" for="feedbackContact">No. WA atau Email Anda (opsional)</label>
                        <input type="text" id="feedbackContact" class="feedback-input" maxlength="120" placeholder="No. WA / Email (opsional)">
                    </div>

                    <label class="sr-only" for="feedbackText">Kritik atau saran Anda</label>
                    <textarea
                        id="feedbackText"
                        class="feedback-textarea"
                        rows="3"
                        maxlength="1000"
                        placeholder="Ceritakan apa yang perlu kami perbaiki..."
                        required
                    ></textarea>

                    <div class="upload-box" id="uploadBox">
                        <label class="upload-trigger" for="feedbackFile">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                            <span id="uploadLabel">Tambah foto bukti (opsional · JPG/PNG/WebP maks. 2 MB)</span>
                        </label>
                        <input type="file" id="feedbackFile" name="attachment" accept="image/jpeg,image/png,image/webp" hidden>
                        <div class="upload-preview" id="uploadPreview" hidden>
                            <img id="uploadPreviewImg" src="" alt="Preview foto">
                            <button type="button" class="upload-remove-btn" id="uploadRemoveBtn" aria-label="Hapus foto">&times;</button>
                        </div>
                    </div>

                    <div class="feedback-alert" id="feedbackAlert" hidden></div>

                    <button type="submit" class="feedback-btn feedback-btn-wa" id="feedbackSubmitBtn">
                        <span>Kirim Masukan ke Pemilik</span>
                    </button>
                </form>

                <div class="feedback-success" id="feedbackSuccess" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg>
                    <div id="feedbackSuccessMsg">Terima kasih! Masukan Anda sudah diterima pemilik.</div>
                </div>

                <?php if ($ownerWaNum !== '' || $ownerEmail !== ''): ?>
                    <div class="feedback-quick-row">
                        <?php if ($ownerWaNum !== ''): ?>
                            <a class="feedback-quick-link" id="feedbackWaBtn" href="https://wa.me/<?= e($ownerWaNum) ?>" target="_blank" rel="noopener noreferrer">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                                <span>Chat WA Owner</span>
                            </a>
                        <?php endif; ?>
                        <?php if ($ownerEmail !== ''): ?>
                            <a class="feedback-quick-link" id="feedbackEmailBtn" href="mailto:<?= e($ownerEmail) ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22,6 12,13 2,6"/></svg>
                                <span>Email Owner</span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <a class="review-cta review-cta-outline" href="<?= e($reviewUrl) ?>" rel="noopener noreferrer">
                    <span class="g-badge"><?= $googleGSvg ?></span>
                    <span class="review-cta-label">Tetap tulis ulasan di Google</span>
                    <svg class="review-cta-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                </a>
            </div>

            <!-- Akses langsung Google Review selalu terlihat sebelum memilih bintang -->
            <div class="direct-review-foot" id="directReviewFoot">
                <a class="direct-review-link" href="<?= e($reviewUrl) ?>" rel="noopener noreferrer">
                    <span class="g-mini"><?= $googleGSvg ?></span>
                    <span>Langsung tulis ulasan di Google</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                </a>
            </div>
        </section>
        <?php else: ?>
        <!-- Paket 2 · Medium: langsung tombol Ulasan Google tanpa sistem saran & kritik -->
        <section class="mod-card review-card" id="reviewCard">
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
        <?php endif; ?>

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

<?php if ($isProFeedback || $wifiSsid !== ''): ?>
<script>
(function () {
<?php if ($isProFeedback): ?>
  // Interactive 5-Star Rating (khusus Pro — patuh kebijakan Google: tanpa review gating)
  var reviewUrl = <?= json_encode($reviewUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  var businessName = <?= json_encode($businessName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  var ownerWa = <?= json_encode($ownerWaNum, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  var ownerEmail = <?= json_encode($ownerEmail, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

  var starBtns = Array.prototype.slice.call(document.querySelectorAll('.star-btn'));
  var ratingLabel = document.getElementById('ratingLabel');
  var panelHigh = document.getElementById('panelHigh');
  var panelLow = document.getElementById('panelLow');
  var highMsg = document.getElementById('highMsg');
  var cancelBtn = document.getElementById('cancelRedirectBtn');
  var directFoot = document.getElementById('directReviewFoot');
  var feedbackForm = document.getElementById('feedbackForm');
  var feedbackName = document.getElementById('feedbackName');
  var feedbackContact = document.getElementById('feedbackContact');
  var feedbackText = document.getElementById('feedbackText');
  var feedbackHp = document.getElementById('feedbackHp');
  var feedbackFile = document.getElementById('feedbackFile');
  var uploadLabel = document.getElementById('uploadLabel');
  var uploadPreview = document.getElementById('uploadPreview');
  var uploadPreviewImg = document.getElementById('uploadPreviewImg');
  var uploadRemoveBtn = document.getElementById('uploadRemoveBtn');
  var feedbackSubmitBtn = document.getElementById('feedbackSubmitBtn');
  var feedbackAlert = document.getElementById('feedbackAlert');
  var feedbackSuccess = document.getElementById('feedbackSuccess');
  var feedbackSuccessMsg = document.getElementById('feedbackSuccessMsg');
  var feedbackWaBtn = document.getElementById('feedbackWaBtn');
  var feedbackEmailBtn = document.getElementById('feedbackEmailBtn');
  var feedbackEndpoint = <?= json_encode(url('/r/' . $code . '/feedback'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

  var labels = {
    1: 'Sangat kurang',
    2: 'Kurang puas',
    3: 'Cukup',
    4: 'Puas',
    5: 'Sangat puas'
  };
  var selectedRating = 0;
  var redirectTimer = null;

  function clearRedirect() {
    if (redirectTimer) {
      clearTimeout(redirectTimer);
      redirectTimer = null;
    }
  }

  function paintStars(rating) {
    starBtns.forEach(function (btn) {
      var val = parseInt(btn.getAttribute('data-rating'), 10);
      var on = val <= rating;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-pressed', val === rating ? 'true' : 'false');
    });
  }

  function buildFeedbackMessage() {
    var msg = (feedbackText && feedbackText.value ? feedbackText.value.trim() : '');
    var name = (feedbackName && feedbackName.value ? feedbackName.value.trim() : '');
    var lines = [
      'Halo ' + businessName + ',',
      'Saya ingin menyampaikan masukan (rating ' + selectedRating + '/5 bintang).'
    ];
    if (name) lines.push('Nama: ' + name);
    if (msg) {
      lines.push('');
      lines.push('Masukan:');
      lines.push(msg);
    }
    return lines.join('\n');
  }

  function showFeedbackAlert(msg) {
    if (!feedbackAlert) return;
    feedbackAlert.textContent = msg;
    feedbackAlert.hidden = false;
  }

  function syncFeedbackLinks() {
    if (selectedRating < 1 || selectedRating > 3) return;
    var body = buildFeedbackMessage();
    if (feedbackWaBtn && ownerWa) {
      feedbackWaBtn.href = 'https://wa.me/' + ownerWa + '?text=' + encodeURIComponent(body);
    }
    if (feedbackEmailBtn && ownerEmail) {
      var subject = 'Masukan Pelanggan — ' + businessName + ' (' + selectedRating + '/5)';
      feedbackEmailBtn.href = 'mailto:' + ownerEmail + '?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body);
    }
  }

  if (feedbackText) feedbackText.addEventListener('input', syncFeedbackLinks);
  if (feedbackName) feedbackName.addEventListener('input', syncFeedbackLinks);

  var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  function clearUpload() {
    if (feedbackFile) feedbackFile.value = '';
    if (uploadPreviewImg) uploadPreviewImg.src = '';
    if (uploadPreview) uploadPreview.hidden = true;
    if (uploadLabel) uploadLabel.textContent = 'Tambah foto bukti (opsional · JPG/PNG/WebP maks. 2 MB)';
  }
  if (feedbackFile) {
    feedbackFile.addEventListener('change', function () {
      if (feedbackAlert) feedbackAlert.hidden = true;
      var f = feedbackFile.files && feedbackFile.files[0];
      if (!f) { clearUpload(); return; }
      if (allowedTypes.indexOf(f.type) === -1) {
        clearUpload();
        showFeedbackAlert('Format foto hanya mendukung JPG, PNG, atau WebP.');
        return;
      }
      if (f.size > 2097152) {
        clearUpload();
        showFeedbackAlert('Ukuran foto terlalu besar. Maksimal 2 MB.');
        return;
      }
      if (uploadLabel) uploadLabel.textContent = f.name;
      if (uploadPreview && uploadPreviewImg && window.FileReader) {
        var reader = new FileReader();
        reader.onload = function (ev) {
          uploadPreviewImg.src = ev.target && ev.target.result ? String(ev.target.result) : '';
          uploadPreview.hidden = false;
        };
        reader.readAsDataURL(f);
      }
    });
  }
  if (uploadRemoveBtn) {
    uploadRemoveBtn.addEventListener('click', clearUpload);
  }

  if (feedbackForm) {
    feedbackForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (feedbackAlert) feedbackAlert.hidden = true;
      if (selectedRating < 1 || selectedRating > 3) {
        showFeedbackAlert('Pilih bintang 1 sampai 3 terlebih dahulu.');
        return;
      }
      var msgVal = feedbackText ? feedbackText.value.trim() : '';
      if (msgVal.length < 5) {
        showFeedbackAlert('Tuliskan masukan minimal 5 karakter ya.');
        if (feedbackText) feedbackText.focus();
        return;
      }

      var origText = feedbackSubmitBtn ? feedbackSubmitBtn.innerHTML : '';
      if (feedbackSubmitBtn) {
        feedbackSubmitBtn.disabled = true;
        feedbackSubmitBtn.textContent = 'Mengirim...';
      }

      var fd = new FormData();
      fd.append('rating', String(selectedRating));
      fd.append('customer_name', feedbackName ? feedbackName.value.trim() : '');
      fd.append('customer_contact', feedbackContact ? feedbackContact.value.trim() : '');
      fd.append('message', msgVal);
      fd.append('website_hp', feedbackHp ? feedbackHp.value : '');
      if (feedbackFile && feedbackFile.files && feedbackFile.files[0]) {
        fd.append('attachment', feedbackFile.files[0]);
      }

      fetch(feedbackEndpoint, {
        method: 'POST',
        headers: {
          'Accept': 'application/json'
        },
        body: fd
      })
      .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
      .then(function (r) {
        if (r.ok && r.data && r.data.ok) {
          feedbackForm.hidden = true;
          clearUpload();
          if (feedbackSuccess) feedbackSuccess.hidden = false;
          if (feedbackSuccessMsg && r.data.message) feedbackSuccessMsg.textContent = r.data.message;
        } else {
          showFeedbackAlert((r.data && r.data.message) ? r.data.message : 'Masukan belum terkirim. Silakan coba lagi.');
          if (feedbackSubmitBtn) {
            feedbackSubmitBtn.disabled = false;
            feedbackSubmitBtn.innerHTML = origText;
          }
        }
      })
      .catch(function () {
        showFeedbackAlert('Koneksi bermasalah. Coba kirim ulang atau pakai tombol WA/Email di bawah.');
        if (feedbackSubmitBtn) {
          feedbackSubmitBtn.disabled = false;
          feedbackSubmitBtn.innerHTML = origText;
        }
      });
    });
  }

  starBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var rating = parseInt(btn.getAttribute('data-rating'), 10);
      selectedRating = rating;
      clearRedirect();
      paintStars(rating);

      if (ratingLabel) {
        ratingLabel.textContent = rating + '/5 · ' + (labels[rating] || '');
        ratingLabel.classList.add('selected');
      }
      if (directFoot) {
        directFoot.hidden = true;
      }

      if (rating >= 4) {
        if (panelLow) panelLow.hidden = true;
        if (panelHigh) panelHigh.hidden = false;
        if (highMsg) {
          highMsg.textContent = (rating === 5 ? 'Luar biasa! ' : 'Terima kasih! ') + 'Membuka ulasan Google...';
        }
        if (cancelBtn) cancelBtn.hidden = false;
        redirectTimer = setTimeout(function () {
          window.location.href = reviewUrl;
        }, 700);
      } else {
        if (panelHigh) panelHigh.hidden = true;
        if (panelLow) panelLow.hidden = false;
        syncFeedbackLinks();
      }
    });
  });

  if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
      clearRedirect();
      selectedRating = 0;
      paintStars(0);
      if (panelHigh) panelHigh.hidden = true;
      if (directFoot) directFoot.hidden = false;
      if (ratingLabel) {
        ratingLabel.textContent = 'Ketuk bintang';
        ratingLabel.classList.remove('selected');
      }
    });
  }
<?php endif; ?>

  // Modal QR Wi-Fi Auto-Connect & Salin Password (bila card punya Wi-Fi)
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

  var btn = document.getElementById('copyWifiBtn');
  var val = document.getElementById('wifiPassVal');
  if (btn && val) {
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
  }
})();
</script>
<?php endif; ?>
</body>
</html>
