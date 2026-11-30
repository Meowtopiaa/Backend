<?php

namespace App\Modules\FeedingSpot\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Layanan analisis metadata EXIF (R8 TIME_MISMATCH) dan 64-bit Perceptual Hash (R7 PHOTO_SIMILAR)
 * secara zero-dependency agar tetap berjalan stabil meski ext-gd tidak terpasang.
 */
class ImageForensicsService
{
    private const NIBBLE_BITS = [
        '0' => 0, '1' => 1, '2' => 1, '3' => 2,
        '4' => 1, '5' => 2, '6' => 2, '7' => 3,
        '8' => 1, '9' => 2, 'a' => 2, 'b' => 3,
        'c' => 2, 'd' => 3, 'e' => 3, 'f' => 4,
    ];

    /**
     * Resolve absolute path file media di disk lokal (jika ada).
     */
    public function resolveLocalPath(?object $mediaRow): ?string
    {
        if (!$mediaRow || empty($mediaRow->path)) {
            return null;
        }

        $diskName = !empty($mediaRow->disk) ? (string) $mediaRow->disk : config('filesystems.default', 'local');
        try {
            $disk = Storage::disk($diskName);
            if (!$disk->exists($mediaRow->path)) {
                return null;
            }
            $absPath = $disk->path($mediaRow->path);

            return is_file($absPath) ? $absPath : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ekstrak timestamp pengambilan foto EXIF (DateTimeOriginal / DateTimeDigitized / DateTime).
     * Mengembalikan Carbon (WIB) jika EXIF valid tersedia, atau null jika tidak ada EXIF.
     */
    public function extractExifTimestamp(string $filePath): ?Carbon
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $rawDate = null;

        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($filePath, 'EXIF,IFD0', true);
            if (is_array($exif)) {
                $candidates = [
                    $exif['EXIF']['DateTimeOriginal'] ?? null,
                    $exif['EXIF']['DateTimeDigitized'] ?? null,
                    $exif['IFD0']['DateTime'] ?? null,
                    $exif['DateTimeOriginal'] ?? null,
                    $exif['DateTime'] ?? null,
                ];
                foreach ($candidates as $cand) {
                    if (is_string($cand) && preg_match('/^\d{4}:\d{2}:\d{2}\s+\d{2}:\d{2}:\d{2}$/', trim($cand))) {
                        $rawDate = trim($cand);
                        break;
                    }
                }
            }
        }

        // Pure-PHP fallback: baca segmen APP1 EXIF di JPEG bila ext-exif tidak aktif
        if ($rawDate === null) {
            $rawDate = $this->extractExifDateFromJpegBytes($filePath);
        }

        if ($rawDate === null) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y:m:d H:i:s', $rawDate, 'Asia/Jakarta');

            return $parsed ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Hitung 64-bit Perceptual Hash (16 karakter hex) untuk deteksi foto mirip (R7 PHOTO_SIMILAR).
     */
    public function computePerceptualHash(string $filePath): ?string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $bytes = @file_get_contents($filePath);
        if ($bytes === false || strlen($bytes) < 24) {
            return null;
        }

        // 1. Jika ext-gd tersedia, gunakan dHash 9x8 untuk semua format gambar
        if (function_exists('imagecreatefromstring')) {
            $gdHash = $this->computeGdDHash($bytes);
            if ($gdHash !== null) {
                return $gdHash;
            }
        }

        // 2. Pure-PHP PNG decoder (menggunakan ext-zlib bawaan PHP) -> true 9x8 visual dHash
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            $pngHash = $this->computePngDHash($bytes);
            if ($pngHash !== null) {
                return $pngHash;
            }
        }

        // 3. Pure-PHP BMP decoder -> true 9x8 visual dHash
        if (str_starts_with($bytes, 'BM')) {
            $bmpHash = $this->computeBmpDHash($bytes);
            if ($bmpHash !== null) {
                return $bmpHash;
            }
        }

        // 4. Pure-PHP JPEG metadata-stripped structural 64-bit hash (tahan perubahan EXIF/header)
        if (str_starts_with($bytes, "\xFF\xD8")) {
            return $this->computeJpegStructuralHash($bytes);
        }

        return null;
    }

    /**
     * Hitung jarak Hamming (0..64) antara dua hash 64-bit (16 karakter hex).
     */
    public function hammingDistance(string $hashA, string $hashB): int
    {
        $a = strtolower(trim($hashA));
        $b = strtolower(trim($hashB));

        if (strlen($a) !== 16 || strlen($b) !== 16 || !ctype_xdigit($a) || !ctype_xdigit($b)) {
            return 64;
        }

        $distance = 0;
        for ($i = 0; $i < 16; $i++) {
            $xor = hexdec($a[$i]) ^ hexdec($b[$i]);
            $distance += self::NIBBLE_BITS[dechex($xor)] ?? 0;
        }

        return $distance;
    }

    private function extractExifDateFromJpegBytes(string $filePath): ?string
    {
        $fh = @fopen($filePath, 'rb');
        if (!$fh) {
            return null;
        }
        $head = fread($fh, 65536);
        fclose($fh);

        if (!is_string($head) || !str_starts_with($head, "\xFF\xD8")) {
            return null;
        }

        // Cari segmen APP1 Exif (0xFFE1 + len + "Exif\0\0")
        $pos = strpos($head, "Exif\x00\x00");
        if ($pos === false) {
            return null;
        }

        $exifChunk = substr($head, $pos, 16384);
        if (preg_match('/(20\d{2}:[01]\d:[0-3]\d [0-2]\d:[0-5]\d:[0-5]\d)/', $exifChunk, $m)) {
            return $m[1];
        }

        return null;
    }

    private function computeGdDHash(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 2 || $h < 2) {
            imagedestroy($img);

            return null;
        }

        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, $w, $h);
        imagedestroy($img);

        $grid = [];
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 9; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $grid[$y][$x] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
            }
        }
        imagedestroy($small);

        return $this->gridToDHash($grid);
    }

    private function computePngDHash(string $bytes): ?string
    {
        $len = strlen($bytes);
        $offset = 8;
        $width = 0;
        $height = 0;
        $bitDepth = 0;
        $colorType = 0;
        $palette = [];
        $idat = '';

        while ($offset + 12 <= $len) {
            $chunkLen = unpack('N', substr($bytes, $offset, 4))[1];
            $type = substr($bytes, $offset + 4, 4);
            $dataStart = $offset + 8;
            if ($dataStart + $chunkLen + 4 > $len) {
                break;
            }
            $chunkData = substr($bytes, $dataStart, $chunkLen);
            $offset = $dataStart + $chunkLen + 4;

            if ($type === 'IHDR' && $chunkLen >= 13) {
                $hdr = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccomp/Cfilter/Cinterlace', $chunkData);
                $width = (int) $hdr['width'];
                $height = (int) $hdr['height'];
                $bitDepth = (int) $hdr['depth'];
                $colorType = (int) $hdr['color'];
                if ($hdr['interlace'] !== 0 || $bitDepth !== 8 || $width < 2 || $height < 2 || $width > 4096 || $height > 4096) {
                    return null;
                }
            } elseif ($type === 'PLTE') {
                $entries = intdiv(strlen($chunkData), 3);
                for ($i = 0; $i < $entries; $i++) {
                    $r = ord($chunkData[$i * 3]);
                    $g = ord($chunkData[$i * 3 + 1]);
                    $b = ord($chunkData[$i * 3 + 2]);
                    $palette[$i] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                }
            } elseif ($type === 'IDAT') {
                $idat .= $chunkData;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($width < 2 || $height < 2 || $idat === '') {
            return null;
        }

        $bpp = match ($colorType) {
            0 => 1, // Grayscale
            2 => 3, // RGB
            3 => 1, // Indexed palette
            4 => 2, // Grayscale + Alpha
            6 => 4, // RGBA
            default => 0,
        };
        if ($bpp === 0) {
            return null;
        }

        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return null;
        }

        $stride = $width * $bpp;
        if (strlen($raw) < ($stride + 1) * $height) {
            return null;
        }

        // Unfilter PNG scanlines & downsample into 9x8 bucket averages
        $sums = array_fill(0, 8, array_fill(0, 9, 0.0));
        $counts = array_fill(0, 8, array_fill(0, 9, 0));
        $prevRow = array_fill(0, $stride, 0);

        for ($y = 0; $y < $height; $y++) {
            $rowPos = $y * ($stride + 1);
            $filterType = ord($raw[$rowPos]);
            $curRow = array_fill(0, $stride, 0);

            for ($i = 0; $i < $stride; $i++) {
                $val = ord($raw[$rowPos + 1 + $i]);
                $left = $i >= $bpp ? $curRow[$i - $bpp] : 0;
                $up = $prevRow[$i];
                $upLeft = $i >= $bpp ? $prevRow[$i - $bpp] : 0;

                $recon = match ($filterType) {
                    0 => $val,
                    1 => ($val + $left) & 0xFF,
                    2 => ($val + $up) & 0xFF,
                    3 => ($val + (($left + $up) >> 1)) & 0xFF,
                    4 => ($val + $this->paeth($left, $up, $upLeft)) & 0xFF,
                    default => $val,
                };
                $curRow[$i] = $recon;
            }

            $by = min(7, intdiv($y * 8, $height));
            for ($x = 0; $x < $width; $x++) {
                $p = $x * $bpp;
                $lum = match ($colorType) {
                    0, 4 => (float) $curRow[$p],
                    3 => (float) ($palette[$curRow[$p]] ?? 0.0),
                    default => 0.299 * $curRow[$p] + 0.587 * $curRow[$p + 1] + 0.114 * $curRow[$p + 2],
                };
                $bx = min(8, intdiv($x * 9, $width));
                $sums[$by][$bx] += $lum;
                $counts[$by][$bx]++;
            }

            $prevRow = $curRow;
        }

        $grid = [];
        for ($by = 0; $by < 8; $by++) {
            for ($bx = 0; $bx < 9; $bx++) {
                $grid[$by][$bx] = $counts[$by][$bx] > 0 ? ($sums[$by][$bx] / $counts[$by][$bx]) : 0.0;
            }
        }

        return $this->gridToDHash($grid);
    }

    private function computeBmpDHash(string $bytes): ?string
    {
        if (strlen($bytes) < 54) {
            return null;
        }
        $pixelOffset = unpack('V', substr($bytes, 10, 4))[1];
        $width = unpack('l', substr($bytes, 18, 4))[1];
        $rawHeight = unpack('l', substr($bytes, 22, 4))[1];
        $bppBits = unpack('v', substr($bytes, 28, 2))[1];
        $compression = unpack('V', substr($bytes, 30, 4))[1];

        $height = abs($rawHeight);
        $topDown = $rawHeight < 0;
        if ($compression !== 0 || !in_array($bppBits, [24, 32], true) || $width < 2 || $height < 2) {
            return null;
        }

        $bpp = intdiv($bppBits, 8);
        $rowStride = (int) (ceil(($width * $bpp) / 4) * 4);
        if ($pixelOffset + $rowStride * $height > strlen($bytes)) {
            return null;
        }

        $sums = array_fill(0, 8, array_fill(0, 9, 0.0));
        $counts = array_fill(0, 8, array_fill(0, 9, 0));

        for ($row = 0; $row < $height; $row++) {
            $y = $topDown ? $row : ($height - 1 - $row);
            $by = min(7, intdiv($y * 8, $height));
            $base = $pixelOffset + $row * $rowStride;

            for ($x = 0; $x < $width; $x++) {
                $p = $base + $x * $bpp;
                $b = ord($bytes[$p]);
                $g = ord($bytes[$p + 1]);
                $r = ord($bytes[$p + 2]);
                $bx = min(8, intdiv($x * 9, $width));
                $sums[$by][$bx] += 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $counts[$by][$bx]++;
            }
        }

        $grid = [];
        for ($by = 0; $by < 8; $by++) {
            for ($bx = 0; $bx < 9; $bx++) {
                $grid[$by][$bx] = $counts[$by][$bx] > 0 ? ($sums[$by][$bx] / $counts[$by][$bx]) : 0.0;
            }
        }

        return $this->gridToDHash($grid);
    }

    /**
     * Ekstrak body entropy-coded JPEG (bebas header/EXIF) lalu hasilkan 64-bit structural difference hash.
     */
    private function computeJpegStructuralHash(string $bytes): ?string
    {
        $len = strlen($bytes);
        $i = 2;
        $scanStart = null;

        while ($i + 4 <= $len) {
            if (ord($bytes[$i]) !== 0xFF) {
                break;
            }
            while ($i < $len && ord($bytes[$i]) === 0xFF) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            $marker = ord($bytes[$i++]);

            if ($marker === 0xD9) {
                break;
            }
            if ($marker === 0xDA) { // SOS - Start of Scan
                if ($i + 2 > $len) {
                    break;
                }
                $segLen = unpack('n', substr($bytes, $i, 2))[1];
                $scanStart = $i + $segLen;
                break;
            }
            if ($marker >= 0xD0 && $marker <= 0xD8) {
                continue;
            }
            if ($i + 2 > $len) {
                break;
            }
            $segLen = unpack('n', substr($bytes, $i, 2))[1];
            if ($segLen < 2) {
                break;
            }
            $i += $segLen;
        }

        $body = ($scanStart !== null && $scanStart < $len) ? substr($bytes, $scanStart) : $bytes;
        if (str_ends_with($body, "\xFF\xD9")) {
            $body = substr($body, 0, -2);
        }

        $bodyLen = strlen($body);
        if ($bodyLen < 16) {
            return null;
        }

        // Hitung 65 window energi yang merata sepanjang entropy body, lalu bandingkan window bersebelahan
        $bins = 65;
        $energies = [];
        for ($b = 0; $b < $bins; $b++) {
            $start = (int) floor(($b * $bodyLen) / $bins);
            $end = (int) floor((($b + 1) * $bodyLen) / $bins);
            if ($end <= $start) {
                $end = min($bodyLen, $start + 1);
            }
            $sum = 0;
            $cnt = 0;
            $step = max(1, intdiv($end - $start, 128));
            for ($p = $start; $p < $end; $p += $step) {
                $sum += ord($body[$p]);
                $cnt++;
            }
            $energies[$b] = $cnt > 0 ? ($sum / $cnt) : 0.0;
        }

        $hex = '';
        $nibble = 0;
        $bitPos = 3;
        for ($b = 0; $b < 64; $b++) {
            if ($energies[$b] >= $energies[$b + 1]) {
                $nibble |= (1 << $bitPos);
            }
            $bitPos--;
            if ($bitPos < 0) {
                $hex .= dechex($nibble);
                $nibble = 0;
                $bitPos = 3;
            }
        }

        return $hex;
    }

    /**
     * @param  array<int, array<int, float>>  $grid  8x9 grayscale matrix
     */
    private function gridToDHash(array $grid): string
    {
        $hex = '';
        $nibble = 0;
        $bitPos = 3;

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                if (($grid[$y][$x] ?? 0.0) > ($grid[$y][$x + 1] ?? 0.0)) {
                    $nibble |= (1 << $bitPos);
                }
                $bitPos--;
                if ($bitPos < 0) {
                    $hex .= dechex($nibble);
                    $nibble = 0;
                    $bitPos = 3;
                }
            }
        }

        return $hex;
    }

    private function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        if ($pa <= $pb && $pa <= $pc) {
            return $a;
        }

        return $pb <= $pc ? $b : $c;
    }
}
