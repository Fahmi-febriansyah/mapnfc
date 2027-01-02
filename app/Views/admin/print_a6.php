<?php
use App\Core\Config;
use App\Core\Package;
use App\Core\QrCode;

$cardId = (int) $card['id'];
$code = (string) $card['code'];
$ctype = (string) ($card['card_type'] ?? 'nfc_qr');
$cardMode = (string) ($card['mode'] ?? 'direct');
$storeName = trim((string) ($card['business_name'] ?? ''));
$address = trim((string) ($card['business_address'] ?? ''));
$bio = trim((string) ($card['hub_bio'] ?? ''));
$wifiSsid = trim((string) ($card['wifi_ssid'] ?? ''));
$wifiPass = trim((string) ($card['wifi_password'] ?? ''));
$activeLinks = is_array($activeLinks ?? null) ? $activeLinks : [];
$hasOwnerAccess = !empty($hasOwnerAccess);

// Deteksi otomatis paket dari kolom plan DB (Single Source of Truth):
//  1 = Basic (Direct ke Google Review)
//  2 = Medium (Mini Hub jual lepas, tanpa /manage)
//  3 = Pro (Full Service — Mini Hub + Portal /manage + Masukan DB)
$autoPkg = Package::number((string) ($card['plan'] ?? 'basic'));
$pkg = (int) ($_GET['pkg'] ?? $autoPkg);
if (!in_array($pkg, [1, 2, 3], true)) {
    $pkg = $autoPkg;
}

// Gaya default: Paket 1 → Google 4-Warna (sesuai referensi gambar); Paket 2/3 → Forest Desadroid (bisa diganti di toolbar)
$defaultStyle = ($pkg === 1) ? 'google' : 'forest';
$style = in_array((string) ($_GET['style'] ?? $defaultStyle), ['google', 'forest', 'paper', 'charcoal'], true)
    ? (string) ($_GET['style'] ?? $defaultStyle)
    : $defaultStyle;

$showStore = (($_GET['store'] ?? ($pkg === 1 ? '0' : '1')) === '1') && $storeName !== '';
$showMeta = (($_GET['meta'] ?? ($pkg === 3 ? '1' : '0')) === '1') && ($address !== '' || $bio !== '');
$showSafe = (($_GET['guide'] ?? '0') === '1');
$layout = ((string) ($_GET['layout'] ?? 'a6') === 'a4') ? 'a4' : 'a6';
$showCut = ($layout === 'a4') && (($_GET['cut'] ?? '1') === '1');

// Fitur nyata yang benar-benar ada (Paket 1 selalu bersih tanpa Wi-Fi & tanpa daftar link!)
$canShowWifi = ($pkg >= 2) && ($wifiSsid !== '');
$showWifi = $canShowWifi && (($_GET['wifi'] ?? '1') === '1');

$canShowLinks = ($pkg >= 2) && !empty($activeLinks);
$showLinks = $canShowLinks && (($_GET['links'] ?? '1') === '1');

// Ringkasan tautan dinamis (TIDAK menumpuk semua tombol — pas untuk 1 link maupun banyak link!)
$linkTypeName = static function (string $type): string {
    switch ($type) {
        case 'menu':
            return 'Menu';
        case 'instagram':
            return 'Instagram';
        case 'tiktok':
            return 'TikTok';
        case 'website':
            return 'Website';
        case 'maps':
            return 'Maps';
        default:
            return 'Info';
    }
};

$linkSummaryText = '';
if ($showLinks) {
    $countLinks = count($activeLinks);
    if ($countLinks === 1) {
        // Kalau pemilik hanya punya 1 tautan, tampilkan ringkas nama tautan itu saja (bukan daftar kosong/berlebihan)
        $linkSummaryText = (string) ($activeLinks[0]['label'] ?: $linkTypeName((string) $activeLinks[0]['type']));
    } else {
        $uniqueNames = [];
        foreach ($activeLinks as $lnk) {
            $nm = $linkTypeName((string) ($lnk['type'] ?? 'custom'));
            if (!in_array($nm, $uniqueNames, true)) {
                $uniqueNames[] = $nm;
            }
            if (count($uniqueNames) >= 3) {
                break;
            }
        }
        $linkSummaryText = implode(' · ', $uniqueNames);
        if ($countLinks > count($uniqueNames)) {
            $linkSummaryText .= ' & lainnya';
        }
    }
}

$hasNfc = ($ctype !== 'qr_only');
$hasQr = ($ctype !== 'nfc_only');
$qrColor = ($style === 'charcoal') ? '#171614' : ($style === 'google' ? '#111827' : '#13342a');
$qrSvg = QrCode::svg(Config::qrUrl($code), 380, 2, $qrColor, '#ffffff');
$wifiQrSvg = $showWifi
    ? QrCode::svg(QrCode::wifiPayload($wifiSsid, $wifiPass), 180, 2, $qrColor, '#ffffff')
    : '';

$isDense = ($pkg === 3 && $showWifi) || ($showWifi && $showLinks && $showMeta);
// Ukuran QR presisi agar tidak pernah menumpuk teks di A6 (105x148mm)
if ($ctype === 'qr_only') {
    $isCrowded = ($pkg === 3) || $showMeta || $showWifi || ($showLinks && $showStore);
    $qrMm = $isCrowded ? ($showWifi ? '23.5mm' : '30mm') : '39mm';
} else {
    $qrMm = $isDense ? '22mm' : ($showWifi ? '24mm' : ($pkg === 1 ? '28.5mm' : '26.5mm'));
}
$tapBoxMm = ($ctype === 'nfc_only') ? '38mm' : ($isDense ? '24mm' : ($showWifi ? '26mm' : '30mm'));
$nfcIconUrl = url('/public/assets/img/nfc-tap-icon.png');

$googleGSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.27 14.29a7.18 7.18 0 0 1 0-4.58V6.62H1.29a12 12 0 0 0 0 10.76l3.98-3.09z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/></svg>';
$starSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2l2.9 6.26 6.86.72-5.12 4.65 1.44 6.75L12 17.16 5.92 20.58l1.44-6.75L2.24 9.18l6.86-.72L12 2.2z"/></svg>';
$tapPhoneSvg = '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . '<rect x="28" y="10" width="24" height="44" rx="5"/>'
    . '<line x1="36" y1="47" x2="44" y2="47"/>'
    . '<circle cx="15" cy="32" r="10"/>'
    . '<path d="M12 27.5a6.5 6.5 0 0 1 0 9"/>'
    . '<path d="M16.5 25a10 10 0 0 1 0 14"/>'
    . '</svg>';
$nfcWaveSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1.2" fill="currentColor" stroke="none"/></svg>';
$pinSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
$wifiIconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><circle cx="12" cy="20" r="1.1" fill="currentColor" stroke="none"/></svg>';

$pkgLabel = $pkg === 1 ? 'Paket 1 · Basic' : ($pkg === 2 ? 'Paket 2 · Hub Lepas' : 'Paket 3 · Full Service');
$baseUrl = !empty($printBaseUrl) ? (string) $printBaseUrl : url('/admin/cards/print-a6?id=' . $cardId);
$backHref = !empty($backUrl) ? (string) $backUrl : url('/admin/cards/view?id=' . $cardId);
$buildUrl = static function (array $override) use ($baseUrl, $pkg, $style, $showStore, $showMeta, $showWifi, $showLinks, $showSafe, $layout, $showCut): string {
    $q = array_merge([
        'pkg' => $pkg,
        'style' => $style,
        'layout' => $layout,
        'store' => $showStore ? '1' : '0',
        'meta' => $showMeta ? '1' : '0',
        'wifi' => $showWifi ? '1' : '0',
        'links' => $showLinks ? '1' : '0',
        'guide' => $showSafe ? '1' : '0',
        'cut' => $showCut ? '1' : '0',
    ], $override);
    return $baseUrl . '&' . http_build_query($q);
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Plus Jakarta Sans', 'Inter', Arial, sans-serif;
            background: #e4e9e1;
            color: #13221c;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* ---- Toolbar (hilang saat cetak) ---- */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 30;
            background: #13221c;
            color: #f4f7f2;
            padding: 11px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.22);
        }
        .toolbar-info strong { display: block; font-size: 13.5px; }
        .toolbar-info span { font-size: 11px; color: rgba(244, 247, 242, 0.75); }
        .toolbar-controls { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .tb-sep { width: 1px; height: 22px; background: rgba(255, 255, 255, 0.16); margin: 0 2px; }
        .toolbar a, .toolbar button {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 7px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: rgba(255, 255, 255, 0.08);
            color: #f4f7f2;
            text-decoration: none;
            font-family: inherit;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }
        .toolbar a:hover { background: rgba(255, 255, 255, 0.16); }
        .toolbar a.active { background: #bff075; color: #13342a; border-color: #bff075; }
        .toolbar .print-btn { background: #fff; color: #13221c; border-color: #fff; font-weight: 700; }

        .stage {
            min-height: calc(100vh - 58px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 28px 16px 40px;
        }
        .tip {
            margin-top: 14px;
            font-size: 12px;
            color: #53615b;
            text-align: center;
            max-width: 440px;
            line-height: 1.45;
        }

        /* ---- TRUE PHYSICAL A6: 105mm × 148mm ---- */
        .a6-page {
            width: 105mm;
            height: 148mm;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            background: #f6f8f4;
            box-shadow: 0 24px 60px -20px rgba(19, 34, 28, 0.35), 0 2px 6px rgba(19, 34, 28, 0.12);
        }

        .safe-guide {
            display: none;
            position: absolute;
            inset: 5mm;
            border: 0.3mm dashed rgba(220, 38, 38, 0.65);
            pointer-events: none;
            z-index: 30;
        }
        .a6-page.show-guide .safe-guide { display: block; }

        /* ==============================================================
           STYLE 1: GOOGLE 4-COLOR FRAME (Warna tebal & dominan!)
           ============================================================== */
        .a6-page.style-google {
            background: #ffffff;
            padding: 10mm 9mm;
        }
        .g-frame-bg {
            position: absolute;
            inset: 0;
            pointer-events: none;
            z-index: 0;
        }
        .g-frame-bg i {
            position: absolute;
            display: block;
        }
        .g-tl { top: 0; left: 0; width: 52%; height: 50%; background: #4285F4; }
        .g-tr { top: 0; right: 0; width: 48%; height: 48%; background: #EA4335; }
        .g-bl { bottom: 0; left: 0; width: 48%; height: 50%; background: #34A853; }
        .g-br { bottom: 0; right: 0; width: 52%; height: 52%; background: #FBBC05; }

        .a6-page.style-google .g-inner {
            position: relative;
            z-index: 2;
            flex: 1;
            background: #ffffff;
            border-radius: 5.5mm;
            padding: <?= $isDense ? '4mm 4.5mm 3mm' : '5.5mm 4.5mm 4mm' ?>;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.14);
            min-height: 0;
        }

        /* ==============================================================
           STYLE 2/3/4: FOREST / PAPER / CHARCOAL (Editorial Modern)
           ============================================================== */
        .a6-page.style-forest {
            --bg-outer: #13342a;
            --inner-bg: #fbfcf9;
            --ink: #13221c;
            --muted: #5b6963;
            --star: #1e523a;
            --line: #dde4da;
            --soft: #edf7df;
            --accent: #bff075;
            --accent-ink: #13342a;
            background: var(--bg-outer);
            padding: 7.5mm 6.5mm;
        }
        .a6-page.style-paper {
            --bg-outer: #e9e2d6;
            --inner-bg: #fffdf8;
            --ink: #1c1917;
            --muted: #696157;
            --star: #c98a1c;
            --line: #e2dacd;
            --soft: #f5efe4;
            --accent: #1c1917;
            --accent-ink: #fffdf8;
            background: var(--bg-outer);
            padding: 7.5mm 6.5mm;
        }
        .a6-page.style-charcoal {
            --bg-outer: #11100f;
            --inner-bg: #1b1a18;
            --ink: #f5f1e8;
            --muted: #aba293;
            --star: #e2b45d;
            --line: #312e28;
            --soft: #27241f;
            --accent: #e2b45d;
            --accent-ink: #141312;
            background: var(--bg-outer);
            padding: 7.5mm 6.5mm;
        }

        .a6-page.style-google {
            --ink: #111827;
            --muted: #4b5563;
            --star: #FBBC05;
            --line: #e5e7eb;
            --soft: #f3f4f6;
            --accent: #111827;
            --accent-ink: #ffffff;
        }

        .g-inner {
            position: relative;
            z-index: 2;
            flex: 1;
            background: var(--inner-bg, #fff);
            border-radius: 5mm;
            padding: 6.5mm 5.5mm 4.5mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            min-height: 0;
        }
        .a6-page.style-paper .g-inner {
            border: 0.35mm solid #dfd7c8;
        }
        .a6-page.style-charcoal .g-inner {
            border: 0.35mm solid #2e2b26;
        }

        /* Top Emblem & Badge */
        .pkg-badge {
            display: inline-flex;
            align-items: center;
            gap: 1.5mm;
            padding: 1.1mm 3mm;
            border-radius: 999px;
            background: var(--soft);
            color: var(--ink);
            font-size: 5.8pt;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            white-space: nowrap;
            margin-bottom: 2.5mm;
            flex-shrink: 0;
        }
        .pkg-badge svg {
            width: 3.3mm;
            height: 3.3mm;
            flex-shrink: 0;
        }
        .style-charcoal .pkg-badge { color: var(--accent); }

        .big-g {
            width: <?= $pkg === 1 ? '14.5mm' : ($isDense ? '9.5mm' : '11.5mm') ?>;
            height: <?= $pkg === 1 ? '14.5mm' : ($isDense ? '9.5mm' : '11.5mm') ?>;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: <?= $pkg === 1 ? '2.8mm' : ($isDense ? '1.4mm' : '2mm') ?>;
            flex-shrink: 0;
        }
        .big-g svg { width: 100%; height: 100%; display: block; }

        .store-name {
            margin: 0 0 1mm;
            font-size: <?= $pkg === 1 ? '10.5pt' : '12.5pt' ?>;
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.15;
            color: var(--ink);
            max-width: 78mm;
            word-break: break-word;
            flex-shrink: 0;
        }
        .store-meta {
            display: inline-flex;
            align-items: flex-start;
            justify-content: center;
            gap: 1.2mm;
            font-size: 6.4pt;
            color: var(--muted);
            margin-bottom: 2mm;
            max-width: 76mm;
            line-height: 1.3;
            flex-shrink: 0;
        }
        .store-meta svg { width: 2.8mm; height: 2.8mm; flex-shrink: 0; margin-top: 0.3mm; }

        .kicker-line {
            margin: 0;
            font-size: <?= $pkg === 1 ? '9.6pt' : '8.2pt' ?>;
            font-weight: 600;
            color: var(--muted);
            line-height: 1.2;
            flex-shrink: 0;
        }
        .main-title {
            margin: 0.6mm 0 1.6mm;
            font-size: <?= $pkg === 1 ? '16.5pt' : '14.5pt' ?>;
            font-weight: 800;
            letter-spacing: -0.03em;
            line-height: 1.1;
            color: var(--ink);
            flex-shrink: 0;
        }

        .stars-row {
            display: inline-flex;
            gap: 1mm;
            color: var(--star);
            margin-bottom: 2.5mm;
            flex-shrink: 0;
        }
        .stars-row svg { width: <?= $pkg === 1 ? '4.6mm' : '4mm' ?>; height: auto; display: block; }

        /* Dual NFC | ATAU | QR Zone */
        .dual-zone {
            width: 100%;
            flex: 1 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 2mm;
            margin: auto 0;
            padding: 1.5mm 0 2.5mm;
        }
        .zone-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2mm;
            min-width: 0;
        }
        .zone-divider {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1.8mm;
            height: 30mm;
            justify-content: center;
            flex-shrink: 0;
        }
        .zone-divider span {
            font-size: 5.8pt;
            font-weight: 800;
            letter-spacing: 0.1em;
            color: var(--muted);
            padding: 0.8mm 1.5mm;
            border-radius: 999px;
            background: var(--soft);
        }
        .zone-divider::before,
        .zone-divider::after {
            content: '';
            width: 0.3mm;
            flex: 1;
            background: var(--line);
        }

        .tap-icon-box {
            width: <?= $tapBoxMm ?>;
            height: <?= $tapBoxMm ?>;
            border-radius: 3.5mm;
            background: var(--soft);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 3.2mm;
        }
        .tap-icon-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .style-charcoal .tap-icon-box img {
            filter: brightness(0) invert(0.95);
        }

        .qr-frame {
            padding: 1.8mm;
            background: #ffffff;
            border: 0.45mm solid var(--ink);
            border-radius: 2.8mm;
            display: inline-flex;
        }
        .style-charcoal .qr-frame { border-color: #f5f1e8; }
        .qr-frame svg {
            width: <?= $qrMm ?>;
            height: <?= $qrMm ?>;
            display: block;
        }

        .zone-caption {
            font-size: 7.4pt;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--ink);
            line-height: 1.25;
        }
        .zone-sub {
            font-size: 6.2pt;
            font-weight: 600;
            color: var(--muted);
            margin-top: -1.6mm;
        }

        /* Adaptive Feature Strip (Paket 2 & 3 ONLY — berdasarkan data asli kartu!) */
        .extra-strip {
            width: 100%;
            display: flex;
            flex-direction: column;
            gap: <?= $isDense ? '1.4mm' : '2mm' ?>;
            margin-bottom: <?= $isDense ? '2mm' : '3mm' ?>;
            flex-shrink: 0;
        }
        .wifi-box {
            display: flex;
            align-items: center;
            gap: 2.8mm;
            padding: <?= $isDense ? '1.7mm 2.6mm' : '2.2mm 3mm' ?>;
            border-radius: 3mm;
            background: var(--soft);
            border: 0.3mm solid var(--line);
            text-align: left;
        }
        .wifi-qr-mini {
            background: #fff;
            border: 0.25mm solid var(--line);
            border-radius: 1.8mm;
            padding: 1mm;
            flex-shrink: 0;
        }
        .wifi-qr-mini svg { width: <?= $isDense ? '11.5mm' : '13.5mm' ?>; height: <?= $isDense ? '11.5mm' : '13.5mm' ?>; display: block; }
        .wifi-meta { min-width: 0; flex: 1; }
        .wifi-kicker {
            display: inline-flex;
            align-items: center;
            gap: 1mm;
            font-size: 5.8pt;
            font-weight: 800;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            color: var(--muted);
        }
        .wifi-kicker svg { width: 2.8mm; height: 2.8mm; }
        .wifi-ssid {
            font-size: 8.2pt;
            font-weight: 800;
            color: var(--ink);
            line-height: 1.2;
            word-break: break-word;
        }
        .wifi-pass {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 6.8pt;
            color: var(--muted);
            margin-top: 0.4mm;
            word-break: break-all;
        }

        .links-pill {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1.6mm;
            padding: 1.8mm 3mm;
            border-radius: 2.6mm;
            border: 0.3mm dashed var(--line);
            font-size: 6.8pt;
            font-weight: 600;
            color: var(--muted);
        }
        .links-pill strong { color: var(--ink); font-weight: 700; }

        /* Footer */
        .a6-foot {
            width: 100%;
            border-top: 0.3mm solid var(--line);
            padding-top: 2.6mm;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 6.2pt;
            color: var(--muted);
            flex-shrink: 0;
        }
        .a6-powered {
            display: inline-flex;
            align-items: center;
            gap: 1.4mm;
        }
        .a6-powered-mark {
            width: 3.6mm;
            height: 3.6mm;
            border-radius: 0.9mm;
            background: var(--soft);
            color: var(--ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 5.2pt;
            font-weight: 800;
        }
        .style-charcoal .a6-powered-mark { color: var(--accent); }
        .a6-powered strong { color: var(--ink); font-weight: 700; }
        .a6-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 6.2pt;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: var(--ink);
            background: var(--soft);
            padding: 0.7mm 2mm;
            border-radius: 1.2mm;
        }

        /* ---- A4 4-UP SHEET (2 x 2 A6 on 210mm x 297mm A4 Portrait) ---- */
        .a4-sheet {
            position: relative;
            width: 210mm;
            height: 297mm;
            display: grid;
            grid-template-columns: 105mm 105mm;
            grid-template-rows: 148.5mm 148.5mm;
            background: #ffffff;
            overflow: hidden;
            box-shadow: 0 22px 60px rgba(15, 23, 42, 0.22);
        }
        .a4-sheet .a6-page {
            width: 105mm;
            height: 148.5mm;
            box-shadow: none;
            margin: 0;
        }
        .a4-cut-v,
        .a4-cut-h {
            position: absolute;
            pointer-events: none;
            z-index: 30;
        }
        .a4-cut-v {
            top: 0;
            bottom: 0;
            left: 105mm;
            width: 0;
            border-left: 0.3mm dashed rgba(15, 23, 42, 0.42);
        }
        .a4-cut-h {
            left: 0;
            right: 0;
            top: 148.5mm;
            height: 0;
            border-top: 0.3mm dashed rgba(15, 23, 42, 0.42);
        }

        /* ---- EXACT PRINT RULES (A6 single OR A4 4-up) ---- */
        @page {
            size: <?= $layout === 'a4' ? '210mm 297mm' : '105mm 148mm' ?>;
            margin: 0;
        }
        @media print {
            html, body {
                width: <?= $layout === 'a4' ? '210mm' : '105mm' ?>;
                height: <?= $layout === 'a4' ? '297mm' : '148mm' ?>;
                margin: 0;
                padding: 0;
                background: #fff;
            }
            .toolbar, .tip { display: none !important; }
            .stage { min-height: 0; padding: 0; display: block; }
            .a6-page {
                box-shadow: none;
                margin: 0;
                width: 105mm;
                height: <?= $layout === 'a4' ? '148.5mm' : '148mm' ?>;
                page-break-after: avoid;
                break-after: avoid;
            }
            .a4-sheet {
                box-shadow: none;
                margin: 0;
                width: 210mm;
                height: 297mm;
                page-break-after: avoid;
                break-after: avoid;
            }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div class="toolbar-info">
        <strong><?= $layout === 'a4' ? 'Print 4× Stand A6 di Kertas A4 (210 × 297 mm)' : 'Print Stand A6 (105 × 148 mm)' ?> — <?= e($pkgLabel) ?></strong>
        <span>Auto-deteksi: <?= $autoPkg === 1 ? 'Direct Google Review' : ($autoPkg === 2 ? 'Hub Jual Lepas' : 'Full Service (/manage aktif)') ?> · Kode <?= e($code) ?></span>
    </div>
    <div class="toolbar-controls">
        <a class="<?= $layout === 'a6' ? 'active' : '' ?>" href="<?= e($buildUrl(['layout' => 'a6'])) ?>">1× A6</a>
        <a class="<?= $layout === 'a4' ? 'active' : '' ?>" href="<?= e($buildUrl(['layout' => 'a4', 'cut' => '1'])) ?>">4× di A4</a>
        <span class="tb-sep"></span>
        <a class="<?= $pkg === 1 ? 'active' : '' ?>" href="<?= e($buildUrl(['pkg' => 1, 'style' => 'google', 'wifi' => '0', 'links' => '0'])) ?>">Paket 1: Basic</a>
        <a class="<?= $pkg === 2 ? 'active' : '' ?>" href="<?= e($buildUrl(['pkg' => 2, 'style' => 'google'])) ?>">Paket 2: Hub</a>
        <a class="<?= $pkg === 3 ? 'active' : '' ?>" href="<?= e($buildUrl(['pkg' => 3, 'style' => 'forest', 'store' => '1'])) ?>">Paket 3: Full</a>
        <span class="tb-sep"></span>
        <a class="<?= $style === 'google' ? 'active' : '' ?>" href="<?= e($buildUrl(['style' => 'google'])) ?>">Google 4-Warna</a>
        <a class="<?= $style === 'forest' ? 'active' : '' ?>" href="<?= e($buildUrl(['style' => 'forest'])) ?>">Forest</a>
        <a class="<?= $style === 'paper' ? 'active' : '' ?>" href="<?= e($buildUrl(['style' => 'paper'])) ?>">Putih</a>
        <a class="<?= $style === 'charcoal' ? 'active' : '' ?>" href="<?= e($buildUrl(['style' => 'charcoal'])) ?>">Hitam</a>
        <span class="tb-sep"></span>
        <?php if ($storeName !== ''): ?>
            <a class="<?= $showStore ? 'active' : '' ?>" href="<?= e($buildUrl(['store' => $showStore ? '0' : '1'])) ?>">Nama Toko</a>
        <?php endif; ?>
        <?php if ($canShowWifi): ?>
            <a class="<?= $showWifi ? 'active' : '' ?>" href="<?= e($buildUrl(['wifi' => $showWifi ? '0' : '1'])) ?>">QR Wi-Fi</a>
        <?php endif; ?>
        <?php if ($canShowLinks): ?>
            <a class="<?= $showLinks ? 'active' : '' ?>" href="<?= e($buildUrl(['links' => $showLinks ? '0' : '1'])) ?>">Info Tautan</a>
        <?php endif; ?>
        <?php if ($layout === 'a4'): ?>
            <a class="<?= $showCut ? 'active' : '' ?>" href="<?= e($buildUrl(['cut' => $showCut ? '0' : '1'])) ?>">Garis Potong</a>
        <?php endif; ?>
        <a class="<?= $showSafe ? 'active' : '' ?>" href="<?= e($buildUrl(['guide' => $showSafe ? '0' : '1'])) ?>">Garis Aman</a>
        <span class="tb-sep"></span>
        <button type="button" class="print-btn" onclick="window.print()"><?= $layout === 'a4' ? 'Cetak A4 (4×) / PDF' : 'Cetak A6 / PDF' ?></button>
        <a href="<?= e($backHref) ?>">Kembali</a>
    </div>
</div>

<?php
ob_start();
?>
    <div class="a6-page style-<?= e($style) ?><?= $showSafe ? ' show-guide' : '' ?>">
        <?php if ($style === 'google'): ?>
            <div class="g-frame-bg" aria-hidden="true">
                <i class="g-tl"></i><i class="g-tr"></i><i class="g-bl"></i><i class="g-br"></i>
            </div>
        <?php endif; ?>
        <div class="safe-guide" aria-hidden="true"></div>

        <div class="g-inner">
            <?php if ($pkg === 3): ?>
                <div class="pkg-badge"><?= $nfcWaveSvg ?><span>Official Review Hub</span></div>
            <?php endif; ?>

            <div class="big-g"><?= $googleGSvg ?></div>

            <?php if ($showStore): ?>
                <h2 class="store-name"><?= e($storeName) ?></h2>
                <?php if ($showMeta): ?>
                    <div class="store-meta">
                        <?= $pinSvg ?>
                        <span><?= e($address !== '' ? $address : $bio) ?></span>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <p class="kicker-line">Bantu Kami Dengan</p>
            <h1 class="main-title">Google Review</h1>

            <div class="stars-row" aria-hidden="true">
                <?= $starSvg . $starSvg . $starSvg . $starSvg . $starSvg ?>
            </div>

            <!-- Dual NFC & QR Zone (sesuai referensi, adaptif untuk nfc_only / qr_only) -->
            <div class="dual-zone">
                <?php if ($hasNfc): ?>
                    <div class="zone-col">
                        <div class="tap-icon-box">
                            <img src="<?= e($nfcIconUrl) ?>" alt="Tempelkan HP (NFC)">
                        </div>
                        <div class="zone-caption">Tempelkan HP</div>
                        <div class="zone-sub">Aktifkan NFC</div>
                    </div>
                <?php endif; ?>

                <?php if ($hasNfc && $hasQr): ?>
                    <div class="zone-divider"><span>ATAU</span></div>
                <?php endif; ?>

                <?php if ($hasQr): ?>
                    <div class="zone-col">
                        <div class="qr-frame"><?= $qrSvg ?></div>
                        <div class="zone-caption">Scan QR</div>
                        <div class="zone-sub">Pakai Kamera HP</div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Strip Fitur Nyata (HANYA tampil pada Paket 2 & 3 bila datanya benar-benar diisi!) -->
            <?php if ($showWifi || $showLinks): ?>
                <div class="extra-strip">
                    <?php if ($showWifi): ?>
                        <div class="wifi-box">
                            <div class="wifi-qr-mini"><?= $wifiQrSvg ?></div>
                            <div class="wifi-meta">
                                <div class="wifi-kicker"><?= $wifiIconSvg ?><span>Scan Wi-Fi Tamu</span></div>
                                <div class="wifi-ssid"><?= e($wifiSsid) ?></div>
                                <div class="wifi-pass"><?= $wifiPass !== '' ? e($wifiPass) : 'Tanpa password' ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($showLinks && $linkSummaryText !== ''): ?>
                        <div class="links-pill">
                            <span>Tersedia juga:</span>
                            <strong><?= e($linkSummaryText) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <footer class="a6-foot">
                <span class="a6-powered">
                    <span class="a6-powered-mark">D</span>
                    <span>Powered by <strong>Desadroid</strong></span>
                </span>
                <span class="a6-code"><?= e($code) ?></span>
            </footer>
        </div>
    </div>
<?php
$cardHtml = (string) ob_get_clean();
?>

<div class="stage">
    <?php if ($layout === 'a4'): ?>
        <div class="a4-sheet">
            <?php if ($showCut): ?>
                <div class="a4-cut-v" aria-hidden="true"></div>
                <div class="a4-cut-h" aria-hidden="true"></div>
            <?php endif; ?>
            <?= $cardHtml . $cardHtml . $cardHtml . $cardHtml ?>
        </div>
        <p class="tip">
            Saat mencetak: kertas <strong>A4 Portrait (210 × 297 mm)</strong>, skala <strong>100%</strong>, margin <strong>None</strong>, centang <strong>Background graphics</strong>. Potong lurus tepat di garis putus-putus tengah untuk menghasilkan <strong>4 stand A6 (105 × 148,5 mm)</strong>.
        </p>
    <?php else: ?>
        <?= $cardHtml ?>
        <p class="tip">
            Saat mencetak: kertas <strong>A6 (105 × 148 mm)</strong>, skala <strong>100%</strong>, margin <strong>None</strong>, centang <strong>Background graphics</strong> agar warna bingkai tercetak penuh.
        </p>
    <?php endif; ?>
</div>
</body>
</html>
