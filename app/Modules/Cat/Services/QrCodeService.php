<?php

namespace App\Modules\Cat\Services;

use App\Modules\Cat\Models\Cat;
use App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService;
use Illuminate\Support\Str;

class QrCodeService
{
    /**
     * Exact cat-head clear acrylic outer contour (400 x 430 coordinate space).
     */
    private const ACRYLIC_OUTER_CUT_PATH = 'M 164 68 C 164 34 176 14 200 14 C 224 14 236 34 236 68 C 266 70 292 48 320 52 C 348 56 364 88 360 140 C 382 178 390 226 382 276 C 368 356 296 410 200 410 C 104 410 32 356 18 276 C 10 226 18 178 40 140 C 36 88 52 56 80 52 C 108 48 134 70 164 68 Z';

    /**
     * Printed inner enamel face inset inside the clear acrylic border.
     */
    private const ACRYLIC_INNER_BODY_PATH = 'M 162 84 C 186 78 214 78 238 84 C 268 84 292 62 316 66 C 338 70 350 96 346 146 C 368 182 374 226 368 270 C 354 342 288 394 200 394 C 112 394 46 342 32 270 C 26 226 32 182 54 146 C 50 96 62 70 84 66 C 108 62 132 84 162 84 Z';

    /**
     * Calico orange patches & ear paths shared identically between SVG and Landscape PDF.
     */
    private const PATCH_TOP_LEFT_MAIN = 'M 20 60 L 188 60 C 182 88 156 132 114 166 C 82 192 50 206 20 212 Z';
    private const PATCH_TOP_LEFT_HIGHLIGHT = 'M 20 60 L 138 60 C 122 92 94 128 58 156 C 42 168 28 176 20 180 Z';
    private const PATCH_BOTTOM_LEFT_MAIN = 'M 20 278 C 68 288 112 318 148 358 C 168 380 186 392 206 404 L 20 404 Z';
    private const PATCH_BOTTOM_LEFT_LIGHT = 'M 20 306 C 60 316 98 340 128 372 C 144 388 160 396 178 404 L 20 404 Z';
    private const PATCH_BOTTOM_RIGHT_MAIN = 'M 382 288 C 344 306 308 334 272 364 C 252 380 234 394 216 404 L 382 404 Z';
    private const PATCH_BOTTOM_RIGHT_LIGHT = 'M 382 314 C 350 328 320 350 288 376 C 272 388 258 396 242 404 L 382 404 Z';

    private const EAR_LEFT_WHITE = 'M 62 158 C 56 154 56 146 58 138 L 72 90 C 76 78 88 76 98 82 L 136 108 C 144 114 142 124 134 128 L 70 158 Z';
    private const EAR_LEFT_PINK = 'M 74 146 L 84 104 C 86 96 94 96 100 100 L 122 116 C 126 119 126 124 120 128 L 78 148 Z';
    private const EAR_RIGHT_WHITE = 'M 338 158 C 344 154 344 146 342 138 L 328 90 C 324 78 312 76 302 82 L 264 108 C 256 114 258 124 266 128 L 330 158 Z';
    private const EAR_RIGHT_PINK = 'M 326 146 L 316 104 C 314 96 306 96 300 100 L 278 116 C 274 119 274 124 280 128 L 322 148 Z';

    private const WHISKER_L1 = 'M 64 230 Q 84 235 102 242';
    private const WHISKER_L2 = 'M 62 268 Q 82 260 102 258';
    private const WHISKER_R1 = 'M 336 230 Q 316 235 298 242';
    private const WHISKER_R2 = 'M 338 268 Q 318 260 298 258';

    public function __construct(
        private readonly FeedingSpotQrCodeService $matrixEncoder,
    ) {}

    /**
     * Generate 32-character random token for a cat collar.
     * Raw QR string in the collar tag is: MTP1.C.<token>
     */
    public function generateToken(): string
    {
        return Str::random(32);
    }

    /**
     * Format full QR payload string (PRD Bagian 2 & 4.2: MTP1.C.<token>).
     */
    public function formatQrPayload(string $token): string
    {
        $clean = trim($token);
        if (str_starts_with($clean, 'MTP1.C.')) {
            return $clean;
        }

        return 'MTP1.C.' . $clean;
    }

    /**
     * Parse raw QR content. Returns the token if valid, null otherwise.
     */
    public function parseCatQr(string $qrContent): ?string
    {
        $parts = explode('.', trim($qrContent));
        if (count($parts) === 3 && $parts[0] === 'MTP1' && $parts[1] === 'C' && $parts[2] !== '') {
            return $parts[2];
        }

        return null;
    }

    /**
     * Render raw QR vector SVG (ISO/IEC 18004) for cat collar payload.
     */
    public function renderQrSvg(
        string $payload,
        int $sizePx = 220,
        int $marginModules = 2,
        string $darkColor = '#231710',
        string $lightColor = '#FFFFFF'
    ): string {
        return $this->matrixEncoder->renderSvg(
            $this->formatQrPayload($payload),
            $sizePx,
            $marginModules,
            $darkColor,
            $lightColor
        );
    }

    /**
     * Render raw QR PNG binary (ISO/IEC 18004) for direct download.
     */
    public function renderQrPng(string $payload, int $scale = 10, int $marginModules = 4): string
    {
        return $this->matrixEncoder->renderPng(
            $this->formatQrPayload($payload),
            $scale,
            $marginModules
        );
    }

    /**
     * Build a reference-accurate SVG for the FRONT face of the
     * Meowtopia cat-head acrylic collar tag (clean name + compact QR + whiskers, NO Cat ID).
     */
    public function renderAcrylicFrontSvg(Cat $cat, string $token, bool $showCutline = false): string
    {
        $payload = $this->formatQrPayload($token);
        $matrix = $this->matrixEncoder->generateMatrix($payload);
        $moduleCount = count($matrix);
        $qrPath = $this->buildQrPathData($matrix);

        // Compact, balanced QR matching the reference photo (122x122 centered between whiskers)
        $qrBoxSize = 122.0;
        $qrX = 139.0;
        $qrY = 198.0;
        $qrScale = $qrBoxSize / $moduleCount;

        $displayName = htmlspecialchars(mb_strimwidth($cat->name, 0, 14, '…'), ENT_QUOTES, 'UTF-8');
        $clipSuffix = htmlspecialchars(preg_replace('/[^A-Za-z0-9]/', '', $cat->id ?: $cat->unique_code) ?: 'cat', ENT_QUOTES, 'UTF-8');
        $escapedPayload = htmlspecialchars($payload, ENT_QUOTES, 'UTF-8');

        $nameFontSize = mb_strlen($cat->name) > 10 ? 36 : (mb_strlen($cat->name) > 7 ? 40 : 44);

        $cutline = $showCutline
            ? '<path d="' . self::ACRYLIC_OUTER_CUT_PATH . '" fill="none" stroke="#CBD5E1" stroke-width="1.5" stroke-dasharray="6 4"/>'
            : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 430" width="400" height="430" role="img" aria-label="Tag Akrilik Depan {$displayName} ({$escapedPayload})">
  <defs>
    <clipPath id="catTagClipFront-{$clipSuffix}">
      <path d="{$this->innerBodyPath()}"/>
    </clipPath>
    <linearGradient id="calicoOrangeA-{$clipSuffix}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FB923C"/>
      <stop offset="55%" stop-color="#F97316"/>
      <stop offset="100%" stop-color="#EA580C"/>
    </linearGradient>
    <linearGradient id="calicoOrangeB-{$clipSuffix}" x1="0%" y1="100%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#EA580C"/>
      <stop offset="65%" stop-color="#F97316"/>
      <stop offset="100%" stop-color="#FDBA74"/>
    </linearGradient>
  </defs>

  <!-- Clear acrylic outer shell -->
  <path d="{$this->outerContourPath()}" fill="#FAF8F6" fill-opacity="0.96" stroke="#DDD5CE" stroke-width="3"/>
  <path d="{$this->outerContourPath()}" fill="none" stroke="#FFFFFF" stroke-width="1.2" transform="translate(0, 1)"/>
  {$cutline}

  <!-- Keyring punch hole -->
  <circle cx="200" cy="46" r="15" fill="#F1ECE7" stroke="#D1C7BE" stroke-width="2.4"/>

  <!-- Printable acrylic inner face -->
  <g clip-path="url(#catTagClipFront-{$clipSuffix})">
    <rect x="0" y="0" width="400" height="430" fill="#FFFDF8"/>

    <!-- Calico orange accents matching reference photo (left ear + bottom waves only) -->
    <path d="{$this->patchTopLeftMain()}" fill="url(#calicoOrangeA-{$clipSuffix})"/>
    <path d="{$this->patchTopLeftHighlight()}" fill="#FDBA74" fill-opacity="0.34"/>
    <path d="{$this->patchBottomLeftMain()}" fill="url(#calicoOrangeB-{$clipSuffix})"/>
    <path d="{$this->patchBottomLeftLight()}" fill="#FDBA74" fill-opacity="0.28"/>
    <path d="{$this->patchBottomRightMain()}" fill="url(#calicoOrangeA-{$clipSuffix})"/>
    <path d="{$this->patchBottomRightLight()}" fill="#FDBA74" fill-opacity="0.25"/>

    <!-- Rounded inner ears (white outer rim + coral-peach triangle) -->
    <path d="{$this->earLeftWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earLeftPink()}" fill="#FA9A85"/>
    <path d="{$this->earRightWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earRightPink()}" fill="#FA9A85"/>

    <!-- Curved cute whiskers flanking QR -->
    <g fill="none" stroke="#5C2E14" stroke-width="6.5" stroke-linecap="round">
      <path d="{$this->whiskerL1()}"/>
      <path d="{$this->whiskerL2()}"/>
      <path d="{$this->whiskerR1()}"/>
      <path d="{$this->whiskerR2()}"/>
    </g>

    <!-- Cat Name (NO Cat ID on front face) -->
    <text x="200" y="176" text-anchor="middle" font-family="'Fredoka', 'Nunito', 'Arial Rounded MT Bold', 'Segoe UI', sans-serif" font-size="{$nameFontSize}" font-weight="700" fill="#5C2E14" letter-spacing="-0.4">{$displayName}</text>

    <!-- Compact centered QR Code directly on clean cream face -->
    <g transform="translate({$qrX}, {$qrY}) scale({$qrScale})" shape-rendering="crispEdges">
      <path d="{$qrPath}" fill="#231710"/>
    </g>
  </g>

  <!-- Subtle inner acrylic seam -->
  <path d="{$this->innerBodyPath()}" fill="none" stroke="#EFE6DD" stroke-width="1.8"/>
</svg>
SVG;
    }

    /**
     * Build a reference-accurate SVG for the BACK face of the
     * Meowtopia cat-head acrylic collar tag (Logo + Meowtopia + Google Play & App Store badges).
     */
    public function renderAcrylicBackSvg(?string $logoDataUri = null, bool $showCutline = false): string
    {
        $cutline = $showCutline
            ? '<path d="' . self::ACRYLIC_OUTER_CUT_PATH . '" fill="none" stroke="#CBD5E1" stroke-width="1.5" stroke-dasharray="6 4"/>'
            : '';

        $logoBlock = $logoDataUri
            ? '<image href="' . htmlspecialchars($logoDataUri, ENT_QUOTES, 'UTF-8') . '" x="148" y="126" width="104" height="104" clip-path="url(#meowLogoRounded)" preserveAspectRatio="xMidYMid slice"/>'
            : '<rect x="148" y="126" width="104" height="104" rx="24" fill="#EA580C"/><circle cx="200" cy="180" r="30" fill="#FFFDF8"/><path d="M172,166 L178,142 L196,158 Z M228,166 L222,142 L204,158 Z" fill="#FFFDF8"/><circle cx="189" cy="176" r="3.8" fill="#5C2E14"/><circle cx="211" cy="176" r="3.8" fill="#5C2E14"/><path d="M193,186 Q200,192 207,186" fill="none" stroke="#5C2E14" stroke-width="3.2" stroke-linecap="round"/>';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 430" width="400" height="430" role="img" aria-label="Tag Akrilik Belakang Meowtopia">
  <defs>
    <clipPath id="catTagClipBack">
      <path d="{$this->innerBodyPath()}"/>
    </clipPath>
    <clipPath id="meowLogoRounded">
      <rect x="148" y="126" width="104" height="104" rx="24"/>
    </clipPath>
    <linearGradient id="calicoOrangeBackA" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FB923C"/>
      <stop offset="55%" stop-color="#F97316"/>
      <stop offset="100%" stop-color="#EA580C"/>
    </linearGradient>
    <linearGradient id="calicoOrangeBackB" x1="0%" y1="100%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#EA580C"/>
      <stop offset="65%" stop-color="#F97316"/>
      <stop offset="100%" stop-color="#FDBA74"/>
    </linearGradient>
    <filter id="badgeSoftShadow" x="-10%" y="-10%" width="120%" height="130%">
      <feDropShadow dx="0" dy="2" stdDeviation="2.5" flood-color="#5C2E14" flood-opacity="0.10"/>
    </filter>
  </defs>

  <!-- Clear acrylic outer shell -->
  <path d="{$this->outerContourPath()}" fill="#FAF8F6" fill-opacity="0.96" stroke="#DDD5CE" stroke-width="3"/>
  {$cutline}

  <!-- Keyring punch hole -->
  <circle cx="200" cy="46" r="15" fill="#F1ECE7" stroke="#D1C7BE" stroke-width="2.4"/>

  <g clip-path="url(#catTagClipBack)">
    <rect x="0" y="0" width="400" height="430" fill="#FFFDF8"/>

    <!-- Matching calico orange accents (left ear + bottom waves only) -->
    <path d="{$this->patchTopLeftMain()}" fill="url(#calicoOrangeBackA)"/>
    <path d="{$this->patchTopLeftHighlight()}" fill="#FDBA74" fill-opacity="0.34"/>
    <path d="{$this->patchBottomLeftMain()}" fill="url(#calicoOrangeBackB)"/>
    <path d="{$this->patchBottomLeftLight()}" fill="#FDBA74" fill-opacity="0.28"/>
    <path d="{$this->patchBottomRightMain()}" fill="url(#calicoOrangeBackA)"/>
    <path d="{$this->patchBottomRightLight()}" fill="#FDBA74" fill-opacity="0.25"/>

    <!-- Rounded inner ears -->
    <path d="{$this->earLeftWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earLeftPink()}" fill="#FA9A85"/>
    <path d="{$this->earRightWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earRightPink()}" fill="#FA9A85"/>

    <!-- App Logo Squircle -->
    <rect x="148" y="126" width="104" height="104" rx="24" fill="#FFF7ED" filter="url(#badgeSoftShadow)"/>
    {$logoBlock}

    <!-- Brand Wordmark -->
    <text x="200" y="268" text-anchor="middle" font-family="'Fredoka', 'Nunito', 'Arial Rounded MT Bold', 'Segoe UI', sans-serif" font-size="31" font-weight="700" fill="#5C2E14" letter-spacing="-0.3">Meowtopia</text>

    <!-- Store Badges Row (matching reference photo) -->
    <g transform="translate(68, 286)" filter="url(#badgeSoftShadow)">
      <!-- Google Play Badge -->
      <rect x="0" y="0" width="126" height="38" rx="9" fill="#FFFFFF" stroke="#ECE4DC" stroke-width="1"/>
      <g transform="translate(10, 8)">
        <polygon points="1,1 1,21 11,11" fill="#4285F4"/>
        <polygon points="1,1 15,8.5 11,11" fill="#34A853"/>
        <polygon points="1,21 11,11 15,13.5" fill="#EA4335"/>
        <polygon points="15,8.5 19.5,11 15,13.5 11,11" fill="#FBBC05"/>
      </g>
      <text x="36" y="15" font-family="Inter, Arial, sans-serif" font-size="7" font-weight="700" fill="#44403C" letter-spacing="0.2">GET IT ON</text>
      <text x="36" y="28" font-family="Inter, Arial, sans-serif" font-size="11.5" font-weight="700" fill="#1C1917">Google Play</text>

      <!-- App Store Badge -->
      <rect x="138" y="0" width="126" height="38" rx="9" fill="#FFFFFF" stroke="#ECE4DC" stroke-width="1"/>
      <g transform="translate(148, 7) scale(0.92)" fill="#1C1917">
        <path d="M12.6 2.2 C13.5 1.1 14.1 0 13.9 0 C12.8 0.1 11.4 0.8 10.6 1.8 C9.9 2.6 9.3 3.9 9.5 5.1 C10.7 5.2 11.9 4.5 12.6 3.5 Z"/>
        <path d="M16.4 12.6 C16.4 10.2 18.4 9.0 18.5 8.9 C17.4 7.2 15.6 7.0 15.0 6.9 C13.5 6.8 12.1 7.8 11.4 7.8 C10.6 7.8 9.5 6.9 8.3 7.0 C6.7 7.0 5.3 7.9 4.5 9.3 C2.8 12.2 4.1 16.5 5.7 18.8 C6.5 20.0 7.4 21.3 8.7 21.2 C9.9 21.2 10.4 20.4 11.9 20.4 C13.3 20.4 13.8 21.2 15.1 21.2 C16.4 21.2 17.2 20.0 18.0 18.9 C18.9 17.5 19.3 16.2 19.3 16.1 C19.3 16.1 16.4 15.0 16.4 12.6 Z"/>
      </g>
      <text x="174" y="15" font-family="Inter, Arial, sans-serif" font-size="6.8" font-weight="600" fill="#44403C">Download on the</text>
      <text x="174" y="28" font-family="Inter, Arial, sans-serif" font-size="11.5" font-weight="700" fill="#1C1917">App Store</text>
    </g>
  </g>

  <path d="{$this->innerBodyPath()}" fill="none" stroke="#EFE6DD" stroke-width="1.8"/>
</svg>
SVG;
    }

    /**
     * Render a crisp, print-ready A4 LANDSCAPE Vector PDF (297mm x 210mm = 841.89 x 595.28 pt)
     * featuring BOTH Front and Back acrylic collar tag designs side-by-side at large, spacious scale.
     */
    public function renderAcrylicPdf(Cat $cat, string $token, ?string $logoPath = null): string
    {
        $payload = $this->formatQrPayload($token);
        $matrix = $this->matrixEncoder->generateMatrix($payload);

        $pageW = 841.89;
        $pageH = 595.28;

        // Large spacious placement: each tag = 348 x 374 pt (~123 x 132 mm)
        $scale = 0.87;
        $tagW = 400.0 * $scale;
        $tagH = 430.0 * $scale;
        $gap = 46.0;
        $startX = ($pageW - ($tagW * 2 + $gap)) / 2.0;
        $frontOx = $startX;
        $backOx = $startX + $tagW + $gap;
        $tagOy = 104.0;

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

        $ops = [];

        // Clean pure white sheet + subtle warm top header bar
        $ops[] = '1 1 1 rg 0 0 841.89 595.28 re f';
        $ops[] = '0.980 0.969 0.949 rg 0 538 841.89 57.28 re f';
        $ops[] = '0.918 0.886 0.843 RG 0.8 w 0 538 m 841.89 538 l S';

        $safeTitleName = $this->pdfAscii($cat->name);
        $ops[] = $this->pdfText(36.0, 566.0, 'MEOWTOPIA - DESAIN TAG AKRILIK KALUNG KUCING', 'F1', 12.5, '0.110 0.098 0.090');
        $ops[] = $this->pdfText(36.0, 549.0, 'Kucing: ' . $safeTitleName . '   |   Format: A4 Landscape (Sisi Depan & Sisi Belakang)   |   Vektor Siap Cetak', 'F2', 9.0, '0.471 0.443 0.424');

        // Soft decorative divider between front & back cards
        $midX = $pageW / 2.0;
        $ops[] = 'q 0.878 0.835 0.788 RG 0.75 w [4 4] 0 d ' . $this->f($midX) . ' 72 m ' . $this->f($midX) . ' 512 l S Q';

        // ---- LEFT: FRONT TAG (Sisi Depan) ----
        $ops[] = $this->buildAcrylicTagBasePdf($frontOx, $tagOy, $scale);

        // Whiskers
        $ops[] = 'q 0.361 0.180 0.078 RG ' . $this->f(6.5 * $scale) . ' w 1 J 1 j';
        foreach ([self::WHISKER_L1, self::WHISKER_L2, self::WHISKER_R1, self::WHISKER_R2] as $wp) {
            $ops[] = $this->svgPathToPdfOps($wp, $frontOx, $tagOy, $scale) . ' S';
        }
        $ops[] = 'Q';

        // Cat Name (NO Cat ID on front face!)
        $displayName = $this->pdfAscii(mb_strimwidth($cat->name, 0, 14, '...'));
        $baseFontPt = mb_strlen($displayName) > 10 ? 34.0 : (mb_strlen($displayName) > 7 ? 38.0 : 42.0);
        $nameFontPt = $baseFontPt * $scale;
        $nameCenterX = $frontOx + 200.0 * $scale;
        $nameBaselineY = $tagOy + (430.0 - 176.0) * $scale;
        $ops[] = $this->pdfCenteredText($nameCenterX, $nameBaselineY, $displayName, 'F1', $nameFontPt, '0.361 0.180 0.078');

        // Compact Vector QR Code (122x122 in SVG space)
        $moduleCount = count($matrix);
        $qrSizeSvg = 122.0;
        $qrSvgX = 139.0;
        $qrSvgY = 198.0;
        $cellPt = ($qrSizeSvg * $scale) / $moduleCount;
        $qrOriginX = $frontOx + $qrSvgX * $scale;
        $qrTopY = $tagOy + (430.0 - $qrSvgY) * $scale;

        $ops[] = 'q 0.137 0.090 0.063 rg';
        for ($r = 0; $r < $moduleCount; $r++) {
            $runStart = null;
            for ($c = 0; $c <= $moduleCount; $c++) {
                $dark = ($c < $moduleCount) && $matrix[$r][$c];
                if ($dark && $runStart === null) {
                    $runStart = $c;
                } elseif (!$dark && $runStart !== null) {
                    $rx = $qrOriginX + $runStart * $cellPt;
                    $ry = $qrTopY - ($r + 1) * $cellPt;
                    $rw = ($c - $runStart) * $cellPt;
                    $ops[] = $this->f($rx) . ' ' . $this->f($ry) . ' ' . $this->f($rw) . ' ' . $this->f($cellPt + 0.05) . ' re f';
                    $runStart = null;
                }
            }
        }
        $ops[] = 'Q';

        // Close clip from inner body (started in buildAcrylicTagBasePdf) + inner seam stroke
        $ops[] = 'Q';
        $ops[] = 'q 0.937 0.902 0.867 RG ' . $this->f(1.8 * $scale) . ' w ' . $this->svgPathToPdfOps(self::ACRYLIC_INNER_BODY_PATH, $frontOx, $tagOy, $scale) . ' S Q';

        // Front label beneath tag
        $ops[] = $this->pdfCenteredText($frontOx + $tagW / 2.0, 74.0, 'Sisi Depan - ' . $safeTitleName, 'F1', 11.5, '0.110 0.098 0.090');
        $ops[] = $this->pdfCenteredText($frontOx + $tagW / 2.0, 58.0, 'Nama Kucing & Kode QR Resmi Meowtopia', 'F2', 8.5, '0.471 0.443 0.424');

        // ---- RIGHT: BACK TAG (Sisi Belakang) ----
        $ops[] = $this->buildAcrylicTagBasePdf($backOx, $tagOy, $scale);

        // Logo Squircle (x=148, y=126, w=104, h=104, r=24 in SVG space)
        $logoPx = $backOx + 148.0 * $scale;
        $logoPy = $tagOy + (430.0 - 230.0) * $scale;
        $logoSz = 104.0 * $scale;
        $logoRad = 24.0 * $scale;

        if ($logoBytes !== null) {
            $ops[] = 'q ' . $this->pdfRoundedRectPath($logoPx, $logoPy, $logoSz, $logoSz, $logoRad) . ' W n';
            $ops[] = $this->f($logoSz) . ' 0 0 ' . $this->f($logoSz) . ' ' . $this->f($logoPx) . ' ' . $this->f($logoPy) . ' cm /ImLogo Do Q';
        } else {
            $ops[] = 'q 0.918 0.345 0.047 rg ' . $this->pdfRoundedRectPath($logoPx, $logoPy, $logoSz, $logoSz, $logoRad) . ' f Q';
        }

        // Brand Wordmark "Meowtopia"
        $brandX = $backOx + 200.0 * $scale;
        $brandY = $tagOy + (430.0 - 268.0) * $scale;
        $ops[] = $this->pdfCenteredText($brandX, $brandY, 'Meowtopia', 'F1', 30.0 * $scale, '0.361 0.180 0.078');

        // Google Play Badge (SVG x=68, y=286, w=126, h=38, r=9)
        $gpX = $backOx + 68.0 * $scale;
        $gpY = $tagOy + (430.0 - 324.0) * $scale;
        $bW = 126.0 * $scale;
        $bH = 38.0 * $scale;
        $bR = 9.0 * $scale;
        $ops[] = 'q 1 1 1 rg 0.925 0.894 0.863 RG ' . $this->f(1.0 * $scale) . ' w ' . $this->pdfRoundedRectPath($gpX, $gpY, $bW, $bH, $bR) . ' B Q';

        // 4-color Google Play triangle inside badge
        $ops[] = 'q 0.259 0.522 0.957 rg ' . $this->svgPolyToPdfOps([[79, 295], [79, 315], [89, 305]], $backOx, $tagOy, $scale) . ' f Q';
        $ops[] = 'q 0.204 0.659 0.325 rg ' . $this->svgPolyToPdfOps([[79, 295], [93, 302.5], [89, 305]], $backOx, $tagOy, $scale) . ' f Q';
        $ops[] = 'q 0.918 0.263 0.208 rg ' . $this->svgPolyToPdfOps([[79, 315], [89, 305], [93, 307.5]], $backOx, $tagOy, $scale) . ' f Q';
        $ops[] = 'q 0.984 0.737 0.020 rg ' . $this->svgPolyToPdfOps([[93, 302.5], [97.5, 305], [93, 307.5], [89, 305]], $backOx, $tagOy, $scale) . ' f Q';

        $ops[] = $this->pdfText($backOx + 104.0 * $scale, $tagOy + (430.0 - 301.0) * $scale, 'GET IT ON', 'F1', 6.8 * $scale, '0.267 0.251 0.235');
        $ops[] = $this->pdfText($backOx + 104.0 * $scale, $tagOy + (430.0 - 314.0) * $scale, 'Google Play', 'F1', 11.2 * $scale, '0.110 0.098 0.090');

        // App Store Badge (SVG x=206, y=286, w=126, h=38, r=9)
        $asX = $backOx + 206.0 * $scale;
        $asY = $gpY;
        $ops[] = 'q 1 1 1 rg 0.925 0.894 0.863 RG ' . $this->f(1.0 * $scale) . ' w ' . $this->pdfRoundedRectPath($asX, $asY, $bW, $bH, $bR) . ' B Q';

        // Vector Apple icon inside App Store badge
        $apOx = $backOx + 216.0 * $scale;
        $apOy = $tagOy + (430.0 - 293.0) * $scale;
        $apS = 0.92 * $scale;
        $ops[] = 'q 0.110 0.098 0.090 rg';
        $ops[] = $this->svgPathToPdfOpsLocal('M 12.6 2.2 C 13.5 1.1 14.1 0 13.9 0 C 12.8 0.1 11.4 0.8 10.6 1.8 C 9.9 2.6 9.3 3.9 9.5 5.1 C 10.7 5.2 11.9 4.5 12.6 3.5 Z', $apOx, $apOy, $apS) . ' f';
        $ops[] = $this->svgPathToPdfOpsLocal('M 16.4 12.6 C 16.4 10.2 18.4 9.0 18.5 8.9 C 17.4 7.2 15.6 7.0 15.0 6.9 C 13.5 6.8 12.1 7.8 11.4 7.8 C 10.6 7.8 9.5 6.9 8.3 7.0 C 6.7 7.0 5.3 7.9 4.5 9.3 C 2.8 12.2 4.1 16.5 5.7 18.8 C 6.5 20.0 7.4 21.3 8.7 21.2 C 9.9 21.2 10.4 20.4 11.9 20.4 C 13.3 20.4 13.8 21.2 15.1 21.2 C 16.4 21.2 17.2 20.0 18.0 18.9 C 18.9 17.5 19.3 16.2 19.3 16.1 C 19.3 16.1 16.4 15.0 16.4 12.6 Z', $apOx, $apOy, $apS) . ' f';
        $ops[] = 'Q';

        $ops[] = $this->pdfText($backOx + 242.0 * $scale, $tagOy + (430.0 - 301.0) * $scale, 'Download on the', 'F2', 6.8 * $scale, '0.267 0.251 0.235');
        $ops[] = $this->pdfText($backOx + 242.0 * $scale, $tagOy + (430.0 - 314.0) * $scale, 'App Store', 'F1', 11.2 * $scale, '0.110 0.098 0.090');

        // Close back tag clip + inner seam stroke
        $ops[] = 'Q';
        $ops[] = 'q 0.937 0.902 0.867 RG ' . $this->f(1.8 * $scale) . ' w ' . $this->svgPathToPdfOps(self::ACRYLIC_INNER_BODY_PATH, $backOx, $tagOy, $scale) . ' S Q';

        // Back label beneath tag
        $ops[] = $this->pdfCenteredText($backOx + $tagW / 2.0, 74.0, 'Sisi Belakang - Branding Meowtopia', 'F1', 11.5, '0.110 0.098 0.090');
        $ops[] = $this->pdfCenteredText($backOx + $tagW / 2.0, 58.0, 'Akrilik Bening 3mm | UV Print 2 Sisi | Lubang Ring Atas', 'F2', 8.5, '0.471 0.443 0.424');

        // Footer spec line
        $ops[] = '0.918 0.886 0.843 RG 0.6 w 36 38 m 805.89 38 l S';
        $ops[] = $this->pdfText(36.0, 23.0, 'Payload QR: ' . $this->pdfAscii($payload), 'F2', 8.0, '0.471 0.443 0.424');
        $ops[] = $this->pdfText(618.0, 23.0, 'Meowtopia Campus Cat Ecosystem | Telkom University', 'F2', 8.0, '0.471 0.443 0.424');

        $stream = implode("\n", $ops) . "\n";

        return $this->assemblePdf($pageW, $pageH, $stream, $logoBytes, $logoW, $logoH);
    }

    /**
     * Draw outer clear acrylic shell, keyring hole, clipped inner warm cream face,
     * calico orange waves, and rounded coral-peach ears into PDF operators.
     * Leaves the inner body clipping group (`q ... W n`) open so caller adds front/back artwork then `Q`.
     */
    private function buildAcrylicTagBasePdf(float $ox, float $oy, float $s): string
    {
        $out = [];

        // Clean clear acrylic outer contour (matching reference photo border)
        $out[] = 'q 0.980 0.973 0.965 rg 0.855 0.824 0.796 RG ' . $this->f(2.6 * $s) . ' w ' . $this->svgPathToPdfOps(self::ACRYLIC_OUTER_CUT_PATH, $ox, $oy, $s) . ' B Q';

        // Keyring punch hole (cx=200, cy=46, r=15)
        $hx = $ox + 200.0 * $s;
        $hy = $oy + (430.0 - 46.0) * $s;
        $hr = 15.0 * $s;
        $out[] = 'q 0.945 0.925 0.906 rg 0.820 0.780 0.745 RG ' . $this->f(2.0 * $s) . ' w ' . $this->pdfCirclePath($hx, $hy, $hr) . ' B Q';

        // Begin inner printed face clip (caller closes with Q)
        $out[] = 'q ' . $this->svgPathToPdfOps(self::ACRYLIC_INNER_BODY_PATH, $ox, $oy, $s) . ' W n';

        // Warm cream base
        $out[] = '1.000 0.992 0.973 rg ' . $this->f($ox) . ' ' . $this->f($oy) . ' ' . $this->f(400.0 * $s) . ' ' . $this->f(430.0 * $s) . ' re f';

        // Calico orange waves (left ear + bottom waves matching reference photo)
        $out[] = '0.976 0.451 0.086 rg ' . $this->svgPathToPdfOps(self::PATCH_TOP_LEFT_MAIN, $ox, $oy, $s) . ' f';
        $out[] = '0.984 0.573 0.235 rg ' . $this->svgPathToPdfOps(self::PATCH_TOP_LEFT_HIGHLIGHT, $ox, $oy, $s) . ' f';
        $out[] = '0.945 0.392 0.067 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_LEFT_MAIN, $ox, $oy, $s) . ' f';
        $out[] = '0.984 0.573 0.235 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_LEFT_LIGHT, $ox, $oy, $s) . ' f';
        $out[] = '0.976 0.451 0.086 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_RIGHT_MAIN, $ox, $oy, $s) . ' f';
        $out[] = '0.984 0.573 0.235 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_RIGHT_LIGHT, $ox, $oy, $s) . ' f';

        // Rounded white outer ear frames & coral-peach inner ears
        $out[] = '1 1 1 rg ' . $this->svgPathToPdfOps(self::EAR_LEFT_WHITE, $ox, $oy, $s) . ' f';
        $out[] = '0.980 0.604 0.522 rg ' . $this->svgPathToPdfOps(self::EAR_LEFT_PINK, $ox, $oy, $s) . ' f';
        $out[] = '1 1 1 rg ' . $this->svgPathToPdfOps(self::EAR_RIGHT_WHITE, $ox, $oy, $s) . ' f';
        $out[] = '0.980 0.604 0.522 rg ' . $this->svgPathToPdfOps(self::EAR_RIGHT_PINK, $ox, $oy, $s) . ' f';

        return implode("\n", $out);
    }

    /**
     * Convert SVG path string (M, L, C, Q, Z) in 400x430 space into PDF vector path commands.
     */
    private function svgPathToPdfOps(string $path, float $ox, float $oy, float $scale): string
    {
        return $this->convertPathTokens($path, fn (float $x, float $y): array => [
            $ox + $x * $scale,
            $oy + (430.0 - $y) * $scale,
        ]);
    }

    /**
     * Convert SVG path string in local top-left origin space into PDF vector path commands.
     */
    private function svgPathToPdfOpsLocal(string $path, float $ox, float $topY, float $scale): string
    {
        return $this->convertPathTokens($path, fn (float $x, float $y): array => [
            $ox + $x * $scale,
            $topY - $y * $scale,
        ]);
    }

    private function convertPathTokens(string $path, callable $map): string
    {
        preg_match_all('/[MLCQZ]|-?\d+(?:\.\d+)?/', $path, $matches);
        $tokens = $matches[0];
        $i = 0;
        $n = count($tokens);
        $cmd = '';
        $curX = 0.0;
        $curY = 0.0;
        $out = [];

        while ($i < $n) {
            if (ctype_alpha($tokens[$i])) {
                $cmd = $tokens[$i++];
                if ($cmd === 'Z') {
                    $out[] = 'h';
                    continue;
                }
            }

            if ($cmd === 'M' || $cmd === 'L') {
                $x = (float) $tokens[$i++];
                $y = (float) $tokens[$i++];
                [$px, $py] = $map($x, $y);
                $out[] = $this->f($px) . ' ' . $this->f($py) . ($cmd === 'M' ? ' m' : ' l');
                $curX = $x;
                $curY = $y;
                if ($cmd === 'M') {
                    $cmd = 'L';
                }
            } elseif ($cmd === 'C') {
                $x1 = (float) $tokens[$i++];
                $y1 = (float) $tokens[$i++];
                $x2 = (float) $tokens[$i++];
                $y2 = (float) $tokens[$i++];
                $x3 = (float) $tokens[$i++];
                $y3 = (float) $tokens[$i++];
                [$p1x, $p1y] = $map($x1, $y1);
                [$p2x, $p2y] = $map($x2, $y2);
                [$p3x, $p3y] = $map($x3, $y3);
                $out[] = $this->f($p1x) . ' ' . $this->f($p1y) . ' ' . $this->f($p2x) . ' ' . $this->f($p2y) . ' ' . $this->f($p3x) . ' ' . $this->f($p3y) . ' c';
                $curX = $x3;
                $curY = $y3;
            } elseif ($cmd === 'Q') {
                $qx = (float) $tokens[$i++];
                $qy = (float) $tokens[$i++];
                $ex = (float) $tokens[$i++];
                $ey = (float) $tokens[$i++];
                $c1x = $curX + (2.0 / 3.0) * ($qx - $curX);
                $c1y = $curY + (2.0 / 3.0) * ($qy - $curY);
                $c2x = $ex + (2.0 / 3.0) * ($qx - $ex);
                $c2y = $ey + (2.0 / 3.0) * ($qy - $ey);
                [$p1x, $p1y] = $map($c1x, $c1y);
                [$p2x, $p2y] = $map($c2x, $c2y);
                [$p3x, $p3y] = $map($ex, $ey);
                $out[] = $this->f($p1x) . ' ' . $this->f($p1y) . ' ' . $this->f($p2x) . ' ' . $this->f($p2y) . ' ' . $this->f($p3x) . ' ' . $this->f($p3y) . ' c';
                $curX = $ex;
                $curY = $ey;
            } else {
                $i++;
            }
        }

        return implode(' ', $out);
    }

    /**
     * @param  array<int, array{0: float|int, 1: float|int}>  $points
     */
    private function svgPolyToPdfOps(array $points, float $ox, float $oy, float $scale): string
    {
        $parts = [];
        foreach ($points as $idx => $pt) {
            $px = $ox + $pt[0] * $scale;
            $py = $oy + (430.0 - $pt[1]) * $scale;
            $parts[] = $this->f($px) . ' ' . $this->f($py) . ($idx === 0 ? ' m' : ' l');
        }
        $parts[] = 'h';

        return implode(' ', $parts);
    }

    private function pdfCirclePath(float $cx, float $cy, float $r): string
    {
        $k = 0.5522847498 * $r;

        return implode(' ', [
            $this->f($cx + $r) . ' ' . $this->f($cy) . ' m',
            $this->f($cx + $r) . ' ' . $this->f($cy + $k) . ' ' . $this->f($cx + $k) . ' ' . $this->f($cy + $r) . ' ' . $this->f($cx) . ' ' . $this->f($cy + $r) . ' c',
            $this->f($cx - $k) . ' ' . $this->f($cy + $r) . ' ' . $this->f($cx - $r) . ' ' . $this->f($cy + $k) . ' ' . $this->f($cx - $r) . ' ' . $this->f($cy) . ' c',
            $this->f($cx - $r) . ' ' . $this->f($cy - $k) . ' ' . $this->f($cx - $k) . ' ' . $this->f($cy - $r) . ' ' . $this->f($cx) . ' ' . $this->f($cy - $r) . ' c',
            $this->f($cx + $k) . ' ' . $this->f($cy - $r) . ' ' . $this->f($cx + $r) . ' ' . $this->f($cy - $k) . ' ' . $this->f($cx + $r) . ' ' . $this->f($cy) . ' c',
            'h',
        ]);
    }

    private function pdfRoundedRectPath(float $x, float $y, float $w, float $h, float $r): string
    {
        $k = 0.5522847498 * $r;

        return implode(' ', [
            $this->f($x + $r) . ' ' . $this->f($y) . ' m',
            $this->f($x + $w - $r) . ' ' . $this->f($y) . ' l',
            $this->f($x + $w - $r + $k) . ' ' . $this->f($y) . ' ' . $this->f($x + $w) . ' ' . $this->f($y + $r - $k) . ' ' . $this->f($x + $w) . ' ' . $this->f($y + $r) . ' c',
            $this->f($x + $w) . ' ' . $this->f($y + $h - $r) . ' l',
            $this->f($x + $w) . ' ' . $this->f($y + $h - $r + $k) . ' ' . $this->f($x + $w - $r + $k) . ' ' . $this->f($y + $h) . ' ' . $this->f($x + $w - $r) . ' ' . $this->f($y + $h) . ' c',
            $this->f($x + $r) . ' ' . $this->f($y + $h) . ' l',
            $this->f($x + $r - $k) . ' ' . $this->f($y + $h) . ' ' . $this->f($x) . ' ' . $this->f($y + $h - $r + $k) . ' ' . $this->f($x) . ' ' . $this->f($y + $h - $r) . ' c',
            $this->f($x) . ' ' . $this->f($y + $r) . ' l',
            $this->f($x) . ' ' . $this->f($y + $r - $k) . ' ' . $this->f($x + $r - $k) . ' ' . $this->f($y) . ' ' . $this->f($x + $r) . ' ' . $this->f($y) . ' c',
            'h',
        ]);
    }

    private function pdfText(float $x, float $y, string $text, string $font, float $size, string $rgb): string
    {
        $clean = $this->pdfAscii($text);
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);

        return "BT /{$font} " . $this->f($size) . " Tf {$rgb} rg 1 0 0 1 " . $this->f($x) . ' ' . $this->f($y) . " Tm ({$escaped}) Tj ET";
    }

    private function pdfCenteredText(float $cx, float $y, string $text, string $font, float $size, string $rgb): string
    {
        $clean = $this->pdfAscii($text);
        $width = $this->estimateHelveticaWidth($clean, $font === 'F1') * $size;

        return $this->pdfText($cx - ($width / 2.0), $y, $clean, $font, $size, $rgb);
    }

    private function estimateHelveticaWidth(string $text, bool $bold): float
    {
        $narrow = 'iIlj1.,!|:\'; ';
        $wide = 'mwMW@%';
        $total = 0.0;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if (str_contains($narrow, $ch)) {
                $total += 0.28;
            } elseif (str_contains($wide, $ch)) {
                $total += $bold ? 0.88 : 0.82;
            } elseif ($ch >= 'A' && $ch <= 'Z') {
                $total += $bold ? 0.72 : 0.67;
            } else {
                $total += $bold ? 0.58 : 0.54;
            }
        }

        return $total;
    }

    private function pdfAscii(string $str): string
    {
        $normalized = str_replace(['—', '–', '…', '•'], ['-', '-', '...', '*'], $str);

        return preg_replace('/[^\x20-\x7E]/', '', $normalized) ?? '';
    }

    private function f(float $val): string
    {
        return number_format($val, 2, '.', '');
    }

    private function assemblePdf(
        float $pageW,
        float $pageH,
        string $contentStream,
        ?string $jpegBytes,
        int $jpegW,
        int $jpegH
    ): string {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';

        $xObjectRef = $jpegBytes !== null ? ' /XObject << /ImLogo 7 0 R >>' : '';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->f($pageW) . ' ' . $this->f($pageH) . '] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>' . $xObjectRef . ' >> /Contents 6 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        $compressed = gzcompress($contentStream, 6);
        if ($compressed !== false) {
            $objects[6] = '<< /Length ' . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream";
        } else {
            $objects[6] = '<< /Length ' . strlen($contentStream) . " >>\nstream\n" . $contentStream . "\nendstream";
        }

        if ($jpegBytes !== null) {
            $objects[7] = '<< /Type /XObject /Subtype /Image /Width ' . $jpegW . ' /Height ' . $jpegH . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($jpegBytes) . " >>\nstream\n" . $jpegBytes . "\nendstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private function outerContourPath(): string
    {
        return self::ACRYLIC_OUTER_CUT_PATH;
    }

    private function innerBodyPath(): string
    {
        return self::ACRYLIC_INNER_BODY_PATH;
    }

    private function patchTopLeftMain(): string
    {
        return self::PATCH_TOP_LEFT_MAIN;
    }

    private function patchTopLeftHighlight(): string
    {
        return self::PATCH_TOP_LEFT_HIGHLIGHT;
    }

    private function patchBottomLeftMain(): string
    {
        return self::PATCH_BOTTOM_LEFT_MAIN;
    }

    private function patchBottomLeftLight(): string
    {
        return self::PATCH_BOTTOM_LEFT_LIGHT;
    }

    private function patchBottomRightMain(): string
    {
        return self::PATCH_BOTTOM_RIGHT_MAIN;
    }

    private function patchBottomRightLight(): string
    {
        return self::PATCH_BOTTOM_RIGHT_LIGHT;
    }

    private function earLeftWhite(): string
    {
        return self::EAR_LEFT_WHITE;
    }

    private function earLeftPink(): string
    {
        return self::EAR_LEFT_PINK;
    }

    private function earRightWhite(): string
    {
        return self::EAR_RIGHT_WHITE;
    }

    private function earRightPink(): string
    {
        return self::EAR_RIGHT_PINK;
    }

    private function whiskerL1(): string
    {
        return self::WHISKER_L1;
    }

    private function whiskerL2(): string
    {
        return self::WHISKER_L2;
    }

    private function whiskerR1(): string
    {
        return self::WHISKER_R1;
    }

    private function whiskerR2(): string
    {
        return self::WHISKER_R2;
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private function buildQrPathData(array $matrix): string
    {
        $n = count($matrix);
        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            $runStart = null;
            for ($c = 0; $c <= $n; $c++) {
                $dark = ($c < $n) && $matrix[$r][$c];
                if ($dark && $runStart === null) {
                    $runStart = $c;
                } elseif (!$dark && $runStart !== null) {
                    $w = $c - $runStart;
                    $paths[] = "M{$runStart},{$r}h{$w}v1h-{$w}z";
                    $runStart = null;
                }
            }
        }

        return implode('', $paths);
    }
}
