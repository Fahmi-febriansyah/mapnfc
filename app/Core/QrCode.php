<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Generator QR Code Model 2 (ISO/IEC 18004) murni PHP tanpa library/API eksternal.
 * - Mode Byte (UTF-8), Error Correction Level M (15%)
 * - Mendukung Versi 1–10 (hingga 213 byte, sangat cukup untuk URL kartu NFC/QR)
 * - Output vektor SVG tajam untuk web & cetak (plus konversi PNG resolusi tinggi via canvas di browser)
 */
final class QrCode
{
    /**
     * Tabel kapasitas & blok ECC Level M per versi (1..10):
     * [maxBytes, totalDataCodewords, ecPerBlock, numBlocksG1, dataPerBlockG1, numBlocksG2, dataPerBlockG2]
     */
    private const VERSION_SPECS_M = [
        1  => [14,  16,  10, 1, 16, 0,  0],
        2  => [26,  28,  16, 1, 28, 0,  0],
        3  => [42,  44,  26, 1, 44, 0,  0],
        4  => [62,  64,  18, 2, 32, 0,  0],
        5  => [84,  86,  24, 2, 43, 0,  0],
        6  => [106, 108, 16, 4, 27, 0,  0],
        7  => [122, 124, 18, 4, 31, 0,  0],
        8  => [152, 154, 22, 2, 38, 2, 39],
        9  => [180, 182, 22, 3, 36, 2, 37],
        10 => [213, 216, 26, 4, 43, 1, 44],
    ];

    /** Posisi center alignment pattern per versi */
    private const ALIGNMENT_POS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Format payload QR Code Wi-Fi standar (ZXing / iOS Camera / Android Camera).
     * Contoh: WIFI:T:WPA;S:KopiSenja;P:rahasia;;  atau  WIFI:T:nopass;S:Guest;;
     */
    public static function wifiPayload(string $ssid, string $password = ''): string
    {
        $escape = static function (string $value): string {
            return str_replace(['\\', ';', ',', ':', '"'], ['\\\\', '\\;', '\\,', '\\:', '\\"'], $value);
        };
        $safeSsid = $escape($ssid);
        if ($password === '') {
            return 'WIFI:T:nopass;S:' . $safeSsid . ';;';
        }
        return 'WIFI:T:WPA;S:' . $safeSsid . ';P:' . $escape($password) . ';;';
    }

    /**
     * Render SVG QR Code dengan modul tajam (`shape-rendering="crispEdges"`).
     */
    public static function svg(string $text, int $size = 240, int $quietZone = 4, string $fg = '#0f172a', string $bg = '#ffffff'): string
    {
        $matrix = self::encodeMatrix($text);
        $n = count($matrix);
        $total = $n + ($quietZone * 2);

        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            $c = 0;
            while ($c < $n) {
                if ($matrix[$r][$c]) {
                    $start = $c;
                    while ($c < $n && $matrix[$r][$c]) {
                        $c++;
                    }
                    $width = $c - $start;
                    $paths[] = 'M' . ($start + $quietZone) . ',' . ($r + $quietZone) . 'h' . $width . 'v1h-' . $width . 'z';
                } else {
                    $c++;
                }
            }
        }

        $d = implode('', $paths);
        $safeFg = preg_match('/^#[0-9a-fA-F]{3,8}$/', $fg) ? $fg : '#000000';
        $safeBg = preg_match('/^#[0-9a-fA-F]{3,8}$/', $bg) ? $bg : '#ffffff';

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="QR Code" shape-rendering="crispEdges"><rect width="%d" height="%d" fill="%s"/><path d="%s" fill="%s"/></svg>',
            $total,
            $total,
            $size,
            $size,
            $total,
            $total,
            $safeBg,
            $d,
            $safeFg
        );
    }

    /**
     * Hasilkan matriks boolean [row][col] QR Code.
     *
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $dataLen = count($bytes);

        $version = 0;
        foreach (self::VERSION_SPECS_M as $v => $spec) {
            if ($dataLen <= $spec[0]) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            // Potong aman bila melebihi 213 byte
            $bytes = array_slice($bytes, 0, self::VERSION_SPECS_M[10][0]);
            $dataLen = count($bytes);
            $version = 10;
        }

        $spec = self::VERSION_SPECS_M[$version];
        $totalDataCw = $spec[1];
        $ecPerBlock = $spec[2];

        // 1. Encode bitstream (Mode Byte 0100 + length + data + terminator + padding)
        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        $lenBits = $version <= 9 ? 8 : 16;
        self::appendBits($bits, $dataLen, $lenBits);
        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $maxBits = $totalDataCw * 8;
        $termLen = min(4, $maxBits - count($bits));
        self::appendBits($bits, 0, $termLen);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $codewords[] = $byte;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCw) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // 2. Bagi blok & hitung Reed-Solomon ECC
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($i = 0; $i < $spec[3]; $i++) {
            $blk = array_slice($codewords, $offset, $spec[4]);
            $offset += $spec[4];
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecPerBlock);
        }
        for ($i = 0; $i < $spec[5]; $i++) {
            $blk = array_slice($codewords, $offset, $spec[6]);
            $offset += $spec[6];
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecPerBlock);
        }

        // 3. Interleave data & ECC codewords
        $interleaved = [];
        $maxDataLen = max($spec[4], $spec[6]);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $interleaved[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $blk) {
                if (isset($blk[$i])) {
                    $interleaved[] = $blk[$i];
                }
            }
        }

        // 4. Bangun matriks fungsi & tempatkan data
        $size = 17 + ($version * 4);
        $base = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        // Timing patterns
        for ($i = 0; $i < $size; $i++) {
            self::setFunc($base, $isFunc, 6, $i, $i % 2 === 0);
            self::setFunc($base, $isFunc, $i, 6, $i % 2 === 0);
        }

        // Finder patterns + separators
        self::drawFinder($base, $isFunc, $size, 3, 3);
        self::drawFinder($base, $isFunc, $size, $size - 4, 3);
        self::drawFinder($base, $isFunc, $size, 3, $size - 4);

        // Alignment patterns
        $align = self::ALIGNMENT_POS[$version];
        $numAlign = count($align);
        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $numAlign - 1) || ($i === $numAlign - 1 && $j === 0)) {
                    continue;
                }
                self::drawAlignment($base, $isFunc, $align[$i], $align[$j]);
            }
        }

        // Cadangkan area format info & dark module
        self::drawFormatInfo($base, $isFunc, $size, 0);
        if ($version >= 7) {
            self::drawVersionInfo($base, $isFunc, $size, $version);
        }

        // Tempatkan data bit zigzag kanan-ke-kiri
        $dataBits = [];
        foreach ($interleaved as $cw) {
            self::appendBits($dataBits, $cw, 8);
        }
        $bitIdx = 0;
        $totalBits = count($dataBits);

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? ($size - 1 - $vert) : $vert;
                    if (!$isFunc[$y][$x] && $bitIdx < $totalBits) {
                        $base[$y][$x] = $dataBits[$bitIdx] === 1;
                        $bitIdx++;
                    }
                }
            }
        }

        // 5. Pilih mask pattern 0..7 dengan penalty score terendah
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $base;

        for ($mask = 0; $mask < 8; $mask++) {
            $trial = $base;
            self::applyMask($trial, $isFunc, $size, $mask);
            self::drawFormatInfo($trial, $isFunc, $size, $mask);
            $score = self::penaltyScore($trial, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $trial;
            }
        }

        unset($bestMask);
        return $bestMatrix;
    }

    /**
     * @param array<int, int> $bits
     */
    private static function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function setFunc(array &$matrix, array &$isFunc, int $x, int $y, bool $dark): void
    {
        $matrix[$y][$x] = $dark;
        $isFunc[$y][$x] = true;
    }

    private static function drawFinder(array &$matrix, array &$isFunc, int $size, int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x < 0 || $x >= $size || $y < 0 || $y >= $size) {
                    continue;
                }
                $dist = max(abs($dx), abs($dy));
                self::setFunc($matrix, $isFunc, $x, $y, $dist !== 2 && $dist !== 4);
            }
        }
    }

    private static function drawAlignment(array &$matrix, array &$isFunc, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                self::setFunc($matrix, $isFunc, $cx + $dx, $cy + $dy, $dist !== 1);
            }
        }
    }

    private static function drawFormatInfo(array &$matrix, array &$isFunc, int $size, int $mask): void
    {
        // Level M = 00
        $data = (0 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Salinan pertama (kiri atas)
        for ($i = 0; $i <= 5; $i++) {
            self::setFunc($matrix, $isFunc, 8, $i, (($bits >> $i) & 1) === 1);
        }
        self::setFunc($matrix, $isFunc, 8, 7, (($bits >> 6) & 1) === 1);
        self::setFunc($matrix, $isFunc, 8, 8, (($bits >> 7) & 1) === 1);
        self::setFunc($matrix, $isFunc, 7, 8, (($bits >> 8) & 1) === 1);
        for ($i = 9; $i < 15; $i++) {
            self::setFunc($matrix, $isFunc, 14 - $i, 8, (($bits >> $i) & 1) === 1);
        }

        // Salinan kedua (kanan atas & kiri bawah)
        for ($i = 0; $i < 8; $i++) {
            self::setFunc($matrix, $isFunc, $size - 1 - $i, 8, (($bits >> $i) & 1) === 1);
        }
        for ($i = 8; $i < 15; $i++) {
            self::setFunc($matrix, $isFunc, 8, $size - 15 + $i, (($bits >> $i) & 1) === 1);
        }
        // Dark module tetap
        self::setFunc($matrix, $isFunc, 8, $size - 8, true);
    }

    private static function drawVersionInfo(array &$matrix, array &$isFunc, int $size, int $version): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            self::setFunc($matrix, $isFunc, $a, $b, $bit);
            self::setFunc($matrix, $isFunc, $b, $a, $bit);
        }
    }

    private static function applyMask(array &$matrix, array $isFunc, int $size, int $mask): void
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunc[$y][$x]) {
                    continue;
                }
                $invert = false;
                switch ($mask) {
                    case 0:
                        $invert = (($x + $y) % 2) === 0;
                        break;
                    case 1:
                        $invert = ($y % 2) === 0;
                        break;
                    case 2:
                        $invert = ($x % 3) === 0;
                        break;
                    case 3:
                        $invert = (($x + $y) % 3) === 0;
                        break;
                    case 4:
                        $invert = ((intdiv($x, 3) + intdiv($y, 2)) % 2) === 0;
                        break;
                    case 5:
                        $invert = (($x * $y) % 2) + (($x * $y) % 3) === 0;
                        break;
                    case 6:
                        $invert = (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0;
                        break;
                    case 7:
                        $invert = (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0;
                        break;
                }
                if ($invert) {
                    $matrix[$y][$x] = !$matrix[$y][$x];
                }
            }
        }
    }

    private static function penaltyScore(array $m, int $size): int
    {
        $score = 0;

        // N1: 5+ modul berurutan sewarna per baris & kolom
        for ($y = 0; $y < $size; $y++) {
            $runColor = false;
            $runLen = 0;
            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }
        for ($x = 0; $x < $size; $x++) {
            $runColor = false;
            $runLen = 0;
            for ($y = 0; $y < $size; $y++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }

        // N2: blok 2x2 sewarna
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        // N4: keseimbangan proporsi modul gelap
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs($dark * 20 - $total * 10) / $total);
        $score += $k * 10;

        return $score;
    }

    /**
     * Reed-Solomon ECC computation over GF(256) poly 0x11D.
     *
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private static function rsCompute(array $data, int $degree): array
    {
        $divisor = self::rsDivisor($degree);
        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $result[$i] ^= self::gfMul($divisor[$i], $factor);
            }
        }
        return $result;
    }

    /**
     * @return array<int, int>
     */
    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }
}
