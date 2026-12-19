<?php

namespace App\Modules\Cat\Services;

use App\Modules\Cat\Models\Cat;
use App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService;
use Illuminate\Support\Str;

class QrCodeService
{
    /**
     * Canvas dimensions (440 x 430) for the wider chubby-oval cat-head collar tag.
     */
    private const CANVAS_W = 440.0;
    private const CANVAS_H = 430.0;

    /**
     * Clear acrylic outer contour with keyring tab & subtle ear-to-cheek notch.
     * ONLY rendered on web preview (`includeAcrylic = true`).
     */
    private const ACRYLIC_OUTER_CUT_PATH = 'M 184 82 C 184 40 196 18 220 18 C 244 18 256 40 256 82 C 266 86 274 86 284 82 C 316 58 344 46 368 54 C 398 63 406 108 394 156 C 424 190 436 240 426 292 C 410 368 332 412 220 412 C 108 412 30 368 14 292 C 4 240 16 190 46 156 C 34 108 42 63 72 54 C 96 46 124 58 156 82 C 166 86 174 86 184 82 Z';

    /**
     * Pure cat-head printed artwork face contour (wide chubby oval ~1.20:1 matching reference photo).
     * Used directly WITHOUT acrylic border on SVG downloads & PDF export.
     */
    private const ACRYLIC_INNER_BODY_PATH = 'M 164 102 C 198 92 242 92 276 102 C 306 78 336 62 358 69 C 384 77 388 118 376 160 C 408 192 420 238 410 288 C 396 356 322 394 220 394 C 118 394 44 356 30 288 C 20 238 32 192 64 160 C 52 118 56 77 82 69 C 104 62 134 78 164 102 Z';

    /**
     * Tight pure artwork viewBox bounds (x=20..420, y=62..400 -> 400 x 338, wide ~1.18:1 oval).
     */
    private const PURE_MIN_X = 20.0;
    private const PURE_MIN_Y = 62.0;
    private const PURE_WIDTH = 400.0;
    private const PURE_HEIGHT = 338.0;

    /**
     * Calico orange patches & ear paths matching the reference collar tag photo.
     */
    private const PATCH_TOP_LEFT_MAIN = 'M 14 58 L 204 58 C 192 98 160 134 118 164 C 84 188 50 200 14 204 Z';
    private const PATCH_TOP_LEFT_HIGHLIGHT = 'M 14 58 L 164 58 C 152 92 126 122 90 148 C 62 168 38 178 14 182 Z';

    // Front face: one continuous smooth calico bottom sweep (matching Front reference photo)
    private const PATCH_BOTTOM_FRONT_MAIN = 'M 14 300 C 72 302 118 328 156 358 C 190 376 236 376 284 368 C 334 358 378 330 426 302 L 426 404 L 14 404 Z';
    private const PATCH_BOTTOM_FRONT_LIGHT = 'M 14 300 C 68 306 112 334 148 364 C 170 382 192 394 214 404 L 14 404 Z';

    // Back face: separated lower-left & sweeping lower-right waves leaving generous clean cream space under badges
    private const PATCH_BOTTOM_BACK_LEFT_MAIN = 'M 14 334 C 66 340 112 356 150 382 C 166 392 178 398 188 404 L 14 404 Z';
    private const PATCH_BOTTOM_BACK_LEFT_LIGHT = 'M 14 352 C 58 358 98 370 132 392 C 146 398 160 402 172 404 L 14 404 Z';
    private const PATCH_BOTTOM_BACK_RIGHT_MAIN = 'M 426 290 C 400 316 374 346 340 372 C 310 392 282 398 260 404 L 426 404 Z';
    private const PATCH_BOTTOM_BACK_RIGHT_LIGHT = 'M 426 314 C 402 334 378 358 348 380 C 324 394 300 400 282 404 L 426 404 Z';

    private const EAR_LEFT_WHITE = 'M 74 160 C 64 152 62 120 76 86 C 82 75 95 73 111 81 L 154 108 C 162 113 160 123 150 129 C 126 142 100 153 82 161 C 78 163 76 162 74 160 Z';
    private const EAR_LEFT_PINK = 'M 91 148 C 86 141 84 118 94 97 C 99 89 107 88 117 94 L 146 113 C 151 117 150 123 144 127 C 126 136 106 144 96 149 C 94 150 92 150 91 148 Z';
    private const EAR_RIGHT_WHITE = 'M 366 160 C 376 152 378 120 364 86 C 358 75 345 73 329 81 L 286 108 C 278 113 280 123 290 129 C 314 142 340 153 358 161 C 362 163 364 162 366 160 Z';
    private const EAR_RIGHT_PINK = 'M 349 148 C 354 141 356 118 346 97 C 341 89 333 88 323 94 L 294 113 C 289 117 290 123 296 127 C 314 136 334 144 344 149 C 346 150 348 150 349 148 Z';

    // Gently arched organic curved whiskers (matching reference photo curvature)
    private const WHISKER_L1 = 'M 62 232 C 77 233 93 237 107 244';
    private const WHISKER_L2 = 'M 62 272 C 76 264 92 260 107 259';
    private const WHISKER_R1 = 'M 378 232 C 363 233 347 237 333 244';
    private const WHISKER_R2 = 'M 378 272 C 364 264 348 260 333 259';

    /**
     * Exact scale multiplier to crop away the 12.11% white outer padding in meowtopia-logo.jpg
     * so the orange app icon fills the rounded squircle 100% edge-to-edge.
     */
    private const LOGO_INNER_CROP_SCALE = 1.32;

    public function __construct(
        private readonly FeedingSpotQrCodeService $matrixEncoder,
    ) {}

    /**
     * Generate 32-character random permanent token for a cat collar.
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
        string $darkColor = '#21120B',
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
     * Build a reference-accurate SVG for the FRONT face of the Meowtopia cat-head collar tag.
     *
     * - `includeAcrylic = true`  -> Web preview with clear acrylic border + keyring hole.
     * - `includeAcrylic = false` -> Pure print artwork only (NO acrylic border, NO keyring tab/hole).
     */
    public function renderAcrylicFrontSvg(
        Cat $cat,
        string $token,
        bool $showCutline = false,
        bool $includeAcrylic = true
    ): string {
        $payload = $this->formatQrPayload($token);
        $matrix = $this->matrixEncoder->generateMatrix($payload);
        $moduleCount = count($matrix);
        $qrPath = $this->buildQrPathData($matrix);

        // Centered crisp QR between curved whiskers matching the reference photo
        $qrBoxSize = 138.0;
        $qrX = 151.0;
        $qrY = 198.0;
        $qrScale = $qrBoxSize / $moduleCount;

        $displayName = htmlspecialchars(mb_strimwidth($cat->name, 0, 14, '…'), ENT_QUOTES, 'UTF-8');
        $clipSuffix = htmlspecialchars(preg_replace('/[^A-Za-z0-9]/', '', $cat->id ?: $cat->unique_code) ?: 'cat', ENT_QUOTES, 'UTF-8');
        $escapedPayload = htmlspecialchars($payload, ENT_QUOTES, 'UTF-8');

        $nameLen = mb_strlen($cat->name);
        $nameFontSize = $nameLen > 10 ? 36 : ($nameLen > 7 ? 42 : 48);

        $viewBox = $includeAcrylic
            ? '0 0 440 430'
            : sprintf('%.0f %.0f %.0f %.0f', self::PURE_MIN_X, self::PURE_MIN_Y, self::PURE_WIDTH, self::PURE_HEIGHT);
        $svgW = $includeAcrylic ? (int) self::CANVAS_W : (int) self::PURE_WIDTH;
        $svgH = $includeAcrylic ? (int) self::CANVAS_H : (int) self::PURE_HEIGHT;

        $acrylicShell = '';
        $innerSeam = '';
        if ($includeAcrylic) {
            $cutline = $showCutline
                ? '<path d="' . self::ACRYLIC_OUTER_CUT_PATH . '" fill="none" stroke="#CBD5E1" stroke-width="1.4" stroke-dasharray="6 4"/>'
                : '';

            $acrylicShell = <<<SHELL
  <!-- Clear acrylic outer shell & keyring hole (web preview only) -->
  <g data-layer="acrylic-shell">
    <path d="{$this->outerContourPath()}" fill="url(#acrylicGlassFront-{$clipSuffix})" stroke="#DDD3CA" stroke-width="2.8" filter="url(#acrylicShadowFront-{$clipSuffix})"/>
    <path d="{$this->outerContourPath()}" fill="none" stroke="#FFFFFF" stroke-opacity="0.88" stroke-width="1.4" transform="translate(0, 1.2)"/>
    {$cutline}
    <circle cx="220" cy="52" r="15" fill="#EDE6DF" stroke="#CFC4BA" stroke-width="2.2"/>
    <circle cx="220" cy="52" r="11.5" fill="#F8F5F1" fill-opacity="0.72"/>
  </g>
SHELL;
            $innerSeam = '<path d="' . $this->innerBodyPath() . '" fill="none" stroke="#EFE6DD" stroke-width="1.5"/>';
        }

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="{$viewBox}" width="{$svgW}" height="{$svgH}" role="img" aria-label="Desain Tag Depan {$displayName} ({$escapedPayload})">
  <defs>
    <clipPath id="catTagClipFront-{$clipSuffix}">
      <path d="{$this->innerBodyPath()}"/>
    </clipPath>
    <linearGradient id="acrylicGlassFront-{$clipSuffix}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.96"/>
      <stop offset="50%" stop-color="#F7F2ED" stop-opacity="0.92"/>
      <stop offset="100%" stop-color="#EFE7DF" stop-opacity="0.95"/>
    </linearGradient>
    <linearGradient id="calicoOrangeA-{$clipSuffix}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FFA02C"/>
      <stop offset="55%" stop-color="#F7821B"/>
      <stop offset="100%" stop-color="#EB6B11"/>
    </linearGradient>
    <linearGradient id="calicoOrangeB-{$clipSuffix}" x1="0%" y1="50%" x2="100%" y2="50%">
      <stop offset="0%" stop-color="#F8861E"/>
      <stop offset="45%" stop-color="#EB6B11"/>
      <stop offset="100%" stop-color="#FF9B26"/>
    </linearGradient>
    <filter id="acrylicShadowFront-{$clipSuffix}" x="-8%" y="-8%" width="116%" height="120%">
      <feDropShadow dx="0" dy="6" stdDeviation="6" flood-color="#5A2B14" flood-opacity="0.12"/>
    </filter>
  </defs>

{$acrylicShell}
  <!-- Pure printable cat-head artwork face -->
  <g data-layer="pure-artwork" clip-path="url(#catTagClipFront-{$clipSuffix})">
    <rect x="0" y="0" width="440" height="430" fill="#FFFDF8"/>

    <!-- Calico orange accents matching front reference photo (left ear + smooth bottom sweep) -->
    <path d="{$this->patchTopLeftMain()}" fill="url(#calicoOrangeA-{$clipSuffix})"/>
    <path d="{$this->patchTopLeftHighlight()}" fill="#FFC061" fill-opacity="0.34"/>
    <path d="{$this->patchBottomFrontMain()}" fill="url(#calicoOrangeB-{$clipSuffix})"/>
    <path d="{$this->patchBottomFrontLight()}" fill="#FFA93A" fill-opacity="0.34"/>

    <!-- Rounded inner ears (white outer rim + coral-salmon triangle) -->
    <path d="{$this->earLeftWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earLeftPink()}" fill="#F78E74"/>
    <path d="{$this->earRightWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earRightPink()}" fill="#F78E74"/>

    <!-- Gently arched curved whiskers flanking QR -->
    <g fill="none" stroke="#592A14" stroke-width="9.0" stroke-linecap="round">
      <path d="{$this->whiskerL1()}"/>
      <path d="{$this->whiskerL2()}"/>
      <path d="{$this->whiskerR1()}"/>
      <path d="{$this->whiskerR2()}"/>
    </g>

    <!-- Cat Name -->
    <text x="220" y="178" text-anchor="middle" font-family="'Fredoka', 'Nunito', 'Arial Rounded MT Bold', 'Segoe UI', sans-serif" font-size="{$nameFontSize}" font-weight="700" fill="#592A14" letter-spacing="-0.4">{$displayName}</text>

    <!-- Centered crisp QR Code -->
    <g transform="translate({$qrX}, {$qrY}) scale({$qrScale})" shape-rendering="crispEdges">
      <path d="{$qrPath}" fill="#21120B"/>
    </g>
  </g>
  {$innerSeam}
</svg>
SVG;
    }

    /**
     * Build a reference-accurate SVG for the BACK face of the Meowtopia cat-head collar tag
     * (Full-bleed Meowtopia App Icon + Meowtopia wordmark + prominent Google Play & App Store white badges).
     *
     * - `includeAcrylic = true`  -> Web preview with clear acrylic border + keyring hole.
     * - `includeAcrylic = false` -> Pure print artwork only (NO acrylic border, NO keyring tab/hole).
     */
    public function renderAcrylicBackSvg(
        ?string $logoDataUri = null,
        bool $showCutline = false,
        bool $includeAcrylic = true
    ): string {
        $viewBox = $includeAcrylic
            ? '0 0 440 430'
            : sprintf('%.0f %.0f %.0f %.0f', self::PURE_MIN_X, self::PURE_MIN_Y, self::PURE_WIDTH, self::PURE_HEIGHT);
        $svgW = $includeAcrylic ? (int) self::CANVAS_W : (int) self::PURE_WIDTH;
        $svgH = $includeAcrylic ? (int) self::CANVAS_H : (int) self::PURE_HEIGHT;

        // Squircle box: x=172, y=134, w=96, h=96, rx=23 (positioned comfortably lower with balanced forehead breathing room).
        // Scale image 1.32x inside clip to crop out JPEG white border for edge-to-edge orange icon.
        $logoBoxSize = 96.0;
        $logoBoxX = 172.0;
        $logoBoxY = 134.0;
        $imgDrawSize = round($logoBoxSize * self::LOGO_INNER_CROP_SCALE, 2);
        $imgOffset = round(($imgDrawSize - $logoBoxSize) / 2.0, 2);
        $imgX = $logoBoxX - $imgOffset;
        $imgY = $logoBoxY - $imgOffset;

        $logoBlock = $logoDataUri
            ? '<image href="' . htmlspecialchars($logoDataUri, ENT_QUOTES, 'UTF-8') . '" x="' . $imgX . '" y="' . $imgY . '" width="' . $imgDrawSize . '" height="' . $imgDrawSize . '" clip-path="url(#meowLogoRounded)" preserveAspectRatio="xMidYMid slice"/>'
            : '<rect x="172" y="134" width="96" height="96" rx="23" fill="#F97316"/><circle cx="220" cy="186" r="27" fill="#FFFDF8"/><path d="M195,174 L201,152 L217,166 Z M245,174 L239,152 L223,166 Z" fill="#FFFDF8"/><circle cx="210" cy="183" r="3.4" fill="#592A14"/><circle cx="230" cy="183" r="3.4" fill="#592A14"/><path d="M214,192 Q220,197 226,192" fill="none" stroke="#592A14" stroke-width="3.0" stroke-linecap="round"/>';

        $acrylicShell = '';
        $innerSeam = '';
        if ($includeAcrylic) {
            $cutline = $showCutline
                ? '<path d="' . self::ACRYLIC_OUTER_CUT_PATH . '" fill="none" stroke="#CBD5E1" stroke-width="1.4" stroke-dasharray="6 4"/>'
                : '';

            $acrylicShell = <<<SHELL
  <!-- Clear acrylic outer shell & keyring hole (web preview only) -->
  <g data-layer="acrylic-shell">
    <path d="{$this->outerContourPath()}" fill="url(#acrylicGlassBack)" stroke="#DDD3CA" stroke-width="2.8" filter="url(#acrylicShadowBack)"/>
    <path d="{$this->outerContourPath()}" fill="none" stroke="#FFFFFF" stroke-opacity="0.88" stroke-width="1.4" transform="translate(0, 1.2)"/>
    {$cutline}
    <circle cx="220" cy="52" r="15" fill="#EDE6DF" stroke="#CFC4BA" stroke-width="2.2"/>
    <circle cx="220" cy="52" r="11.5" fill="#F8F5F1" fill-opacity="0.72"/>
  </g>
SHELL;
            $innerSeam = '<path d="' . $this->innerBodyPath() . '" fill="none" stroke="#EFE6DD" stroke-width="1.5"/>';
        }

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="{$viewBox}" width="{$svgW}" height="{$svgH}" role="img" aria-label="Desain Tag Belakang Meowtopia">
  <defs>
    <clipPath id="catTagClipBack">
      <path d="{$this->innerBodyPath()}"/>
    </clipPath>
    <clipPath id="meowLogoRounded">
      <rect x="172" y="134" width="96" height="96" rx="23"/>
    </clipPath>
    <linearGradient id="acrylicGlassBack" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.96"/>
      <stop offset="50%" stop-color="#F7F2ED" stop-opacity="0.92"/>
      <stop offset="100%" stop-color="#EFE7DF" stop-opacity="0.95"/>
    </linearGradient>
    <linearGradient id="calicoOrangeBackA" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FFA02C"/>
      <stop offset="55%" stop-color="#F7821B"/>
      <stop offset="100%" stop-color="#EB6B11"/>
    </linearGradient>
    <linearGradient id="calicoOrangeBackB" x1="0%" y1="100%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#EC6E13"/>
      <stop offset="60%" stop-color="#F8841D"/>
      <stop offset="100%" stop-color="#FFB142"/>
    </linearGradient>
    <filter id="acrylicShadowBack" x="-8%" y="-8%" width="116%" height="120%">
      <feDropShadow dx="0" dy="6" stdDeviation="6" flood-color="#5A2B14" flood-opacity="0.12"/>
    </filter>
    <filter id="badgeSoftShadow" x="-12%" y="-12%" width="124%" height="140%">
      <feDropShadow dx="0" dy="2.5" stdDeviation="3.4" flood-color="#592A14" flood-opacity="0.10"/>
    </filter>
  </defs>

{$acrylicShell}
  <!-- Pure printable cat-head artwork face -->
  <g data-layer="pure-artwork" clip-path="url(#catTagClipBack)">
    <rect x="0" y="0" width="440" height="430" fill="#FFFDF8"/>

    <!-- Matching calico orange accents (back reference photo: left ear + separated bottom waves) -->
    <path d="{$this->patchTopLeftMain()}" fill="url(#calicoOrangeBackA)"/>
    <path d="{$this->patchTopLeftHighlight()}" fill="#FFC061" fill-opacity="0.34"/>
    <path d="{$this->patchBottomBackLeftMain()}" fill="url(#calicoOrangeBackB)"/>
    <path d="{$this->patchBottomBackLeftLight()}" fill="#FFC061" fill-opacity="0.30"/>
    <path d="{$this->patchBottomBackRightMain()}" fill="url(#calicoOrangeBackA)"/>
    <path d="{$this->patchBottomBackRightLight()}" fill="#FFC061" fill-opacity="0.28"/>

    <!-- Rounded inner ears -->
    <path d="{$this->earLeftWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earLeftPink()}" fill="#F78E74"/>
    <path d="{$this->earRightWhite()}" fill="#FFFFFF"/>
    <path d="{$this->earRightPink()}" fill="#F78E74"/>

    <!-- App Logo Squircle (full-bleed orange icon, centered with balanced top clearance) -->
    <rect x="172" y="134" width="96" height="96" rx="23" fill="#F97316" filter="url(#badgeSoftShadow)"/>
    {$logoBlock}

    <!-- Brand Wordmark -->
    <text x="220" y="272" text-anchor="middle" font-family="'Fredoka', 'Nunito', 'Arial Rounded MT Bold', 'Segoe UI', sans-serif" font-size="38" font-weight="700" fill="#592A14" letter-spacing="-0.4">Meowtopia</text>

    <!-- Prominent Store Badges Row matching zoomed reference photo (Google Play & App Store) -->
    <g transform="translate(72, 290)" filter="url(#badgeSoftShadow)">
      <!-- Google Play Badge (x=0..144, h=44, pure white pill cleanly above bottom orange waves) -->
      <rect x="0" y="0" width="144" height="44" rx="9" fill="#FFFFFF"/>
      <g transform="translate(11, 8.5)">
        <path d="M1.4,2.0 C1.0,2.5 0.8,3.2 0.8,4.0 L0.8,23.0 C0.8,23.8 1.0,24.5 1.4,25.0 L13.4,13.5 Z" fill="#00C3FF"/>
        <path d="M1.4,2.0 L13.4,13.5 L18.0,9.0 L3.5,0.9 C2.6,0.4 1.8,0.9 1.4,2.0 Z" fill="#32BB71"/>
        <path d="M1.4,25.0 C1.8,26.1 2.6,26.6 3.5,26.1 L18.0,18.0 L13.4,13.5 Z" fill="#F14336"/>
        <path d="M18.0,9.0 L13.4,13.5 L18.0,18.0 L23.0,15.2 C24.3,14.5 24.3,12.5 23.0,11.8 Z" fill="#FFC800"/>
      </g>
      <text x="41" y="16.5" font-family="'Inter', 'Segoe UI', Arial, sans-serif" font-size="8.0" font-weight="600" fill="#1F2937" letter-spacing="0.15">GET IT ON</text>
      <text x="41" y="33.5" font-family="'Inter', 'Segoe UI', Arial, sans-serif" font-size="15.8" font-weight="500" fill="#111827" letter-spacing="-0.3">Google Play</text>

      <!-- App Store Badge (x=156..296, w=140, h=44, pure white pill cleanly above bottom orange waves) -->
      <rect x="156" y="0" width="140" height="44" rx="9" fill="#FFFFFF"/>
      <g transform="translate(167, 9) scale(1.14)" fill="#111827">
        <path d="M12.6 2.2 C13.5 1.1 14.1 0 13.9 0 C12.8 0.1 11.4 0.8 10.6 1.8 C9.9 2.6 9.3 3.9 9.5 5.1 C10.7 5.2 11.9 4.5 12.6 3.5 Z"/>
        <path d="M16.4 12.6 C16.4 10.2 18.4 9.0 18.5 8.9 C17.4 7.2 15.6 7.0 15.0 6.9 C13.5 6.8 12.1 7.8 11.4 7.8 C10.6 7.8 9.5 6.9 8.3 7.0 C6.7 7.0 5.3 7.9 4.5 9.3 C2.8 12.2 4.1 16.5 5.7 18.8 C6.5 20.0 7.4 21.3 8.7 21.2 C9.9 21.2 10.4 20.4 11.9 20.4 C13.3 20.4 13.8 21.2 15.1 21.2 C16.4 21.2 17.2 20.0 18.0 18.9 C18.9 17.5 19.3 16.2 19.3 16.1 C19.3 16.1 16.4 15.0 16.4 12.6 Z"/>
      </g>
      <text x="197" y="16.5" font-family="'Inter', 'Segoe UI', Arial, sans-serif" font-size="8.0" font-weight="500" fill="#1F2937" letter-spacing="-0.1">Download on the</text>
      <text x="197" y="33.5" font-family="'Inter', 'Segoe UI', Arial, sans-serif" font-size="16.0" font-weight="600" fill="#111827" letter-spacing="-0.3">App Store</text>
    </g>
  </g>
  {$innerSeam}
</svg>
SVG;
    }

    /**
     * Render a crisp, print-ready A4 LANDSCAPE Vector PDF (297mm x 210mm = 841.89 x 595.28 pt)
     * featuring BOTH Front and Back PURE print artwork side-by-side (NO acrylic border & NO keyring hole).
     */
    public function renderAcrylicPdf(Cat $cat, string $token, ?string $logoPath = null): string
    {
        $payload = $this->formatQrPayload($token);
        $matrix = $this->matrixEncoder->generateMatrix($payload);

        $pageW = 841.89;
        $pageH = 595.28;

        // Place wide chubby-oval pure artwork (396 x 348 SVG units) generously side-by-side
        $scale = 0.90;
        $pureW = self::PURE_WIDTH * $scale;
        $pureH = self::PURE_HEIGHT * $scale;
        $gap = 46.0;
        $startX = ($pageW - ($pureW * 2 + $gap)) / 2.0;

        // Convert pure-cropped placement back to 440x430 origin coordinates
        $frontOx = $startX - (self::PURE_MIN_X * $scale);
        $backOx = ($startX + $pureW + $gap) - (self::PURE_MIN_X * $scale);
        $bottomMarginY = 132.0;
        $tagOy = $bottomMarginY - ((self::CANVAS_H - (self::PURE_MIN_Y + self::PURE_HEIGHT)) * $scale);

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

        // Warm sand/linen background so the cream cat-head artwork (#FFFDF8) stands out crisply (never white-on-white)
        $ops[] = '0.902 0.871 0.827 rg 0 0 841.89 595.28 re f';
        $ops[] = '0.961 0.945 0.922 rg 0 542 841.89 53.28 re f';
        $ops[] = '0.847 0.808 0.757 RG 0.8 w 0 542 m 841.89 542 l S';

        $safeTitleName = $this->pdfAscii($cat->name);
        $safeCode = $this->pdfAscii($cat->unique_code ?: '');
        $ops[] = $this->pdfText(36.0, 567.0, 'MEOWTOPIA - TAG KALUNG KUCING', 'F1', 13.0, '0.110 0.098 0.090');
        $ops[] = $this->pdfText(36.0, 551.0, 'Kucing: ' . $safeTitleName . ($safeCode !== '' ? '  (' . $safeCode . ')' : ''), 'F2', 9.5, '0.392 0.365 0.341');

        // Soft decorative divider between front & back artwork
        $midX = $pageW / 2.0;
        $ops[] = 'q 0.808 0.765 0.710 RG 0.8 w [4 4] 0 d ' . $this->f($midX) . ' 78 m ' . $this->f($midX) . ' 512 l S Q';

        // ---- LEFT: PURE FRONT ARTWORK (Sisi Depan) ----
        $ops[] = $this->buildPureTagBasePdf($frontOx, $tagOy, $scale, true);

        // Gently arched curved whiskers
        $ops[] = 'q 0.349 0.165 0.078 RG ' . $this->f(9.0 * $scale) . ' w 1 J 1 j';
        foreach ([self::WHISKER_L1, self::WHISKER_L2, self::WHISKER_R1, self::WHISKER_R2] as $wp) {
            $ops[] = $this->svgPathToPdfOps($wp, $frontOx, $tagOy, $scale) . ' S';
        }
        $ops[] = 'Q';

        // Cat Name
        $displayName = $this->pdfAscii(mb_strimwidth($cat->name, 0, 14, '...'));
        $baseFontPt = mb_strlen($displayName) > 10 ? 35.0 : (mb_strlen($displayName) > 7 ? 41.0 : 47.0);
        $nameFontPt = $baseFontPt * $scale;
        $nameCenterX = $frontOx + 220.0 * $scale;
        $nameBaselineY = $tagOy + (self::CANVAS_H - 178.0) * $scale;
        $ops[] = $this->pdfCenteredText($nameCenterX, $nameBaselineY, $displayName, 'F1', $nameFontPt, '0.349 0.165 0.078');

        // Crisp Vector QR Code (138x138 in 440x430 space)
        $moduleCount = count($matrix);
        $qrSizeSvg = 138.0;
        $qrSvgX = 151.0;
        $qrSvgY = 198.0;
        $cellPt = ($qrSizeSvg * $scale) / $moduleCount;
        $qrOriginX = $frontOx + $qrSvgX * $scale;
        $qrTopY = $tagOy + (self::CANVAS_H - $qrSvgY) * $scale;

        $ops[] = 'q 0.129 0.071 0.043 rg';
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

        // Close pure face clip (NO outer acrylic border, NO inner acrylic seam)
        $ops[] = 'Q';

        // Front label beneath artwork
        $frontCenterX = $startX + $pureW / 2.0;
        $ops[] = $this->pdfCenteredText($frontCenterX, 82.0, 'Sisi Depan - ' . $safeTitleName, 'F1', 12.0, '0.180 0.145 0.125');

        // ---- RIGHT: PURE BACK ARTWORK (Sisi Belakang) ----
        $ops[] = $this->buildPureTagBasePdf($backOx, $tagOy, $scale, false);

        // Logo Squircle (x=172, y=134, w=96, h=96, r=23 in 440x430 space, cropped 1.32x full-bleed)
        $logoPx = $backOx + 172.0 * $scale;
        $logoPy = $tagOy + (self::CANVAS_H - 230.0) * $scale;
        $logoSz = 96.0 * $scale;
        $logoRad = 23.0 * $scale;

        if ($logoBytes !== null) {
            $drawSz = $logoSz * self::LOGO_INNER_CROP_SCALE;
            $pad = ($drawSz - $logoSz) / 2.0;
            $ops[] = 'q ' . $this->pdfRoundedRectPath($logoPx, $logoPy, $logoSz, $logoSz, $logoRad) . ' W n';
            $ops[] = $this->f($drawSz) . ' 0 0 ' . $this->f($drawSz) . ' ' . $this->f($logoPx - $pad) . ' ' . $this->f($logoPy - $pad) . ' cm /ImLogo Do Q';
        } else {
            $ops[] = 'q 0.976 0.451 0.086 rg ' . $this->pdfRoundedRectPath($logoPx, $logoPy, $logoSz, $logoSz, $logoRad) . ' f Q';
        }

        // Brand Wordmark "Meowtopia"
        $brandX = $backOx + 220.0 * $scale;
        $brandY = $tagOy + (self::CANVAS_H - 272.0) * $scale;
        $ops[] = $this->pdfCenteredText($brandX, $brandY, 'Meowtopia', 'F1', 37.0 * $scale, '0.349 0.165 0.078');

        // Google Play Badge (SVG x=72, y=290, w=144, h=44, r=9 — clean white pill + subtle soft shadow)
        $gpX = $backOx + 72.0 * $scale;
        $gpY = $tagOy + (self::CANVAS_H - 334.0) * $scale;
        $gpW = 144.0 * $scale;
        $bH = 44.0 * $scale;
        $bR = 9.0 * $scale;
        $ops[] = 'q 0.945 0.922 0.898 rg ' . $this->pdfRoundedRectPath($gpX, $gpY - 1.6 * $scale, $gpW, $bH, $bR) . ' f Q';
        $ops[] = 'q 1 1 1 rg ' . $this->pdfRoundedRectPath($gpX, $gpY, $gpW, $bH, $bR) . ' f Q';

        // Clean 4-color Google Play triangle (without black outline)
        $gpIconOx = $backOx + 83.0 * $scale;
        $gpIconOy = $tagOy + (self::CANVAS_H - 298.5) * $scale;
        $ops[] = 'q 0.000 0.765 1.000 rg ' . $this->svgPathToPdfOpsLocal('M 1.4 2.0 C 1.0 2.5 0.8 3.2 0.8 4.0 L 0.8 23.0 C 0.8 23.8 1.0 24.5 1.4 25.0 L 13.4 13.5 Z', $gpIconOx, $gpIconOy, $scale) . ' f Q';
        $ops[] = 'q 0.196 0.733 0.443 rg ' . $this->svgPathToPdfOpsLocal('M 1.4 2.0 L 13.4 13.5 L 18.0 9.0 L 3.5 0.9 C 2.6 0.4 1.8 0.9 1.4 2.0 Z', $gpIconOx, $gpIconOy, $scale) . ' f Q';
        $ops[] = 'q 0.945 0.263 0.212 rg ' . $this->svgPathToPdfOpsLocal('M 1.4 25.0 C 1.8 26.1 2.6 26.6 3.5 26.1 L 18.0 18.0 L 13.4 13.5 Z', $gpIconOx, $gpIconOy, $scale) . ' f Q';
        $ops[] = 'q 1.000 0.784 0.000 rg ' . $this->svgPathToPdfOpsLocal('M 18.0 9.0 L 13.4 13.5 L 18.0 18.0 L 23.0 15.2 C 24.3 14.5 24.3 12.5 23.0 11.8 Z', $gpIconOx, $gpIconOy, $scale) . ' f Q';

        $ops[] = $this->pdfText($backOx + 113.0 * $scale, $tagOy + (self::CANVAS_H - 306.5) * $scale, 'GET IT ON', 'F2', 7.8 * $scale, '0.122 0.161 0.216');
        $ops[] = $this->pdfText($backOx + 113.0 * $scale, $tagOy + (self::CANVAS_H - 323.5) * $scale, 'Google Play', 'F1', 15.0 * $scale, '0.067 0.094 0.153');

        // App Store Badge (SVG x=228, y=290, w=140, h=44, r=9 — clean white pill + soft shadow)
        $asX = $backOx + 228.0 * $scale;
        $asY = $gpY;
        $asW = 140.0 * $scale;
        $ops[] = 'q 0.945 0.922 0.898 rg ' . $this->pdfRoundedRectPath($asX, $asY - 1.6 * $scale, $asW, $bH, $bR) . ' f Q';
        $ops[] = 'q 1 1 1 rg ' . $this->pdfRoundedRectPath($asX, $asY, $asW, $bH, $bR) . ' f Q';

        // Bold Vector Apple icon inside App Store badge
        $apOx = $backOx + 239.0 * $scale;
        $apOy = $tagOy + (self::CANVAS_H - 299.0) * $scale;
        $apS = 1.14 * $scale;
        $ops[] = 'q 0.067 0.094 0.153 rg';
        $ops[] = $this->svgPathToPdfOpsLocal('M 12.6 2.2 C 13.5 1.1 14.1 0 13.9 0 C 12.8 0.1 11.4 0.8 10.6 1.8 C 9.9 2.6 9.3 3.9 9.5 5.1 C 10.7 5.2 11.9 4.5 12.6 3.5 Z', $apOx, $apOy, $apS) . ' f';
        $ops[] = $this->svgPathToPdfOpsLocal('M 16.4 12.6 C 16.4 10.2 18.4 9.0 18.5 8.9 C 17.4 7.2 15.6 7.0 15.0 6.9 C 13.5 6.8 12.1 7.8 11.4 7.8 C 10.6 7.8 9.5 6.9 8.3 7.0 C 6.7 7.0 5.3 7.9 4.5 9.3 C 2.8 12.2 4.1 16.5 5.7 18.8 C 6.5 20.0 7.4 21.3 8.7 21.2 C 9.9 21.2 10.4 20.4 11.9 20.4 C 13.3 20.4 13.8 21.2 15.1 21.2 C 16.4 21.2 17.2 20.0 18.0 18.9 C 18.9 17.5 19.3 16.2 19.3 16.1 C 19.3 16.1 16.4 15.0 16.4 12.6 Z', $apOx, $apOy, $apS) . ' f';
        $ops[] = 'Q';

        $ops[] = $this->pdfText($backOx + 269.0 * $scale, $tagOy + (self::CANVAS_H - 306.5) * $scale, 'Download on the', 'F2', 7.8 * $scale, '0.122 0.161 0.216');
        $ops[] = $this->pdfText($backOx + 269.0 * $scale, $tagOy + (self::CANVAS_H - 323.5) * $scale, 'App Store', 'F1', 15.2 * $scale, '0.067 0.094 0.153');

        // Close pure back artwork clip (NO outer acrylic shell)
        $ops[] = 'Q';

        // Back label beneath artwork
        $backCenterX = ($startX + $pureW + $gap) + $pureW / 2.0;
        $ops[] = $this->pdfCenteredText($backCenterX, 82.0, 'Sisi Belakang - Meowtopia', 'F1', 12.0, '0.180 0.145 0.125');

        // Subtle bottom divider & minimal brand footer
        $ops[] = '0.824 0.784 0.733 RG 0.6 w 36 38 m 805.89 38 l S';
        $ops[] = $this->pdfText(36.0, 23.0, $this->pdfAscii($payload), 'F2', 8.0, '0.431 0.396 0.365');
        $ops[] = $this->pdfText(686.0, 23.0, 'Meowtopia - Telkom University', 'F2', 8.0, '0.431 0.396 0.365');

        $stream = implode("\n", $ops) . "\n";

        return $this->assemblePdf($pageW, $pageH, $stream, $logoBytes, $logoW, $logoH);
    }

    /**
     * Draw ONLY the pure printed cat-head artwork face (clipped to ACRYLIC_INNER_BODY_PATH),
     * with NO outer clear acrylic border and NO keyring tab/hole.
     * Leaves the inner body clipping group (`q ... W n`) open so caller adds front/back artwork then `Q`.
     */
    private function buildPureTagBasePdf(float $ox, float $oy, float $s, bool $isFront): string
    {
        $out = [];

        // Begin pure printed face clip (caller closes with Q)
        $out[] = 'q ' . $this->svgPathToPdfOps(self::ACRYLIC_INNER_BODY_PATH, $ox, $oy, $s) . ' W n';

        // Warm cream base
        $out[] = '1.000 0.992 0.973 rg ' . $this->f($ox) . ' ' . $this->f($oy) . ' ' . $this->f(self::CANVAS_W * $s) . ' ' . $this->f(self::CANVAS_H * $s) . ' re f';

        // Calico orange waves matching reference photo
        $out[] = '0.969 0.510 0.106 rg ' . $this->svgPathToPdfOps(self::PATCH_TOP_LEFT_MAIN, $ox, $oy, $s) . ' f';
        $out[] = '1.000 0.620 0.173 rg ' . $this->svgPathToPdfOps(self::PATCH_TOP_LEFT_HIGHLIGHT, $ox, $oy, $s) . ' f';
        if ($isFront) {
            $out[] = '0.945 0.451 0.082 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_FRONT_MAIN, $ox, $oy, $s) . ' f';
            $out[] = '0.992 0.592 0.196 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_FRONT_LIGHT, $ox, $oy, $s) . ' f';
        } else {
            $out[] = '0.925 0.431 0.075 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_BACK_LEFT_MAIN, $ox, $oy, $s) . ' f';
            $out[] = '0.988 0.580 0.184 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_BACK_LEFT_LIGHT, $ox, $oy, $s) . ' f';
            $out[] = '0.969 0.510 0.106 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_BACK_RIGHT_MAIN, $ox, $oy, $s) . ' f';
            $out[] = '0.988 0.580 0.184 rg ' . $this->svgPathToPdfOps(self::PATCH_BOTTOM_BACK_RIGHT_LIGHT, $ox, $oy, $s) . ' f';
        }

        // Rounded white outer ear frames & coral-salmon inner ears
        $out[] = '1 1 1 rg ' . $this->svgPathToPdfOps(self::EAR_LEFT_WHITE, $ox, $oy, $s) . ' f';
        $out[] = '0.969 0.557 0.455 rg ' . $this->svgPathToPdfOps(self::EAR_LEFT_PINK, $ox, $oy, $s) . ' f';
        $out[] = '1 1 1 rg ' . $this->svgPathToPdfOps(self::EAR_RIGHT_WHITE, $ox, $oy, $s) . ' f';
        $out[] = '0.969 0.557 0.455 rg ' . $this->svgPathToPdfOps(self::EAR_RIGHT_PINK, $ox, $oy, $s) . ' f';

        return implode("\n", $out);
    }

    /**
     * Convert SVG path string (M, L, C, Q, Z) in 440x430 space into PDF vector path commands.
     */
    private function svgPathToPdfOps(string $path, float $ox, float $oy, float $scale): string
    {
        return $this->convertPathTokens($path, fn (float $x, float $y): array => [
            $ox + $x * $scale,
            $oy + (self::CANVAS_H - $y) * $scale,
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

    private function patchBottomFrontMain(): string
    {
        return self::PATCH_BOTTOM_FRONT_MAIN;
    }

    private function patchBottomFrontLight(): string
    {
        return self::PATCH_BOTTOM_FRONT_LIGHT;
    }

    private function patchBottomBackLeftMain(): string
    {
        return self::PATCH_BOTTOM_BACK_LEFT_MAIN;
    }

    private function patchBottomBackLeftLight(): string
    {
        return self::PATCH_BOTTOM_BACK_LEFT_LIGHT;
    }

    private function patchBottomBackRightMain(): string
    {
        return self::PATCH_BOTTOM_BACK_RIGHT_MAIN;
    }

    private function patchBottomBackRightLight(): string
    {
        return self::PATCH_BOTTOM_BACK_RIGHT_LIGHT;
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
