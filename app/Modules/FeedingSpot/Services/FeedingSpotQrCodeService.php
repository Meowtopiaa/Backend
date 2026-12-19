<?php

namespace App\Modules\FeedingSpot\Services;

use InvalidArgumentException;

/**
 * Generator QR Code Standar ISO/IEC 18004 untuk Modul Adopt Feeding Spot (MEOW-21, MEOW-28).
 * Menghasilkan matriks QR valid yang dapat dipindai oleh kamera smartphone (mobile_scanner, iOS/Android)
 * dalam format SVG maupun PNG tanpa ketergantungan layanan eksternal.
 */
class FeedingSpotQrCodeService
{
    /**
     * Tabel kapasitas 1-blok untuk Byte Mode:
     * [version, size, total_codewords, data_codewords, ec_codewords, ec_level_bits (00=M, 01=L)]
     */
    private const VERSION_SPECS = [
        // Version 1-M (21x21): max 14 bytes
        [1, 21, 26, 16, 10, 0b00],
        // Version 2-M (25x25): max 26 bytes
        [2, 25, 44, 28, 16, 0b00],
        // Version 3-M (29x29): max 42 bytes (ideal untuk MTP1.S.<32-char-token> = 39 bytes)
        [3, 29, 70, 44, 26, 0b00],
        // Version 3-L (29x29): max 53 bytes
        [3, 29, 70, 55, 15, 0b01],
        // Version 4-L (33x33): max 78 bytes
        [4, 33, 100, 80, 20, 0b01],
        // Version 5-L (37x37): max 106 bytes
        [5, 37, 134, 108, 26, 0b01],
    ];

    /**
     * Format payload resmi QR Spot sesuai PRD Bagian 2 & 10.2: MTP1.S.<token>
     */
    public function formatSpotPayload(string $qrToken): string
    {
        $clean = trim($qrToken);
        if (str_starts_with($clean, 'MTP1.S.')) {
            return $clean;
        }

        return 'MTP1.S.' . $clean;
    }

    /**
     * Bangun matriks boolean 2D (true = modul gelap/hitam, false = terang/putih) sesuai ISO/IEC 18004.
     *
     * @return array<int, array<int, bool>>
     */
    public function generateMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload));
        $len = count($bytes);

        if ($len === 0 || $len > 106) {
            throw new InvalidArgumentException('Panjang payload QR harus antara 1 hingga 106 byte.');
        }

        $spec = null;
        foreach (self::VERSION_SPECS as $candidate) {
            $maxPayloadBytes = $candidate[3] - 2; // 4-bit mode + 8-bit length = 12 bits (1.5 bytes -> max capacity - 2)
            if ($len <= $maxPayloadBytes) {
                $spec = $candidate;
                break;
            }
        }

        if ($spec === null) {
            $spec = self::VERSION_SPECS[count(self::VERSION_SPECS) - 1];
        }

        [$version, $size, $totalCodewords, $dataCodewords, $ecCodewords, $ecLevelBits] = $spec;

        $dataBytes = $this->encodeDataCodewords($bytes, $dataCodewords);
        $ecBytes = $this->computeReedSolomon($dataBytes, $ecCodewords);
        $allCodewords = array_merge($dataBytes, $ecBytes);

        $matrix = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->placeFunctionPatterns($matrix, $isFunction, $version, $size);
        $this->placeCodewords($matrix, $isFunction, $allCodewords, $size);

        $bestMask = $this->selectBestMask($matrix, $isFunction, $size, $ecLevelBits);
        $this->applyMask($matrix, $isFunction, $size, $bestMask);
        $this->placeFormatBits($matrix, $isFunction, $size, $ecLevelBits, $bestMask);

        return $matrix;
    }

    /**
     * Render QR Code sebagai elemen SVG vektor dengan quiet zone standar (default 4 modul).
     */
    public function renderSvg(
        string $payload,
        int $sizePx = 240,
        int $marginModules = 4,
        string $darkColor = '#0F172A',
        string $lightColor = '#FFFFFF'
    ): string {
        $matrix = $this->generateMatrix($payload);
        $moduleCount = count($matrix);
        $totalModules = $moduleCount + ($marginModules * 2);

        $paths = [];
        for ($r = 0; $r < $moduleCount; $r++) {
            $y = $r + $marginModules;
            $runStart = null;
            for ($c = 0; $c <= $moduleCount; $c++) {
                $isDark = ($c < $moduleCount) && $matrix[$r][$c];
                if ($isDark && $runStart === null) {
                    $runStart = $c + $marginModules;
                } elseif (!$isDark && $runStart !== null) {
                    $w = ($c + $marginModules) - $runStart;
                    $paths[] = "M{$runStart},{$y}h{$w}v1h-{$w}z";
                    $runStart = null;
                }
            }
        }

        $pathData = implode('', $paths);
        $escapedPayload = htmlspecialchars($payload, ENT_QUOTES, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $sizePx . '" height="' . $sizePx . '" viewBox="0 0 ' . $totalModules . ' ' . $totalModules . '" shape-rendering="crispEdges" role="img" aria-label="QR Code ' . $escapedPayload . '">'
            . '<rect width="' . $totalModules . '" height="' . $totalModules . '" fill="' . $lightColor . '"/>'
            . '<path d="' . $pathData . '" fill="' . $darkColor . '"/>'
            . '</svg>';
    }

    /**
     * Render QR Code sebagai berkas biner PNG murni (tanpa membutuhkan ekstensi GD/Imagick).
     */
    public function renderPng(
        string $payload,
        int $scale = 10,
        int $marginModules = 4
    ): string {
        $matrix = $this->generateMatrix($payload);
        $moduleCount = count($matrix);
        $scale = max(4, min(32, $scale));
        $totalModules = $moduleCount + ($marginModules * 2);
        $imgSize = $totalModules * $scale;

        // Bangun scanlines grayscale 8-bit (filter byte 0x00 di awal setiap baris)
        $whiteRow = "\x00" . str_repeat("\xFF", $imgSize);
        $rawScanlines = '';

        for ($mRow = 0; $mRow < $totalModules; $mRow++) {
            $inBoundsRow = ($mRow >= $marginModules && $mRow < $marginModules + $moduleCount);
            if (!$inBoundsRow) {
                $rawScanlines .= str_repeat($whiteRow, $scale);
                continue;
            }

            $r = $mRow - $marginModules;
            $line = "\x00";
            for ($mCol = 0; $mCol < $totalModules; $mCol++) {
                $inBoundsCol = ($mCol >= $marginModules && $mCol < $marginModules + $moduleCount);
                $isDark = $inBoundsCol && $matrix[$r][$mCol - $marginModules];
                $line .= str_repeat($isDark ? "\x00" : "\xFF", $scale);
            }
            $rawScanlines .= str_repeat($line, $scale);
        }

        $ihdrData = pack('NNCCCCC', $imgSize, $imgSize, 8, 0, 0, 0, 0);
        $idatData = gzcompress($rawScanlines, 9);

        return "\x89PNG\r\n\x1a\n"
            . $this->pngChunk('IHDR', $ihdrData)
            . $this->pngChunk('IDAT', $idatData)
            . $this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data))
            . $type
            . $data
            . pack('N', crc32($type . $data));
    }

    /**
     * @param  array<int, int>  $bytes
     * @return array<int, int>
     */
    private function encodeDataCodewords(array $bytes, int $dataCodewords): array
    {
        $bits = [];

        // Mode indicator Byte mode = 0100
        $this->appendBits($bits, 0b0100, 4);
        // Character count indicator (8 bits untuk Version 1..9)
        $this->appendBits($bits, count($bytes), 8);

        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }

        $capacityBits = $dataCodewords * 8;
        $terminatorLen = min(4, $capacityBits - count($bits));
        if ($terminatorLen > 0) {
            $this->appendBits($bits, 0, $terminatorLen);
        }

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $dataCodewords) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  array<int, int>  $bits
     */
    private function appendBits(array &$bits, int $value, int $numBits): void
    {
        for ($i = $numBits - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * Hitung Reed-Solomon error correction codewords di GF(2^8) (polinom primitif 0x11D).
     *
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function computeReedSolomon(array $data, int $degree): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $exp[$i + 255] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }

        $gfMul = static function (int $a, int $b) use ($exp, $log): int {
            if ($a === 0 || $b === 0) {
                return 0;
            }
            return $exp[$log[$a] + $log[$b]];
        };

        // Bangun polinomial generator g(x) = (x - alpha^0)(x - alpha^1)...(x - alpha^(degree-1))
        $gen = [1];
        for ($i = 0; $i < $degree; $i++) {
            $root = $exp[$i];
            $nextGen = array_fill(0, count($gen) + 1, 0);
            for ($j = 0, $n = count($gen); $j < $n; $j++) {
                $nextGen[$j] ^= $gen[$j];
                $nextGen[$j + 1] ^= $gfMul($gen[$j], $root);
            }
            $gen = $nextGen;
        }

        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            if ($factor !== 0) {
                for ($j = 0; $j < $degree; $j++) {
                    $result[$j] ^= $gfMul($gen[$j + 1], $factor);
                }
            }
        }

        return $result;
    }

    private function placeFunctionPatterns(array &$matrix, array &$isFunction, int $version, int $size): void
    {
        // Finder patterns + separators di 3 sudut
        $this->placeFinderPattern($matrix, $isFunction, 0, 0, $size);
        $this->placeFinderPattern($matrix, $isFunction, 0, $size - 7, $size);
        $this->placeFinderPattern($matrix, $isFunction, $size - 7, 0, $size);

        // Alignment pattern untuk Version >= 2
        if ($version >= 2) {
            $alignCenter = $size - 7;
            for ($dr = -2; $dr <= 2; $dr++) {
                for ($dc = -2; $dc <= 2; $dc++) {
                    $r = $alignCenter + $dr;
                    $c = $alignCenter + $dc;
                    $dist = max(abs($dr), abs($dc));
                    $matrix[$r][$c] = ($dist !== 1);
                    $isFunction[$r][$c] = true;
                }
            }
        }

        // Timing patterns (baris 6 dan kolom 6)
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0);
            if (!$isFunction[6][$i]) {
                $matrix[6][$i] = $dark;
                $isFunction[6][$i] = true;
            }
            if (!$isFunction[$i][6]) {
                $matrix[$i][6] = $dark;
                $isFunction[$i][6] = true;
            }
        }

        // Dark module di (4*V + 9, 8) = (size - 8, 8)
        $matrix[$size - 8][8] = true;
        $isFunction[$size - 8][8] = true;

        // Reservasi area Format Information
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunction[8][$i] = true;
                $isFunction[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunction[8][$size - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $isFunction[$size - 7 + $i][8] = true;
        }
    }

    private function placeFinderPattern(array &$matrix, array &$isFunction, int $top, int $left, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $top + $dr;
                $c = $left + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }

                $inOuter = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                if (!$inOuter) {
                    $matrix[$r][$c] = false;
                } else {
                    $dist = max(abs($dr - 3), abs($dc - 3));
                    $matrix[$r][$c] = ($dist !== 2);
                }
                $isFunction[$r][$c] = true;
            }
        }
    }

    /**
     * @param  array<int, int>  $codewords
     */
    private function placeCodewords(array &$matrix, array &$isFunction, array $codewords, int $size): void
    {
        $bits = [];
        foreach ($codewords as $cw) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = (($cw >> $i) & 1) === 1;
            }
        }

        $bitIdx = 0;
        $totalBits = count($bits);
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($step = 0; $step < $size; $step++) {
                $r = $upward ? ($size - 1 - $step) : $step;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunction[$r][$c]) {
                        $matrix[$r][$c] = $bitIdx < $totalBits ? $bits[$bitIdx] : false;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }
    }

    private function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    private function applyMask(array &$matrix, array $isFunction, int $size, int $mask): void
    {
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if (!$isFunction[$r][$c] && $this->maskBit($mask, $r, $c)) {
                    $matrix[$r][$c] = !$matrix[$r][$c];
                }
            }
        }
    }

    private function selectBestMask(array $matrix, array $isFunction, int $size, int $ecLevelBits): int
    {
        $bestMask = 0;
        $minPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $matrix;
            $fnCopy = $isFunction;
            $this->applyMask($candidate, $fnCopy, $size, $mask);
            $this->placeFormatBits($candidate, $fnCopy, $size, $ecLevelBits, $mask);

            $penalty = $this->calculatePenalty($candidate, $size);
            if ($penalty < $minPenalty) {
                $minPenalty = $penalty;
                $bestMask = $mask;
            }
        }

        return $bestMask;
    }

    private function calculatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        // Aturan 1: 5+ modul berurutan berwarna sama pada baris/kolom
        for ($i = 0; $i < $size; $i++) {
            $runRow = 1;
            $runCol = 1;
            for ($j = 1; $j < $size; $j++) {
                if ($matrix[$i][$j] === $matrix[$i][$j - 1]) {
                    $runRow++;
                    if ($runRow === 5) {
                        $penalty += 3;
                    } elseif ($runRow > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runRow = 1;
                }

                if ($matrix[$j][$i] === $matrix[$j - 1][$i]) {
                    $runCol++;
                    if ($runCol === 5) {
                        $penalty += 3;
                    } elseif ($runCol > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runCol = 1;
                }
            }
        }

        // Aturan 2: Blok 2x2 berwarna sama
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $matrix[$r][$c];
                if ($v === $matrix[$r][$c + 1] && $v === $matrix[$r + 1][$c] && $v === $matrix[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        return $penalty;
    }

    private function placeFormatBits(array &$matrix, array &$isFunction, int $size, int $ecLevelBits, int $mask): void
    {
        $data = (($ecLevelBits & 0b11) << 3) | ($mask & 0b111);
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ((($rem >> $i) & 1) !== 0) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Salinan 1: sekitar sudut kiri atas
        for ($i = 0; $i <= 5; $i++) {
            $matrix[$i][8] = (($bits >> $i) & 1) === 1;
        }
        $matrix[7][8] = (($bits >> 6) & 1) === 1;
        $matrix[8][8] = (($bits >> 7) & 1) === 1;
        $matrix[8][7] = (($bits >> 8) & 1) === 1;
        for ($i = 9; $i < 15; $i++) {
            $matrix[8][14 - $i] = (($bits >> $i) & 1) === 1;
        }

        // Salinan 2: sudut kanan atas & kiri bawah
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }
        for ($i = 8; $i < 15; $i++) {
            $matrix[$size - 15 + $i][8] = (($bits >> $i) & 1) === 1;
        }
    }

    /**
     * Dekode matriks QR Code kembali menjadi string payload asli (untuk verifikasi otomatis).
     *
     * @param  array<int, array<int, bool>>  $matrix
     */
    public function decodeMatrix(array $matrix): string
    {
        $size = count($matrix);
        $version = intdiv($size - 17, 4);

        // Baca 15-bit format info dari Salinan 1
        $bits = 0;
        for ($i = 0; $i <= 5; $i++) {
            if ($matrix[$i][8]) {
                $bits |= (1 << $i);
            }
        }
        if ($matrix[7][8]) {
            $bits |= (1 << 6);
        }
        if ($matrix[8][8]) {
            $bits |= (1 << 7);
        }
        if ($matrix[8][7]) {
            $bits |= (1 << 8);
        }
        for ($i = 9; $i < 15; $i++) {
            if ($matrix[8][14 - $i]) {
                $bits |= (1 << $i);
            }
        }

        $unmaskedFormat = $bits ^ 0x5412;
        $dataFormat = $unmaskedFormat >> 10;
        $mask = $dataFormat & 0b111;

        // Tandai function patterns agar bisa di-unmask dan dibaca
        $dummy = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));
        $this->placeFunctionPatterns($dummy, $isFunction, $version, $size);

        $unmasked = $matrix;
        $this->applyMask($unmasked, $isFunction, $size, $mask);

        // Baca bit stream secara zig-zag
        $rawBits = [];
        $upward = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $size; $step++) {
                $r = $upward ? ($size - 1 - $step) : $step;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunction[$r][$c]) {
                        $rawBits[] = $unmasked[$r][$c] ? 1 : 0;
                    }
                }
            }
            $upward = !$upward;
        }

        // 4 bit pertama = mode (0100 = Byte Mode)
        $mode = ($rawBits[0] << 3) | ($rawBits[1] << 2) | ($rawBits[2] << 1) | $rawBits[3];
        if ($mode !== 0b0100) {
            throw new InvalidArgumentException("Mode QR bukan Byte Mode: {$mode}");
        }

        // 8 bit berikutnya = panjang karakter
        $length = 0;
        for ($i = 0; $i < 8; $i++) {
            $length = ($length << 1) | $rawBits[4 + $i];
        }

        $chars = '';
        $offset = 12;
        for ($b = 0; $b < $length; $b++) {
            $val = 0;
            for ($i = 0; $i < 8; $i++) {
                $val = ($val << 1) | $rawBits[$offset + $i];
            }
            $chars .= chr($val);
            $offset += 8;
        }

        return $chars;
    }

    public static function formatPosterSpotName(string $spotName): string
    {
        $trimmed = trim($spotName);
        if ($trimmed === '') {
            return '-';
        }
        if (preg_match('/^Spot Pakan(?!\s+Kucing\b)\s+/i', $trimmed)) {
            return preg_replace('/^Spot Pakan\s+/i', 'Spot Pakan Kucing ', $trimmed, 1) ?? $trimmed;
        }

        return $trimmed;
    }

    /**
     * Render Lembar QR Feeding Spot siap cetak dalam format PDF Landscape A4 (841.89 x 595.28 pt)
     * agar ukuran QR besar, jelas, dan memiliki banyak ruang.
     */
    public function renderSpotPdf(
        string $payload,
        string $spotName,
        string $spotCode,
        string $locationName,
        ?string $logoPath = null
    ): string {
        $fullPayload = $this->formatSpotPayload($payload);
        $matrix = $this->generateMatrix($fullPayload);
        $moduleCount = count($matrix);

        $pageW = 841.89;
        $pageH = 595.28;

        $logoBytes = null;
        $logoW = 0;
        $logoH = 0;
        if ($logoPath && is_file($logoPath)) {
            $raw = @file_get_contents($logoPath);
            if ($raw !== false) {
                $info = @getimagesizefromstring($raw);
                if ($info && ($info[2] ?? null) === IMAGETYPE_JPEG) {
                    $logoBytes = $raw;
                    $logoW = (int) $info[0];
                    $logoH = (int) $info[1];
                }
            }
        }

        $ascii = static function (string $s): string {
            $s = str_replace(['—', '–', '…', '•'], ['-', '-', '...', '*'], $s);

            return preg_replace('/[^\x20-\x7E]/', '', $s) ?? '';
        };
        $esc = static fn (string $s): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        $fmt = static fn (float $v): string => number_format($v, 2, '.', '');

        $roundedRect = static function (float $x, float $y, float $w, float $h, float $r) use ($fmt): string {
            $k = 0.5522847498 * $r;

            return implode(' ', [
                $fmt($x + $r) . ' ' . $fmt($y) . ' m',
                $fmt($x + $w - $r) . ' ' . $fmt($y) . ' l',
                $fmt($x + $w - $r + $k) . ' ' . $fmt($y) . ' ' . $fmt($x + $w) . ' ' . $fmt($y + $r - $k) . ' ' . $fmt($x + $w) . ' ' . $fmt($y + $r) . ' c',
                $fmt($x + $w) . ' ' . $fmt($y + $h - $r) . ' l',
                $fmt($x + $w) . ' ' . $fmt($y + $h - $r + $k) . ' ' . $fmt($x + $w - $r + $k) . ' ' . $fmt($y + $h) . ' ' . $fmt($x + $w - $r) . ' ' . $fmt($y + $h) . ' c',
                $fmt($x + $r) . ' ' . $fmt($y + $h) . ' l',
                $fmt($x + $r - $k) . ' ' . $fmt($y + $h) . ' ' . $fmt($x) . ' ' . $fmt($y + $h - $r + $k) . ' ' . $fmt($x) . ' ' . $fmt($y + $h - $r) . ' c',
                $fmt($x) . ' ' . $fmt($y + $r) . ' l',
                $fmt($x) . ' ' . $fmt($y + $r - $k) . ' ' . $fmt($x + $r - $k) . ' ' . $fmt($y) . ' ' . $fmt($x + $r) . ' ' . $fmt($y) . ' c',
                'h',
            ]);
        };

        $circlePath = static function (float $cx, float $cy, float $r) use ($fmt): string {
            $k = 0.5522847498 * $r;

            return implode(' ', [
                $fmt($cx) . ' ' . $fmt($cy + $r) . ' m',
                $fmt($cx + $k) . ' ' . $fmt($cy + $r) . ' ' . $fmt($cx + $r) . ' ' . $fmt($cy + $k) . ' ' . $fmt($cx + $r) . ' ' . $fmt($cy) . ' c',
                $fmt($cx + $r) . ' ' . $fmt($cy - $k) . ' ' . $fmt($cx + $k) . ' ' . $fmt($cy - $r) . ' ' . $fmt($cx) . ' ' . $fmt($cy - $r) . ' c',
                $fmt($cx - $k) . ' ' . $fmt($cy - $r) . ' ' . $fmt($cx - $r) . ' ' . $fmt($cy - $k) . ' ' . $fmt($cx - $r) . ' ' . $fmt($cy) . ' c',
                $fmt($cx - $r) . ' ' . $fmt($cy + $k) . ' ' . $fmt($cx - $k) . ' ' . $fmt($cy + $r) . ' ' . $fmt($cx) . ' ' . $fmt($cy + $r) . ' c',
                'h',
            ]);
        };

        $ellipsePath = static function (float $cx, float $cy, float $rx, float $ry) use ($fmt): string {
            $kx = 0.5522847498 * $rx;
            $ky = 0.5522847498 * $ry;

            return implode(' ', [
                $fmt($cx) . ' ' . $fmt($cy + $ry) . ' m',
                $fmt($cx + $kx) . ' ' . $fmt($cy + $ry) . ' ' . $fmt($cx + $rx) . ' ' . $fmt($cy + $ky) . ' ' . $fmt($cx + $rx) . ' ' . $fmt($cy) . ' c',
                $fmt($cx + $rx) . ' ' . $fmt($cy - $ky) . ' ' . $fmt($cx + $kx) . ' ' . $fmt($cy - $ry) . ' ' . $fmt($cx) . ' ' . $fmt($cy - $ry) . ' c',
                $fmt($cx - $kx) . ' ' . $fmt($cy - $ry) . ' ' . $fmt($cx - $rx) . ' ' . $fmt($cy - $ky) . ' ' . $fmt($cx - $rx) . ' ' . $fmt($cy) . ' c',
                $fmt($cx - $rx) . ' ' . $fmt($cy + $ky) . ' ' . $fmt($cx - $kx) . ' ' . $fmt($cy + $ry) . ' ' . $fmt($cx) . ' ' . $fmt($cy + $ry) . ' c',
                'h',
            ]);
        };

        // Helper: cute vector cat paw print (rotated & scaled cleanly in PDF space)
        $drawPaw = static function (float $cx, float $cy, float $s, float $deg, string $rgb) use ($fmt, $ellipsePath): string {
            $rad = deg2rad($deg);
            $cos = cos($rad);
            $sin = sin($rad);
            $parts = [
                'q ' . $rgb . ' rg',
                $fmt($cos * $s) . ' ' . $fmt($sin * $s) . ' ' . $fmt(-$sin * $s) . ' ' . $fmt($cos * $s) . ' ' . $fmt($cx) . ' ' . $fmt($cy) . ' cm',
                // Main plump bean pad
                '0 4.5 m 7.5 4.5 11.5 -1.0 10.5 -6.5 c 9.6 -10.8 5.4 -11.6 0 -9.8 c -5.4 -11.6 -9.6 -10.8 -10.5 -6.5 c -11.5 -1.0 -7.5 4.5 0 4.5 c h f',
                // 4 rounded toe beans
                $ellipsePath(-11.2, 7.2, 3.6, 4.8) . ' f',
                $ellipsePath(-4.0, 12.2, 3.8, 5.1) . ' f',
                $ellipsePath(4.0, 12.2, 3.8, 5.1) . ' f',
                $ellipsePath(11.2, 7.2, 3.6, 4.8) . ' f',
                'Q',
            ];

            return implode("\n", $parts);
        };

        $ops = [];
        // Clean light-neutral outer page + crisp pure white poster card
        $ops[] = '0.949 0.937 0.922 rg 0 0 841.89 595.28 re f';
        $ops[] = '0.882 0.863 0.839 rg ' . $roundedRect(30.0, 24.0, 785.89, 539.28, 22.0) . ' f';

        // Clip inside single poster card: pure clean white body + orange top header with paw accents ONLY on orange header
        $ops[] = 'q ' . $roundedRect(28.0, 28.0, 785.89, 539.28, 22.0) . ' W n';
        $ops[] = '1 1 1 rg 28 28 785.89 539.28 re f';

        // Top vibrant Meowtopia orange header band with decorative paw prints ONLY here
        $ops[] = '0.918 0.345 0.047 rg 28 478 785.89 90 re f';
        $ops[] = $drawPaw(460.0, 502.0, 1.15, -18.0, '0.953 0.435 0.141');
        $ops[] = $drawPaw(528.0, 540.0, 1.35, 22.0, '0.953 0.435 0.141');
        $ops[] = $drawPaw(596.0, 506.0, 1.50, -24.0, '0.953 0.435 0.141');
        $ops[] = $drawPaw(668.0, 542.0, 1.30, 16.0, '0.953 0.435 0.141');
        $ops[] = $drawPaw(730.0, 504.0, 1.65, -14.0, '0.953 0.435 0.141');
        $ops[] = $drawPaw(786.0, 546.0, 1.25, 24.0, '0.953 0.435 0.141');
        $ops[] = 'Q';

        // Subtle crisp outer border around poster card
        $ops[] = '0.902 0.878 0.851 RG 1.1 w ' . $roundedRect(28.0, 28.0, 785.89, 539.28, 22.0) . ' S';

        // Header left: Full-bleed Meowtopia squircle icon (cropped 1.32x)
        if ($logoBytes !== null) {
            $logoSz = 54.0;
            $logoX = 58.0;
            $logoY = 496.0;
            $drawSz = $logoSz * 1.32;
            $pad = ($drawSz - $logoSz) / 2.0;
            $ops[] = 'q 1 1 1 rg ' . $roundedRect($logoX - 2.0, $logoY - 2.0, $logoSz + 4.0, $logoSz + 4.0, 14.0) . ' f Q';
            $ops[] = 'q ' . $roundedRect($logoX, $logoY, $logoSz, $logoSz, 12.0) . ' W n';
            $ops[] = $fmt($drawSz) . ' 0 0 ' . $fmt($drawSz) . ' ' . $fmt($logoX - $pad) . ' ' . $fmt($logoY - $pad) . ' cm /ImLogo Do Q';
        }
        $ops[] = 'BT /F1 23 Tf 1 1 1 rg 1 0 0 1 128 524 Tm (MEOWTOPIA) Tj ET';
        $ops[] = 'BT /F2 10.5 Tf 1.000 0.929 0.835 rg 1 0 0 1 128 505 Tm (TITIK PAKAN RESMI KAMPUS) Tj ET';

        // ---- LEFT COLUMN: Spot Name (no redundant location repeat), 3 Clear Steps, Plain Typography Manual Code ----
        $codeText = $esc($ascii($spotCode));
        $posterSpotName = self::formatPosterSpotName($spotName);
        $cleanName = $ascii($posterSpotName);
        $nameLines = explode("\n", wordwrap($cleanName, 22, "\n", true));
        $ny = 424.0;
        foreach (array_slice($nameLines, 0, 2) as $line) {
            $ops[] = 'BT /F1 27 Tf 0.110 0.098 0.090 rg 1 0 0 1 58 ' . $fmt($ny) . ' Tm (' . $esc($line) . ') Tj ET';
            $ny -= 33.0;
        }

        // Only show location subtitle if it adds distinct info (not already contained in spot name)
        $cleanLocRaw = trim(preg_replace('/\s*[-·|]\s*Telkom University.*$/i', '', $locationName) ?? $locationName);
        $showLoc = $cleanLocRaw !== ''
            && strcasecmp($cleanLocRaw, 'Telkom University') !== 0
            && strcasecmp($cleanLocRaw, 'Area Kampus') !== 0
            && !str_contains(mb_strtolower($spotName, 'UTF-8'), mb_strtolower($cleanLocRaw, 'UTF-8'));

        $ly = $ny;
        if ($showLoc) {
            $cleanLoc = $ascii($cleanLocRaw);
            $locLines = explode("\n", wordwrap($cleanLoc, 40, "\n", true));
            $ly = $ny - 2.0;
            foreach (array_slice($locLines, 0, 2) as $line) {
                $ops[] = 'BT /F2 12.5 Tf 0.451 0.424 0.396 rg 1 0 0 1 58 ' . $fmt($ly) . ' Tm (' . $esc($line) . ') Tj ET';
                $ly -= 17.0;
            }
        }

        // Subtle divider between Spot title and Steps
        $divY = min(352.0, $ly - 8.0);
        $ops[] = '0.910 0.890 0.867 RG 1 w 58 ' . $fmt($divY) . ' m 428 ' . $fmt($divY) . ' l S';

        // 3 Clear Numbered Steps
        $stepHeadY = $divY - 28.0;
        $ops[] = 'BT /F1 11 Tf 0.918 0.345 0.047 rg 1 0 0 1 58 ' . $fmt($stepHeadY) . ' Tm (CARA MEMBERI PAKAN) Tj ET';

        $steps = [
            ['1', 'Buka aplikasi Meowtopia', 'Pilih menu Pindai QR di halaman utama.'],
            ['2', 'Pindai QR di samping', 'Atau ketik kode manual di bawah.'],
            ['3', 'Beri makan & foto buktinya', 'Ambil foto pakan langsung dari kamera aplikasi.'],
            ['4', 'Dapatkan poin & tukar hadiah', 'Kumpulkan poin untuk ditukar berbagai hadiah menarik.'],
        ];
        $sy = $stepHeadY - 30.0;
        foreach ($steps as [$num, $title, $desc]) {
            $ops[] = '0.918 0.345 0.047 rg ' . $circlePath(72.0, $sy + 4.0, 12.5) . ' f';
            $ops[] = 'BT /F1 12 Tf 1 1 1 rg 1 0 0 1 68.7 ' . $fmt($sy - 0.5) . ' Tm (' . $num . ') Tj ET';
            $ops[] = 'BT /F1 13 Tf 0.110 0.098 0.090 rg 1 0 0 1 96 ' . $fmt($sy + 6.0) . ' Tm (' . $title . ') Tj ET';
            $ops[] = 'BT /F2 10 Tf 0.451 0.424 0.396 rg 1 0 0 1 96 ' . $fmt($sy - 9.0) . ' Tm (' . $desc . ') Tj ET';
            $sy -= 44.0;
        }

        // Plain clean Manual Code section (NO shape/box wrapper)
        $ops[] = '0.910 0.890 0.867 RG 1 w 58 112 m 428 112 l S';
        $ops[] = 'BT /F1 9 Tf 0.522 0.486 0.451 rg 1 0 0 1 58 92 Tm (KODE MANUAL SPOT) Tj ET';
        $ops[] = 'BT /F1 22 Tf 0.110 0.098 0.090 rg 1 0 0 1 58 64 Tm (' . $codeText . ') Tj ET';

        // ---- RIGHT COLUMN: Direct QR Code with Viewfinder Corners + Store Badges ----
        $qrCenterX = 626.0;
        $qrDraw = 244.0;
        $qx = $qrCenterX - ($qrDraw / 2.0);
        $qyBottom = 146.0;
        $qyTop = $qyBottom + $qrDraw;

        // 4 clean orange camera viewfinder corner brackets directly around QR
        $qz = 14.0;
        $bx1 = $qx - $qz;
        $by1 = $qyBottom - $qz;
        $bx2 = $qx + $qrDraw + $qz;
        $by2 = $qyTop + $qz;
        $arm = 26.0;
        $cr = 12.0;

        // Clean plain heading right above QR (tight spacing)
        $ops[] = 'BT /F1 12 Tf 0.918 0.345 0.047 rg 1 0 0 1 ' . $fmt($qrCenterX - 47.0) . ' ' . $fmt($by2 + 12.0) . ' Tm (PINDAI DI SINI) Tj ET';

        $ops[] = 'q 0.918 0.345 0.047 RG 4.0 w 1 J 1 j';
        // Top-left bracket
        $ops[] = $fmt($bx1) . ' ' . $fmt($by2 - $arm) . ' m ' . $fmt($bx1) . ' ' . $fmt($by2 - $cr) . ' l ' . $fmt($bx1) . ' ' . $fmt($by2) . ' ' . $fmt($bx1) . ' ' . $fmt($by2) . ' ' . $fmt($bx1 + $cr) . ' ' . $fmt($by2) . ' c ' . $fmt($bx1 + $arm) . ' ' . $fmt($by2) . ' l S';
        // Top-right bracket
        $ops[] = $fmt($bx2 - $arm) . ' ' . $fmt($by2) . ' m ' . $fmt($bx2 - $cr) . ' ' . $fmt($by2) . ' l ' . $fmt($bx2) . ' ' . $fmt($by2) . ' ' . $fmt($bx2) . ' ' . $fmt($by2) . ' ' . $fmt($bx2) . ' ' . $fmt($by2 - $cr) . ' c ' . $fmt($bx2) . ' ' . $fmt($by2 - $arm) . ' l S';
        // Bottom-left bracket
        $ops[] = $fmt($bx1) . ' ' . $fmt($by1 + $arm) . ' m ' . $fmt($bx1) . ' ' . $fmt($by1 + $cr) . ' l ' . $fmt($bx1) . ' ' . $fmt($by1) . ' ' . $fmt($bx1) . ' ' . $fmt($by1) . ' ' . $fmt($bx1 + $cr) . ' ' . $fmt($by1) . ' c ' . $fmt($bx1 + $arm) . ' ' . $fmt($by1) . ' l S';
        // Bottom-right bracket
        $ops[] = $fmt($bx2 - $arm) . ' ' . $fmt($by1) . ' m ' . $fmt($bx2 - $cr) . ' ' . $fmt($by1) . ' l ' . $fmt($bx2) . ' ' . $fmt($by1) . ' ' . $fmt($bx2) . ' ' . $fmt($by1) . ' ' . $fmt($bx2) . ' ' . $fmt($by1 + $cr) . ' c ' . $fmt($bx2) . ' ' . $fmt($by1 + $arm) . ' l S';
        $ops[] = 'Q';

        // Crisp vector QR matrix directly on clean white poster canvas
        $cell = $qrDraw / $moduleCount;
        $ops[] = 'q 0.110 0.098 0.090 rg';
        for ($r = 0; $r < $moduleCount; $r++) {
            $runStart = null;
            for ($c = 0; $c <= $moduleCount; $c++) {
                $dark = ($c < $moduleCount) && $matrix[$r][$c];
                if ($dark && $runStart === null) {
                    $runStart = $c;
                } elseif (!$dark && $runStart !== null) {
                    $rx = $qx + $runStart * $cell;
                    $ry = $qyTop - ($r + 1) * $cell;
                    $rw = ($c - $runStart) * $cell;
                    $ops[] = $fmt($rx) . ' ' . $fmt($ry) . ' ' . $fmt($rw) . ' ' . $fmt($cell + 0.05) . ' re f';
                    $runStart = null;
                }
            }
        }
        $ops[] = 'Q';

        // Caption beneath QR
        $ops[] = 'BT /F2 10.5 Tf 0.451 0.424 0.396 rg 1 0 0 1 ' . $fmt($qrCenterX - 91.0) . ' ' . $fmt($by1 - 22.0) . ' Tm (Arahkan kamera aplikasi Meowtopia) Tj ET';

        // Google Play & App Store Badges row cleanly aligned beneath QR
        $localPath = static function (string $path, float $ox, float $topY, float $sc) use ($fmt): string {
            preg_match_all('/[MLCZ]|-?\d+(?:\.\d+)?/', $path, $m);
            $toks = $m[0];
            $i = 0;
            $n = count($toks);
            $cmd = '';
            $out = [];
            while ($i < $n) {
                if (ctype_alpha($toks[$i])) {
                    $cmd = $toks[$i++];
                    if ($cmd === 'Z') {
                        $out[] = 'h';
                        continue;
                    }
                }
                if ($cmd === 'M' || $cmd === 'L') {
                    $px = $ox + ((float) $toks[$i++]) * $sc;
                    $py = $topY - ((float) $toks[$i++]) * $sc;
                    $out[] = $fmt($px) . ' ' . $fmt($py) . ($cmd === 'M' ? ' m' : ' l');
                    if ($cmd === 'M') {
                        $cmd = 'L';
                    }
                } elseif ($cmd === 'C') {
                    $p1x = $ox + ((float) $toks[$i++]) * $sc;
                    $p1y = $topY - ((float) $toks[$i++]) * $sc;
                    $p2x = $ox + ((float) $toks[$i++]) * $sc;
                    $p2y = $topY - ((float) $toks[$i++]) * $sc;
                    $p3x = $ox + ((float) $toks[$i++]) * $sc;
                    $p3y = $topY - ((float) $toks[$i++]) * $sc;
                    $out[] = $fmt($p1x) . ' ' . $fmt($p1y) . ' ' . $fmt($p2x) . ' ' . $fmt($p2y) . ' ' . $fmt($p3x) . ' ' . $fmt($p3y) . ' c';
                } else {
                    $i++;
                }
            }

            return implode(' ', $out);
        };

        $badgeH = 38.0;
        $badgeY = 56.0;
        $badgeR = 8.0;
        $gpW = 132.0;
        $asW = 128.0;
        $bGap = 12.0;
        $rowStartX = $qrCenterX - (($gpW + $bGap + $asW) / 2.0);

        // Google Play Badge (clean light pill, 4-color Play triangle without black outline)
        $ops[] = 'q 0.984 0.980 0.976 rg 0.878 0.855 0.827 RG 0.9 w ' . $roundedRect($rowStartX, $badgeY, $gpW, $badgeH, $badgeR) . ' B Q';
        $gpIx = $rowStartX + 10.0;
        $gpIy = $badgeY + $badgeH - 7.5;
        $gpSc = 0.84;
        $ops[] = 'q 0.000 0.765 1.000 rg ' . $localPath('M 1.4 2.0 C 1.0 2.5 0.8 3.2 0.8 4.0 L 0.8 23.0 C 0.8 23.8 1.0 24.5 1.4 25.0 L 13.4 13.5 Z', $gpIx, $gpIy, $gpSc) . ' f Q';
        $ops[] = 'q 0.196 0.733 0.443 rg ' . $localPath('M 1.4 2.0 L 13.4 13.5 L 18.0 9.0 L 3.5 0.9 C 2.6 0.4 1.8 0.9 1.4 2.0 Z', $gpIx, $gpIy, $gpSc) . ' f Q';
        $ops[] = 'q 0.945 0.263 0.212 rg ' . $localPath('M 1.4 25.0 C 1.8 26.1 2.6 26.6 3.5 26.1 L 18.0 18.0 L 13.4 13.5 Z', $gpIx, $gpIy, $gpSc) . ' f Q';
        $ops[] = 'q 1.000 0.784 0.000 rg ' . $localPath('M 18.0 9.0 L 13.4 13.5 L 18.0 18.0 L 23.0 15.2 C 24.3 14.5 24.3 12.5 23.0 11.8 Z', $gpIx, $gpIy, $gpSc) . ' f Q';
        $ops[] = 'BT /F2 6.8 Tf 0.267 0.251 0.235 rg 1 0 0 1 ' . $fmt($rowStartX + 36.0) . ' ' . $fmt($badgeY + 23.5) . ' Tm (GET IT ON) Tj ET';
        $ops[] = 'BT /F1 13 Tf 0.067 0.094 0.153 rg 1 0 0 1 ' . $fmt($rowStartX + 36.0) . ' ' . $fmt($badgeY + 9.5) . ' Tm (Google Play) Tj ET';

        // App Store Badge
        $asX = $rowStartX + $gpW + $bGap;
        $ops[] = 'q 0.984 0.980 0.976 rg 0.878 0.855 0.827 RG 0.9 w ' . $roundedRect($asX, $badgeY, $asW, $badgeH, $badgeR) . ' B Q';
        $apIx = $asX + 10.0;
        $apIy = $badgeY + $badgeH - 7.5;
        $apSc = 0.98;
        $ops[] = 'q 0.067 0.094 0.153 rg';
        $ops[] = $localPath('M 12.6 2.2 C 13.5 1.1 14.1 0 13.9 0 C 12.8 0.1 11.4 0.8 10.6 1.8 C 9.9 2.6 9.3 3.9 9.5 5.1 C 10.7 5.2 11.9 4.5 12.6 3.5 Z', $apIx, $apIy, $apSc) . ' f';
        $ops[] = $localPath('M 16.4 12.6 C 16.4 10.2 18.4 9.0 18.5 8.9 C 17.4 7.2 15.6 7.0 15.0 6.9 C 13.5 6.8 12.1 7.8 11.4 7.8 C 10.6 7.8 9.5 6.9 8.3 7.0 C 6.7 7.0 5.3 7.9 4.5 9.3 C 2.8 12.2 4.1 16.5 5.7 18.8 C 6.5 20.0 7.4 21.3 8.7 21.2 C 9.9 21.2 10.4 20.4 11.9 20.4 C 13.3 20.4 13.8 21.2 15.1 21.2 C 16.4 21.2 17.2 20.0 18.0 18.9 C 18.9 17.5 19.3 16.2 19.3 16.1 C 19.3 16.1 16.4 15.0 16.4 12.6 Z', $apIx, $apIy, $apSc) . ' f';
        $ops[] = 'Q';
        $ops[] = 'BT /F2 6.8 Tf 0.267 0.251 0.235 rg 1 0 0 1 ' . $fmt($asX + 35.0) . ' ' . $fmt($badgeY + 23.5) . ' Tm (Download on the) Tj ET';
        $ops[] = 'BT /F1 13.2 Tf 0.067 0.094 0.153 rg 1 0 0 1 ' . $fmt($asX + 35.0) . ' ' . $fmt($badgeY + 9.5) . ' Tm (App Store) Tj ET';

        $stream = implode("\n", $ops) . "\n";

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $xObj = $logoBytes !== null ? ' /XObject << /ImLogo 7 0 R >>' : '';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $fmt($pageW) . ' ' . $fmt($pageH) . '] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>' . $xObj . ' >> /Contents 6 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $compressed = gzcompress($stream, 6);
        $objects[6] = $compressed !== false
            ? '<< /Length ' . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream"
            : '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        if ($logoBytes !== null) {
            $objects[7] = '<< /Type /XObject /Subtype /Image /Width ' . $logoW . ' /Height ' . $logoH . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logoBytes) . " >>\nstream\n" . $logoBytes . "\nendstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
