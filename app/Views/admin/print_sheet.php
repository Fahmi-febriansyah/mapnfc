<?php
use App\Core\Config;
use App\Core\QrCode;

$cardStyle = in_array((string) ($_GET['style'] ?? 'paper'), ['paper', 'charcoal', 'forest'], true)
    ? (string) ($_GET['style'] ?? 'paper')
    : 'paper';
$showStore = (($_GET['store'] ?? '1') === '1');
$isSingle = !empty($isSingle);
$basePrintUrl = !empty($printBaseUrl)
    ? (string) $printBaseUrl
    : ($isSingle
        ? url('/admin/cards/print?id=' . (int) $cards[0]['id'])
        : url('/admin/batches/print?id=' . (int) $batch['id']));
$backHref = !empty($backUrl)
    ? (string) $backUrl
    : ($isSingle ? url('/admin/cards/view?id=' . (int) $cards[0]['id']) : url('/admin/batches'));

$starSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2l2.9 6.26 6.86.72-5.12 4.65 1.44 6.75L12 17.16 5.92 20.58l1.44-6.75L2.24 9.18l6.86-.72L12 2.2z"/></svg>';
$googleGSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.27 14.29a7.18 7.18 0 0 1 0-4.58V6.62H1.29a12 12 0 0 0 0 10.76l3.98-3.09z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/></svg>';
$nfcWaveSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 16.5a6.5 6.5 0 0 1 0-9"/><path d="M9.5 14a3 3 0 0 1 0-4"/><path d="M14.5 10a3 3 0 0 1 0 4"/><path d="M18 7.5a6.5 6.5 0 0 1 0 9"/></svg>';

$linkWith = static function (array $override) use ($basePrintUrl, $cols, $cardStyle, $showStore, $showPin): string {
    $params = array_merge([
        'cols' => $cols,
        'style' => $cardStyle,
        'store' => $showStore ? '1' : '0',
        'pin' => $showPin ? '1' : '0',
    ], $override);
    return $basePrintUrl . '&' . http_build_query($params);
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,600&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'DM Sans', Arial, sans-serif;
            background: #e5dfd5;
            color: #1c1917;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .toolbar {
            position: sticky;
            top: 0;
            background: #1c1917;
            color: #f5f1e8;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            z-index: 20;
            box-shadow: 0 4px 16px rgba(0,0,0,0.2);
        }
        .toolbar-group { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        .toolbar a, .toolbar button {
            display: inline-flex;
            align-items: center;
            padding: 7px 12px;
            border-radius: 7px;
            border: 1px solid rgba(255,255,255,0.18);
            background: rgba(255,255,255,0.08);
            color: #f5f1e8;
            text-decoration: none;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .toolbar a.active { background: #e2b45d; color: #1c1917; border-color: #e2b45d; }
        .toolbar .print-btn { background: #fbf8f1; color: #1c1917; border-color: #fbf8f1; }

        .sheet {
            max-width: 210mm;
            margin: 22px auto;
            background: #fff;
            padding: 12mm;
            box-shadow: 0 18px 40px -20px rgba(28,25,23,0.25);
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(<?= $isSingle ? 1 : (int) $cols ?>, minmax(0, 1fr));
            gap: 7mm;
            justify-items: center;
        }

        /* Boutique Physical Review Card */
        .rcard {
            --c-bg: #fffdf8;
            --c-border: #dfd7c8;
            --c-ink: #1c1917;
            --c-muted: #6b6358;
            --c-star: #c98a1c;
            --c-foot-bg: #f4efe6;
            --c-pill-bg: #ece5d8;
            --c-qr-bg: #ffffff;
            --c-qr-border: #e5ddd0;

            width: 100%;
            max-width: <?= $isSingle ? '92mm' : '100%' ?>;
            background: var(--c-bg);
            border: 1px solid var(--c-border);
            border-radius: 5mm;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            text-align: center;
            page-break-inside: avoid;
            break-inside: avoid;
            position: relative;
        }
        .rcard.style-charcoal {
            --c-bg: #171614;
            --c-border: #332f29;
            --c-ink: #f5f1e8;
            --c-muted: #aba293;
            --c-star: #e2b45d;
            --c-foot-bg: #201e1b;
            --c-pill-bg: #2b2823;
            --c-qr-bg: #ffffff;
            --c-qr-border: #f5f1e8;
        }
        .rcard.style-forest {
            --c-bg: #14332a;
            --c-border: #214e41;
            --c-ink: #fbf8f1;
            --c-muted: #b8cdc5;
            --c-star: #e2b45d;
            --c-foot-bg: #0f2720;
            --c-pill-bg: #1c4438;
            --c-qr-bg: #ffffff;
            --c-qr-border: #fbf8f1;
        }

        .rcard-body {
            padding: <?= $cols === 4 ? '4.5mm 3.5mm 3.5mm' : '6mm 5mm 4.5mm' ?>;
            color: var(--c-ink);
        }

        .rcard-head {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-bottom: <?= $cols === 4 ? '2mm' : '3mm' ?>;
        }
        .g-chip {
            width: <?= $cols === 4 ? '5.5mm' : '7mm' ?>;
            height: <?= $cols === 4 ? '5.5mm' : '7mm' ?>;
            border-radius: 50%;
            background: #fff;
            border: 1px solid rgba(0,0,0,0.08);
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .g-chip svg { width: 62%; height: 62%; }
        .rcard-eyebrow {
            font-size: <?= $cols === 4 ? '6.5pt' : '7.5pt' ?>;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--c-muted);
        }

        .rcard-store {
            font-family: 'Fraunces', Georgia, serif;
            font-size: <?= $cols === 4 ? '10.5pt' : ($isSingle ? '17pt' : '13pt') ?>;
            font-weight: 600;
            line-height: 1.18;
            letter-spacing: -0.02em;
            margin: 0 0 1.5mm;
            color: var(--c-ink);
        }

        .rcard-headline {
            font-family: 'Fraunces', Georgia, serif;
            font-size: <?= $cols === 4 ? '10pt' : ($isSingle ? '15.5pt' : '12.5pt') ?>;
            font-weight: 600;
            line-height: 1.2;
            margin: 0 0 1.5mm;
            color: var(--c-ink);
        }

        .rcard-stars {
            display: inline-flex;
            gap: 2px;
            color: var(--c-star);
            margin-bottom: <?= $cols === 4 ? '2.5mm' : '3.5mm' ?>;
        }
        .rcard-stars svg { width: <?= $cols === 4 ? '3.4mm' : '4.4mm' ?>; height: auto; }

        .rcard-qr-frame {
            display: inline-block;
            background: var(--c-qr-bg);
            border: 1px solid var(--c-qr-border);
            border-radius: 3mm;
            padding: 2mm;
            margin: 0 auto 2.5mm;
        }
        .rcard-qr-frame svg {
            width: <?= $isSingle ? '46mm' : ($cols === 4 ? '25mm' : ($cols === 3 ? '34mm' : '48mm')) ?>;
            height: auto;
            display: block;
        }

        .rcard-sub {
            font-size: <?= $cols === 4 ? '6.5pt' : '8pt' ?>;
            color: var(--c-muted);
            line-height: 1.35;
            margin: 0;
        }

        .rcard-foot {
            background: var(--c-foot-bg);
            border-top: 1px solid var(--c-border);
            padding: <?= $cols === 4 ? '2.2mm 3mm' : '2.8mm 4.5mm' ?>;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            font-size: <?= $cols === 4 ? '6.5pt' : '7.5pt' ?>;
            color: var(--c-muted);
        }
        .rcard-mode {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .rcard-mode svg { width: 12px; height: 12px; }
        .rcard-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-weight: 700;
            letter-spacing: 0.08em;
            padding: 2px 6px;
            border-radius: 4px;
            background: var(--c-pill-bg);
            color: var(--c-ink);
        }

        .rcard-pin {
            margin-top: 2.5mm;
            font-family: ui-monospace, monospace;
            font-size: 7.5pt;
            font-weight: 700;
            color: #92400e;
            background: #fef3c7;
            display: inline-block;
            padding: 2px 6px;
            border-radius: 4px;
        }

        .cut-note {
            text-align: center;
            font-size: 9pt;
            color: #78716c;
            margin-top: 8mm;
        }

        @page { size: A4 portrait; margin: 10mm; }
        @media print {
            body { background: #fff; }
            .toolbar, .cut-note { display: none; }
            .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div>
        <strong><?= e($title) ?></strong>
        <span style="opacity:.7;font-size:12px;margin-left:8px;"><?= count($cards) ?> kartu</span>
    </div>
    <div class="toolbar-group">
        <a class="<?= $cardStyle === 'paper' ? 'active' : '' ?>" href="<?= e($linkWith(['style' => 'paper'])) ?>">Putih Hangat</a>
        <a class="<?= $cardStyle === 'charcoal' ? 'active' : '' ?>" href="<?= e($linkWith(['style' => 'charcoal'])) ?>">Hitam Elegan</a>
        <a class="<?= $cardStyle === 'forest' ? 'active' : '' ?>" href="<?= e($linkWith(['style' => 'forest'])) ?>">Hijau Forest</a>
        <a class="<?= $showStore ? 'active' : '' ?>" href="<?= e($linkWith(['store' => $showStore ? '0' : '1'])) ?>">Nama Toko</a>
        <?php if (!$isSingle): ?>
            <a class="<?= $cols === 2 ? 'active' : '' ?>" href="<?= e($linkWith(['cols' => 2])) ?>">2 Kol</a>
            <a class="<?= $cols === 3 ? 'active' : '' ?>" href="<?= e($linkWith(['cols' => 3])) ?>">3 Kol</a>
            <a class="<?= $cols === 4 ? 'active' : '' ?>" href="<?= e($linkWith(['cols' => 4])) ?>">4 Kol</a>
        <?php endif; ?>
        <button type="button" class="print-btn" onclick="window.print()">Cetak / PDF</button>
        <a href="<?= e($backHref) ?>">Kembali</a>
    </div>
</div>

<div class="sheet">
    <div class="grid">
        <?php foreach ($cards as $card):
            $code = (string) $card['code'];
            $ctype = (string) ($card['card_type'] ?? 'nfc_qr');
            $storeName = trim((string) ($card['business_name'] ?? ''));
            $qrSvg = QrCode::svg(Config::qrUrl($code), 240, 2, '#1c1917', '#ffffff');
            $modeLabel = $ctype === 'nfc_only' ? 'NFC' : ($ctype === 'qr_only' ? 'SCAN QR' : 'TAP / SCAN');
        ?>
            <div class="rcard style-<?= e($cardStyle) ?>">
                <div class="rcard-body">
                    <div class="rcard-head">
                        <span class="g-chip"><?= $googleGSvg ?></span>
                        <span class="rcard-eyebrow">Google Review</span>
                    </div>

                    <?php if ($showStore && $storeName !== ''): ?>
                        <h2 class="rcard-store"><?= e($storeName) ?></h2>
                    <?php else: ?>
                        <h2 class="rcard-headline">Terima kasih telah berkunjung</h2>
                    <?php endif; ?>

                    <div class="rcard-stars" aria-hidden="true">
                        <?= $starSvg . $starSvg . $starSvg . $starSvg . $starSvg ?>
                    </div>

                    <div class="rcard-qr-frame">
                        <?= $qrSvg ?>
                    </div>

                    <p class="rcard-sub">
                        <?= $ctype === 'qr_only' ? 'Arahkan kamera ke kode QR untuk menulis ulasan.' : 'Tempelkan HP atau scan QR untuk menulis ulasan.' ?>
                    </p>

                    <?php if (!empty($showPin) && isset($tempPins[$code])): ?>
                        <div class="rcard-pin">PIN: <?= e((string) $tempPins[$code]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="rcard-foot">
                    <span class="rcard-mode">
                        <?php if ($ctype !== 'qr_only'): ?><?= $nfcWaveSvg ?><?php endif; ?>
                        <span><?= e($modeLabel) ?></span>
                    </span>
                    <span class="rcard-code"><?= e($code) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="cut-note">Aktifkan opsi “Background graphics / Grafis latar belakang” saat mencetak tema Hitam atau Hijau Forest.</p>
</div>
</body>
</html>
