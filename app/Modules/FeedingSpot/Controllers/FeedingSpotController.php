<?php

namespace App\Modules\FeedingSpot\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cat\Models\Cat;
use App\Modules\Core\Services\PointService;
use App\Modules\Core\Services\ScanResolver;
use App\Modules\FeedingSpot\Events\FeedingVerified;
use App\Modules\FeedingSpot\Models\FeedingActivity;
use App\Modules\FeedingSpot\Models\FeedingAggregate;
use App\Modules\FeedingSpot\Models\FeedingEvidence;
use App\Modules\FeedingSpot\Models\FeedingSetting;
use App\Modules\FeedingSpot\Models\FeedingSpot;
use App\Modules\FeedingSpot\Services\FeedingRewardService;
use App\Modules\FeedingSpot\Services\FeedingRuleEngine;
use App\Modules\FeedingSpot\Services\FeedingSpotManagementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FeedingSpotController extends Controller
{
    public function __construct(
        private readonly ScanResolver $scanResolver,
        private readonly FeedingRuleEngine $ruleEngine,
        private readonly FeedingRewardService $rewardService,
        private readonly PointService $pointService,
    ) {}

    /**
     * GET /api/v1/feeding/spots
     * Daftar spot pemberian pakan aktif beserta waktu terakhir diberi makan (last_fed_at)
     * dan ringkasan agregat 14 hari terakhir (AFS-01, AFS-02, MEOW-6).
     */
    public function listSpots(Request $request): JsonResponse
    {
        $query = FeedingSpot::query()
            ->active()
            ->with([
                'latestAggregate',
                'cats:id,unique_code,name,color_pattern,primary_color,fur_pattern,gender,age_group,is_sterilized,is_vaccinated,presence_status,health_status,adoption_status,temperament,description,primary_photo_media_id',
            ])
            ->orderBy('name');

        if ($request->filled('territory_id')) {
            $query->where('territory_id', $request->string('territory_id'));
        }

        if ($request->filled('status') && in_array($request->string('status')->upper()->toString(), ['ACTIVE', 'MAINTENANCE', 'TEMPORARILY_UNAVAILABLE'], true)) {
            $query->where('status', $request->string('status')->upper()->toString());
        }

        $spots = $query->get();

        $territoryIds = $spots->pluck('territory_id')->filter()->unique()->values();
        $territoryMap = $territoryIds->isNotEmpty()
            ? DB::table('territories')
                ->whereIn('id', $territoryIds)
                ->select(['id', 'code', 'name'])
                ->get()
                ->keyBy('id')
            : collect();

        // Ambil waktu terakhir diberi makan (VERIFIED) per spot secara efisien
        $latestVerifiedMap = FeedingActivity::query()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->where('status', 'VERIFIED')
            ->selectRaw('spot_id, MAX(COALESCE(finalized_at, updated_at)) as last_fed_at')
            ->groupBy('spot_id')
            ->pluck('last_fed_at', 'spot_id');

        // Deteksi apakah ada pengajuan pakan yang sedang menunggu verifikasi (MEOW-25)
        $pendingSpotIds = FeedingActivity::query()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->where('status', 'UNDER_REVIEW')
            ->pluck('spot_id')
            ->unique()
            ->flip();

        $data = $spots->map(function (FeedingSpot $spot) use ($latestVerifiedMap, $territoryMap, $pendingSpotIds) {
            $territoryRow = $spot->territory_id ? ($territoryMap[$spot->territory_id] ?? null) : null;
            $hasPending = isset($pendingSpotIds[$spot->id]) || (($spot->latestAggregate?->pending_count ?? 0) > 0);

            return $this->formatSpotSummary(
                $spot,
                $latestVerifiedMap[$spot->id] ?? null,
                $territoryRow ? (array) $territoryRow : null,
                $hasPending
            );
        })->values();

        return ApiResponse::success($data, 'Daftar spot pemberian pakan berhasil diambil.');
    }

    /**
     * GET /api/v1/feeding/favorites
     * Mengembalikan daftar ID spot favorit aktif milik pengguna yang sedang login.
     */
    public function listFavorites(Request $request): JsonResponse
    {
        $spotIds = DB::table('feeding_spot_favorites')
            ->join('feeding_spots', 'feeding_spots.id', '=', 'feeding_spot_favorites.spot_id')
            ->where('feeding_spot_favorites.user_id', $request->user()->id)
            ->where('feeding_spots.status', '!=', 'INACTIVE')
            ->orderByDesc('feeding_spot_favorites.created_at')
            ->pluck('feeding_spot_favorites.spot_id')
            ->values();

        return ApiResponse::success($spotIds, 'Daftar spot favorit berhasil diambil.');
    }

    /**
     * POST /api/v1/feeding/spots/{id}/favorite
     * Menambahkan spot aktif ke daftar favorit pengguna (idempoten).
     */
    public function addFavorite(Request $request, string $id): JsonResponse
    {
        $spot = FeedingSpot::query()
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('code', $id);
            })
            ->first();

        if (!$spot || $spot->status === 'INACTIVE') {
            return ApiResponse::error('Titik feeding spot tidak ditemukan atau sudah tidak aktif.', 404, 'SPOT_NOT_FOUND');
        }

        $now = now();
        DB::table('feeding_spot_favorites')->insertOrIgnore([
            'id' => (string) Str::ulid(),
            'user_id' => $request->user()->id,
            'spot_id' => $spot->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return ApiResponse::success(
            ['spot_id' => $spot->id, 'is_favorite' => true],
            'Spot ditambahkan ke favorit.'
        );
    }

    /**
     * DELETE /api/v1/feeding/spots/{id}/favorite
     * Menghapus spot dari daftar favorit pengguna (idempoten).
     */
    public function removeFavorite(Request $request, string $id): JsonResponse
    {
        $spot = FeedingSpot::query()
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('code', $id);
            })
            ->first();

        if (!$spot) {
            return ApiResponse::error('Titik feeding spot tidak ditemukan.', 404, 'SPOT_NOT_FOUND');
        }

        DB::table('feeding_spot_favorites')
            ->where('user_id', $request->user()->id)
            ->where('spot_id', $spot->id)
            ->delete();

        return ApiResponse::success(
            ['spot_id' => $spot->id, 'is_favorite' => false],
            'Spot dihapus dari favorit.'
        );
    }

    /**
     * GET /api/v1/feeding/spots/{id}
     * Detail spot pemberian pakan beserta waktu terakhir diberi makan (last_fed_at),
     * agregat 14 hari, dan aktivitas terverifikasi terbaru (AFS-02, MEOW-6).
     */
    public function showSpot(string $id): JsonResponse
    {
        $spot = FeedingSpot::query()
            ->with([
                'latestAggregate',
                'cats:id,unique_code,name,color_pattern,primary_color,fur_pattern,gender,age_group,is_sterilized,is_vaccinated,presence_status,health_status,adoption_status,temperament,description,primary_photo_media_id',
            ])
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('code', $id);
            })
            ->first();

        if (!$spot || $spot->status === 'INACTIVE') {
            return ApiResponse::error('Titik feeding spot tidak ditemukan atau sudah tidak aktif.', 404, 'SPOT_NOT_FOUND');
        }

        $recentActivities = FeedingActivity::query()
            ->where('spot_id', $spot->id)
            ->where('status', 'VERIFIED')
            ->with(['user:id,name', 'cat:id,unique_code,name'])
            ->orderByDesc('finalized_at')
            ->limit(10)
            ->get();

        $lastFedAt = $recentActivities->first()?->finalized_at
            ?? $recentActivities->first()?->updated_at;

        $hasPending = FeedingActivity::query()
            ->where('spot_id', $spot->id)
            ->where('status', 'UNDER_REVIEW')
            ->exists() || (($spot->latestAggregate?->pending_count ?? 0) > 0);

        $summary = $this->formatSpotSummary(
            $spot,
            $lastFedAt ? (is_string($lastFedAt) ? $lastFedAt : $lastFedAt->toIso8601String()) : null,
            $spot->territory_data,
            $hasPending
        );

        $summary['cats'] = $spot->cats->map(fn ($c) => $this->formatSpotCat($c))->values();

        $summary['recent_activities'] = $recentActivities->map(fn (FeedingActivity $a) => [
            'id' => $a->id,
            'food_type' => $a->food_type,
            'food_amount' => $a->food_amount,
            'notes' => $a->notes,
            'verified_at' => $a->finalized_at?->toIso8601String() ?? $a->updated_at?->toIso8601String(),
            'feeder_name' => $a->user?->name ?? 'Relawan Kampus',
            'cat' => $a->cat ? [
                'id' => $a->cat->id,
                'unique_code' => $a->cat->unique_code,
                'name' => $a->cat->name,
            ] : null,
        ])->values();

        return ApiResponse::success($summary, 'Detail spot pemberian pakan berhasil diambil.');
    }

    /**
     * GET /spots/{id}
     * Halaman publik ringkas untuk tautan berbagi spot dengan metadata Open Graph.
     */
    public function publicSharePage(string $id)
    {
        $trimmed = trim($id);
        $upper = Str::upper($trimmed);

        $spot = FeedingSpot::query()
            ->with([
                'cats' => fn ($q) => $q
                    ->select([
                        'cats.id',
                        'cats.unique_code',
                        'cats.name',
                        'cats.gender',
                        'cats.age_group',
                        'cats.primary_photo_media_id',
                    ])
                    ->whereNull('cats.deleted_at')
                    ->orderBy('cats.name'),
            ])
            ->where(function ($q) use ($trimmed, $upper) {
                $q->where('id', $trimmed)
                    ->orWhereRaw('UPPER(code) = ?', [$upper]);
            })
            ->first();

        if (!$spot || $spot->status === 'INACTIVE') {
            abort(404);
        }

        $latestVerified = FeedingActivity::query()
            ->where('spot_id', $spot->id)
            ->where('status', 'VERIFIED')
            ->orderByDesc('finalized_at')
            ->first(['finalized_at', 'updated_at']);

        $lastFedRaw = $latestVerified?->finalized_at ?? $latestVerified?->updated_at;
        $lastFedAt = $lastFedRaw ? Carbon::parse($lastFedRaw)->timezone('Asia/Jakarta') : null;

        $isClosed = in_array($spot->status, ['TEMPORARILY_UNAVAILABLE', 'MAINTENANCE'], true);
        $hoursSince = $lastFedAt ? $lastFedAt->diffInMinutes(now('Asia/Jakarta')) / 60.0 : null;

        if ($isClosed) {
            $statusKey = 'closed';
            $statusLabel = 'Tutup sementara';
            $ogTitle = "{$spot->name} sedang tutup sementara · Meowtopia";
        } elseif ($hoursSince === null || $hoursSince > 6.0) {
            $statusKey = 'empty';
            $statusLabel = 'Makanan kosong';
            $ogTitle = "{$spot->name} butuh diisi pakan · Meowtopia";
        } elseif ($hoursSince > 3.0) {
            $statusKey = 'low';
            $statusLabel = 'Mungkin sedikit';
            $ogTitle = "{$spot->name}: pakan mungkin mulai menipis · Meowtopia";
        } else {
            $statusKey = 'fresh';
            $statusLabel = 'Baru diisi';
            $ogTitle = "{$spot->name} baru saja diisi · Meowtopia";
        }

        $lastFedLabel = $this->formatRelativeLastFed($lastFedAt);
        $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
            (float) $spot->latitude,
            (float) $spot->longitude,
            $spot->code,
            $spot->name
        );
        $locationName = $campusLoc['name'] ?: 'Telkom University';

        $genderLabels = [
            'MALE' => 'Jantan',
            'FEMALE' => 'Betina',
            'UNKNOWN' => null,
        ];
        $ageLabels = [
            'KITTEN' => 'Anak kucing',
            'JUVENILE' => 'Remaja',
            'ADULT' => 'Dewasa',
            'SENIOR' => 'Senior',
            'UNKNOWN' => null,
        ];

        $cats = $spot->cats->map(function ($cat) use ($genderLabels, $ageLabels) {
            $metaParts = array_values(array_filter([
                $genderLabels[strtoupper((string) ($cat->gender ?? ''))] ?? null,
                $ageLabels[strtoupper((string) ($cat->age_group ?? ''))] ?? null,
            ]));

            return [
                'name' => $cat->name,
                'meta' => implode(' · ', $metaParts),
                'photo_url' => !empty($cat->primary_photo_media_id)
                    ? url("/api/v1/cats/{$cat->id}/photos/{$cat->primary_photo_media_id}")
                    : null,
            ];
        })->values()->all();

        $firstCatPhoto = collect($cats)->pluck('photo_url')->filter()->first();
        $heroImageUrl = $spot->image_url ?: $firstCatPhoto;
        $ogImageUrl = $heroImageUrl ?: url('/api/v1/feeding/assets/logo.jpg');
        $logoUrl = url('/api/v1/feeding/assets/logo.jpg');

        $catNames = collect($cats)->pluck('name')->filter()->take(3)->values()->all();
        $catHint = '';
        if (count($catNames) === 1) {
            $catHint = "Ada {$catNames[0]} yang sering mampir di sini. ";
        } elseif (count($catNames) > 1) {
            $lastCat = array_pop($catNames);
            $catHint = 'Ada ' . implode(', ', $catNames) . " dan {$lastCat} di sekitar sini. ";
        }

        if ($isClosed) {
            $reason = trim((string) ($spot->status_reason ?? ''));
            $ogDescription = $reason !== ''
                ? "Spot di {$locationName} sedang tutup sementara: {$reason}."
                : "Spot di {$locationName} sedang perawatan sementara. Cek lokasi dan informasi terbaru di Meowtopia.";
        } else {
            $ogDescription = "Lokasi: {$locationName}. {$catHint}Status saat ini: {$statusLabel} ({$lastFedLabel}). Cek arah lokasi di Meowtopia.";
        }

        $mapsUrl = sprintf(
            'https://www.google.com/maps/search/?api=1&query=%s,%s',
            rawurlencode((string) $spot->latitude),
            rawurlencode((string) $spot->longitude)
        );
        $shareUrl = url('/spots/' . rawurlencode($spot->code));

        return response()->view('feeding-spot::public-spot-share', [
            'spot' => $spot,
            'locationName' => $locationName,
            'statusKey' => $statusKey,
            'statusLabel' => $statusLabel,
            'lastFedLabel' => $lastFedLabel,
            'isClosed' => $isClosed,
            'cats' => $cats,
            'heroImageUrl' => $heroImageUrl,
            'ogImageUrl' => $ogImageUrl,
            'logoUrl' => $logoUrl,
            'ogTitle' => $ogTitle,
            'ogDescription' => $ogDescription,
            'shareUrl' => $shareUrl,
            'mapsUrl' => $mapsUrl,
        ]);
    }

    private function formatRelativeLastFed(?Carbon $lastFedAt): string
    {
        if (!$lastFedAt) {
            return 'Belum ada catatan';
        }

        $minutes = max(0, (int) $lastFedAt->diffInMinutes(now('Asia/Jakarta')));
        if ($minutes < 1) {
            return 'Baru saja';
        }
        if ($minutes < 60) {
            return "{$minutes} menit lalu";
        }
        $hours = intdiv($minutes, 60);
        if ($hours < 24) {
            return "{$hours} jam lalu";
        }
        $days = intdiv($hours, 24);
        if ($days <= 7) {
            return "{$days} hari lalu";
        }

        return $lastFedAt->format('d M Y, H:i') . ' WIB';
    }

    /**
     * GET /api/v1/feeding/spots/{id}/photo
     * Tampilkan foto dokumentasi visual feeding spot (MEOW-21).
     */
    public function serveSpotPhoto(string $id)
    {
        $spot = FeedingSpot::query()
            ->where('id', $id)
            ->orWhere('code', $id)
            ->first();

        if (!$spot || (empty($spot->photo_media_id) && empty($spot->photo_path))) {
            return ApiResponse::error('Foto feeding spot tidak ditemukan.', 404, 'PHOTO_NOT_FOUND');
        }

        $diskName = config('filesystems.default', 'local');
        $path = $spot->photo_path;
        $mime = 'image/jpeg';

        if (!empty($spot->photo_media_id)) {
            $media = DB::table('media_files')->where('id', $spot->photo_media_id)->first();
            if ($media) {
                $diskName = $media->disk ?: $diskName;
                $path = $media->path ?: $path;
                $mime = $media->mime ?: $mime;
            }
        }

        if ($path && \Illuminate\Support\Facades\Storage::disk($diskName)->exists($path)) {
            return response(\Illuminate\Support\Facades\Storage::disk($diskName)->get($path), 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }

        return ApiResponse::error('Berkas foto feeding spot tidak ditemukan di penyimpanan.', 404, 'PHOTO_NOT_FOUND');
    }

    /**
     * POST /api/v1/feeding/activities †
     * Buka sesi pemberian makan dengan memindai QR spot resmi (AFS-03, IT-03, MEOW-8).
     */
    public function startSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:255'],
        ]);

        $rawToken = trim($validated['qr_token']);

        // IT-03 & AFS-03: Jika QR berprefiks MTP1.C. (QR kalung kucing), tolak dengan QR_WRONG_TYPE
        if (str_starts_with($rawToken, 'MTP1.C.')) {
            return ApiResponse::error(
                'QR yang dipindai adalah QR kalung kucing, bukan QR feeding spot.',
                422,
                'QR_WRONG_TYPE'
            );
        }

        // Jika berprefiks MTP1. namun bukan MTP1.S.<token> yang sah, tolak dengan QR_INVALID
        if (str_starts_with($rawToken, 'MTP1.')) {
            $parts = explode('.', $rawToken);
            if (count($parts) !== 3 || $parts[1] !== 'S' || trim($parts[2]) === '') {
                return ApiResponse::error(
                    'Format kode QR tidak dikenali. Gunakan QR resmi titik pakan Meowtopia (MTP1.S.*).',
                    422,
                    'QR_INVALID'
                );
            }
        }

        $cleanToken = str_starts_with($rawToken, 'SPOT:')
            ? substr($rawToken, 5)
            : (str_starts_with($rawToken, 'MTP1.S.') ? substr($rawToken, 7) : $rawToken);

        // Cek terlebih dahulu apakah token tersebut merupakan token QR spot lama yang telah dicabut (QR_REVOKED)
        if (app(\App\Modules\FeedingSpot\Services\FeedingSpotManagementService::class)->isRevokedSpotQrToken($cleanToken)) {
            return ApiResponse::error(
                'Kode QR spot ini sudah dicabut atau diganti oleh admin. Silakan pindai stiker QR terbaru di lokasi atau gunakan kode manual spot.',
                422,
                'QR_REVOKED'
            );
        }

        $spot = null;

        try {
            $resolved = $this->scanResolver->resolve($rawToken);
            if (($resolved['type'] ?? null) === 'cat') {
                return ApiResponse::error(
                    'QR yang dipindai adalah QR kalung kucing, bukan QR feeding spot.',
                    422,
                    'QR_WRONG_TYPE'
                );
            }
            if (($resolved['type'] ?? null) === 'spot' && !empty($resolved['id'])) {
                $spot = FeedingSpot::find($resolved['id']);
            }
        } catch (\Throwable) {
            // Fallback untuk raw qr_token atau format SPOT:<CODE>
            $spot = FeedingSpot::where('qr_token', $cleanToken)
                ->orWhere('code', strtoupper($cleanToken))
                ->first();
        }

        if (!$spot) {
            return ApiResponse::error('Token QR spot atau kode manual tidak valid.', 422, 'QR_INVALID');
        }

        if ($spot->status !== 'ACTIVE') {
            return ApiResponse::error(
                'Spot sedang dalam perawatan atau tidak aktif.',
                422,
                'SPOT_UNAVAILABLE'
            );
        }

        $user = $request->user();

        $now = now();
        $intentMinutes = (int) FeedingSetting::getFloat('intent_window_minutes', 15.0);
        $finalizeMinutes = (int) FeedingSetting::getFloat('finalize_window_minutes', 60.0);
        $intentDeadline = $now->copy()->addMinutes($intentMinutes);
        $finalizeDeadline = $now->copy()->addMinutes($finalizeMinutes);

        [$activity, $initialSnapshot] = DB::transaction(function () use ($user, $spot, $now, $intentDeadline, $finalizeDeadline) {
            $activity = FeedingActivity::create([
                'user_id' => $user->id,
                'spot_id' => $spot->id,
                'location_lat' => $spot->latitude,
                'location_lng' => $spot->longitude,
                'status' => 'DRAFT',
                'reward_status' => 'PENDING',
                'potential_points' => 0,
                'scanned_at' => $now,
                'intent_deadline_at' => $intentDeadline,
                'finalize_deadline_at' => $finalizeDeadline,
            ]);

            $snapshot = $this->rewardService->calculateRewardSnapshot($activity, $now);
            $activity->update([
                'potential_points' => (int) ($snapshot['dynamic_points'] ?? 0),
                'reward_snapshot' => array_merge($snapshot, [
                    'points_awarded' => 0,
                    'reward_capped' => (bool) ($snapshot['reward_capped'] ?? false),
                ]),
            ]);

            return [$activity->fresh(), $snapshot];
        });

        $spot->loadMissing([
            'latestAggregate',
            'cats:id,unique_code,name,color_pattern,primary_color,fur_pattern,gender,age_group,is_sterilized,is_vaccinated,presence_status,health_status,adoption_status,temperament,description,primary_photo_media_id',
        ]);

        return ApiResponse::created([
            'id' => $activity->id,
            'activity_id' => $activity->id,
            'spot_id' => $spot->id,
            'feeding_record_ref' => $activity->feeding_record_ref,
            'status' => $activity->status,
            'reward_status' => $activity->reward_status,
            'potential_points' => (int) $activity->potential_points,
            'reward_capped' => (bool) ($initialSnapshot['reward_capped'] ?? false),
            'spot' => $this->formatSpotSummary($spot),
            'scanned_at' => $activity->scanned_at->toIso8601String(),
            'intent_deadline_at' => $intentDeadline->toIso8601String(),
            'finalize_deadline_at' => $finalizeDeadline->toIso8601String(),
        ], 'Sesi pemberian pakan berhasil dibuka.');
    }

    /**
     * POST /api/v1/feeding/activities/{id}/intent †
     * Konfirmasi niat memberi makan dalam batas waktu 15 menit sejak scan QR (AFS-04, MEOW-9).
     */
    public function confirmIntent(Request $request, string $id): JsonResponse
    {
        $activity = FeedingActivity::find($id);
        if (!$activity) {
            return ApiResponse::error('Sesi pemberian pakan tidak ditemukan.', 404, 'ACTIVITY_NOT_FOUND');
        }

        if ($activity->user_id !== $request->user()->id) {
            return ApiResponse::error('Anda tidak memiliki akses ke sesi ini.', 403, 'FORBIDDEN');
        }

        if ($activity->status !== 'DRAFT') {
            return ApiResponse::error(
                "Sesi tidak dapat dikonfirmasi karena sudah berstatus {$activity->status}.",
                422,
                'INVALID_SESSION_STATUS'
            );
        }

        $intentMinutes = (int) FeedingSetting::getFloat('intent_window_minutes', 15.0);
        $isExpired = ($activity->intent_deadline_at && now()->greaterThan($activity->intent_deadline_at))
            || ($activity->scanned_at && $activity->scanned_at->diffInMinutes(now()) > $intentMinutes);

        if ($isExpired) {
            $activity->update(['status' => 'EXPIRED']);

            return ApiResponse::error(
                "Batas waktu konfirmasi intent ({$intentMinutes} menit) telah berakhir. Silakan scan ulang QR spot.",
                422,
                'SESSION_EXPIRED'
            );
        }

        if (!$activity->intent_at) {
            $activity->update(['intent_at' => now()]);
        }

        $finalizeMinutes = (int) FeedingSetting::getFloat('finalize_window_minutes', 60.0);
        $finalizeDeadline = $activity->finalize_deadline_at
            ?? ($activity->scanned_at ? $activity->scanned_at->copy()->addMinutes($finalizeMinutes) : now()->addMinutes($finalizeMinutes));

        return ApiResponse::success([
            'activity_id' => $activity->id,
            'status' => $activity->status,
            'reward_status' => $activity->reward_status,
            'potential_points' => (int) $activity->potential_points,
            'intent_confirmed_at' => $activity->intent_at->toIso8601String(),
            'finalize_deadline_at' => $finalizeDeadline->toIso8601String(),
        ], 'Niat pemberian pakan berhasil dikonfirmasi.');
    }

    /**
     * POST /api/v1/feeding/activities/{id}/finalize †
     * Finalisasi sesi pemberian makan, simpan 1-3 bukti foto, jalankan FeedingRuleEngine,
     * kreditkan poin via PointService::award jika VERIFIED, dan catat sighting opsional (AFS-05, AFS-06, AFS-10, AFS-13, MEOW-11).
     */
    public function finalizeSession(Request $request, string $id): JsonResponse
    {
        $activity = FeedingActivity::with(['spot', 'user'])->find($id);
        if (!$activity) {
            return ApiResponse::error('Sesi pemberian pakan tidak ditemukan.', 404, 'ACTIVITY_NOT_FOUND');
        }

        if ($activity->user_id !== $request->user()->id) {
            return ApiResponse::error('Anda tidak memiliki akses ke sesi ini.', 403, 'FORBIDDEN');
        }

        // Idempotent replay jika sesi sudah difinalisasi
        if (in_array($activity->status, ['VERIFIED', 'UNDER_REVIEW', 'REJECTED'], true)) {
            $pointsAwarded = (int) ($activity->reward_snapshot['points_awarded']
                ?? ($activity->reward_status === 'CREDITED' ? ($activity->potential_points ?? 0) : 0));
            return ApiResponse::success([
                'id' => $activity->id,
                'activity_id' => $activity->id,
                'feeding_record_ref' => $activity->feeding_record_ref,
                'spot_id' => $activity->spot_id,
                'status' => $activity->status,
                'reward_status' => $activity->reward_status,
                'points_awarded' => $pointsAwarded,
                'credited_points' => $pointsAwarded,
                'potential_points' => (int) ($activity->potential_points ?? 0),
                'reward_capped' => (bool) ($activity->reward_snapshot['reward_capped'] ?? false),
                'food_type' => $activity->food_type,
                'food_amount' => $activity->food_amount,
                'notes' => $activity->notes,
                'cat_id' => $activity->cat_id,
                'submitted_at' => $activity->finalized_at?->toIso8601String(),
                'is_replay' => true,
            ], 'Sesi pemberian pakan telah difinalisasi sebelumnya.');
        }

        $finalizeMinutes = (int) FeedingSetting::getFloat('finalize_window_minutes', 60.0);
        $isExpired = ($activity->finalize_deadline_at && now()->greaterThan($activity->finalize_deadline_at))
            || ($activity->scanned_at && $activity->scanned_at->diffInMinutes(now()) > $finalizeMinutes);

        if ($isExpired) {
            $activity->update(['status' => 'EXPIRED']);

            return ApiResponse::error(
                "Batas waktu finalisasi sesi ({$finalizeMinutes} menit) telah berakhir. Silakan scan ulang QR spot.",
                422,
                'SESSION_EXPIRED'
            );
        }

        $validated = $request->validate([
            'media_ids' => ['required', 'array', 'min:1', 'max:3'],
            'media_ids.*' => ['required', 'string', 'size:26', 'exists:media_files,id'],
            'food_type' => ['nullable', 'string', 'max:64'],
            'food_amount' => ['nullable', 'string', 'max:64'],
            'cat_id' => ['nullable', 'string', 'size:26', Rule::exists('cats', 'id')->whereNull('deleted_at')],
            'cat_code' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Pastikan seluruh foto milik user ini dan bertipe feeding_proof
        $mediaRows = DB::table('media_files')
            ->whereIn('id', $validated['media_ids'])
            ->get();

        if ($mediaRows->count() !== count($validated['media_ids'])) {
            return ApiResponse::error('Salah satu bukti foto tidak ditemukan.', 422, 'INVALID_EVIDENCE');
        }

        foreach ($mediaRows as $mRow) {
            if ($mRow->owner_id !== $request->user()->id) {
                return ApiResponse::error('Bukti foto harus diunggah oleh Anda sendiri.', 403, 'FORBIDDEN');
            }
            if ($mRow->purpose !== 'feeding_proof') {
                return ApiResponse::error('Tipe media bukan bukti pakan resmi.', 422, 'INVALID_EVIDENCE');
            }
        }

        // Resolusi opsional kucing (AFS-10): dukung ULID cat_id, unique_code (case-insensitive), dan QR MTP1.C.<token>
        $catId = $validated['cat_id'] ?? null;
        if (!$catId && !empty($validated['cat_code'])) {
            $rawCatCode = trim((string) $validated['cat_code']);
            if (str_starts_with($rawCatCode, 'MTP1.C.')) {
                try {
                    $resolvedCat = $this->scanResolver->resolve($rawCatCode);
                    if (($resolvedCat['type'] ?? null) === 'cat' && !empty($resolvedCat['id'])) {
                        $catId = (string) $resolvedCat['id'];
                    }
                } catch (\Throwable) {
                    // Kegagalan layanan kucing tidak boleh menggagalkan pengajuan pakan (AFS-10)
                }
            }
            if (!$catId) {
                $cat = Cat::whereRaw('LOWER(unique_code) = ?', [mb_strtolower($rawCatCode, 'UTF-8')])->first();
                $catId = $cat?->id;
            }
        }

        $resultPayload = DB::transaction(function () use ($activity, $validated, $catId) {
            if (!$activity->intent_at) {
                $activity->intent_at = now();
            }

            $activity->food_type = $validated['food_type'] ?? 'dry_food';
            $activity->food_amount = $validated['food_amount'] ?? '1 mangkuk';
            $activity->cat_id = $catId;
            $activity->finalized_at = now();
            $activity->save();

            // Simpan 1-3 bukti foto
            FeedingEvidence::where('activity_id', $activity->id)->delete();
            foreach (array_values($validated['media_ids']) as $index => $mediaId) {
                FeedingEvidence::create([
                    'activity_id' => $activity->id,
                    'media_id' => $mediaId,
                    'captured_at' => now(),
                    'sort_order' => $index,
                ]);
            }

            // Jalankan FeedingRuleEngine (Aturan R1, R2, R4, R5, R6, R8 tanpa GPS)
            $evaluation = $this->ruleEngine->evaluateAndRecord($activity, $validated['media_ids']);

            // Catat sighting opsional kucing di spot (AFS-13)
            if ($catId) {
                DB::table('cat_sightings')->insert([
                    'id' => (string) Str::ulid(),
                    'cat_id' => $catId,
                    'user_id' => $activity->user_id,
                    'source' => 'feeding',
                    'location_lat' => $activity->location_lat,
                    'location_lng' => $activity->location_lng,
                    'occurred_at' => now(),
                    'metadata' => json_encode([
                        'spot_id' => $activity->spot_id,
                        'activity_id' => $activity->id,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('cats')->where('id', $catId)->update([
                    'last_seen_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $notes = $validated['notes'] ?? null;
            $formulaSnapshot = $this->rewardService->calculateRewardSnapshot($activity, $activity->finalized_at);
            $potentialPoints = (int) ($formulaSnapshot['dynamic_points'] ?? 0);

            // Wajib validasi manusia (tanpa auto-ACC): hasil valid selalu UNDER_REVIEW (PENDING) atau REJECTED bila gagal keras
            $rewardStatus = $evaluation['status'] === 'UNDER_REVIEW' ? 'PENDING' : 'NOT_ELIGIBLE';
            $activity->update([
                'status' => $evaluation['status'],
                'reward_status' => $rewardStatus,
                'potential_points' => $evaluation['status'] === 'UNDER_REVIEW' ? $potentialPoints : 0,
                'reward_snapshot' => array_merge($formulaSnapshot, [
                    'points_awarded' => 0,
                    'reward_capped' => (bool) ($formulaSnapshot['reward_capped'] ?? false),
                    'notes' => $notes,
                ]),
            ]);

            $this->refreshSpotAggregate($activity->spot_id);

            return [
                'id' => $activity->id,
                'activity_id' => $activity->id,
                'feeding_record_ref' => $activity->feeding_record_ref,
                'spot_id' => $activity->spot_id,
                'status' => $activity->status,
                'reward_status' => $activity->reward_status,
                'points_awarded' => 0,
                'credited_points' => 0,
                'potential_points' => $evaluation['status'] === 'UNDER_REVIEW' ? $potentialPoints : 0,
                'reward_capped' => (bool) ($formulaSnapshot['reward_capped'] ?? false),
                'food_type' => $activity->food_type,
                'food_amount' => $activity->food_amount,
                'notes' => $notes,
                'cat_id' => $activity->cat_id,
                'flags' => $evaluation['flags'],
                'is_flagged' => FeedingRuleEngine::hasSuspiciousFlags($evaluation['flags']),
                'rules' => $evaluation['results'],
                'submitted_at' => $activity->finalized_at->toIso8601String(),
                'verified_at' => null,
            ];
        });

        $msg = $resultPayload['status'] === 'REJECTED'
            ? 'Pengajuan pemberian pakan ditolak karena tidak memenuhi syarat sesi.'
            : 'Bukti pemberian pakan berhasil dikirim dan sedang menunggu validasi reviewer.';

        return ApiResponse::success($resultPayload, $msg);
    }

    /**
     * POST /api/v1/feeding/activities/{id}/appeal †
     * Ajukan banding atas pengajuan pemberian pakan yang ditolak agar ditinjau ulang oleh reviewer (AFS-12).
     */
    public function appealActivity(Request $request, string $id): JsonResponse
    {
        $activity = FeedingActivity::find($id);
        if (!$activity) {
            return ApiResponse::error('Aktivitas pemberian pakan tidak ditemukan.', 404, 'ACTIVITY_NOT_FOUND');
        }

        if ($activity->user_id !== $request->user()->id) {
            return ApiResponse::error('Anda tidak memiliki akses untuk mengajukan banding pada aktivitas ini.', 403, 'FORBIDDEN');
        }

        if ($activity->appeal_status === 'PENDING') {
            return ApiResponse::error('Banding untuk aktivitas ini sedang dalam proses peninjauan.', 409, 'APPEAL_ALREADY_PENDING');
        }

        if ($activity->status !== 'REJECTED') {
            return ApiResponse::error('Banding hanya dapat diajukan untuk aktivitas yang berstatus ditolak (REJECTED).', 422, 'INVALID_SESSION_STATUS');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $reason = trim($validated['reason']);

        DB::transaction(function () use ($activity, $reason, $request) {
            $flags = $activity->flags ?? [];
            if (!in_array('USER_APPEAL', $flags, true)) {
                $flags[] = 'USER_APPEAL';
            }

            $activity->update([
                'status' => 'UNDER_REVIEW',
                'reward_status' => 'PENDING',
                'appeal_status' => 'PENDING',
                'appeal_reason' => $reason,
                'appealed_at' => now(),
                'flags' => array_values($flags),
            ]);

            DB::table('audit_logs')->insert([
                'id' => (string) Str::ulid(),
                'actor_id' => $request->user()->id,
                'action' => 'FEEDING_ACTIVITY_APPEALED',
                'subject_type' => 'feeding_activity',
                'subject_id' => $activity->id,
                'result' => 'SUCCESS',
                'reason' => json_encode([
                    'feeding_record_ref' => $activity->feeding_record_ref,
                    'appeal_reason' => $reason,
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->refreshSpotAggregate($activity->spot_id);
        });

        $activity->refresh();

        return ApiResponse::success([
            'activity_id' => $activity->id,
            'feeding_record_ref' => $activity->feeding_record_ref,
            'status' => $activity->status,
            'reward_status' => $activity->reward_status,
            'appeal_status' => $activity->appeal_status,
            'appeal_reason' => $activity->appeal_reason,
            'appealed_at' => $activity->appealed_at?->toIso8601String(),
        ], 'Pengajuan banding berhasil dikirim dan masuk kembali ke antrean review.');
    }

    /**
     * GET /api/v1/feeding/activities/mine
     * Riwayat pemberian makan milik pengguna yang sedang login dengan pemisahan
     * status kegiatan (status) dan status poin (reward_status) (AFS-08, MEOW-13).
     */
    public function myActivities(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = FeedingActivity::query()
            ->where('user_id', $user->id)
            ->with([
                'spot:id,code,name,latitude,longitude,status,photo_media_id,photo_path',
                'cat:id,unique_code,name',
                'evidences',
                'latestReview',
            ])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->upper()->toString());
        } else {
            // Sesi DRAFT (baru scan QR belum kirim bukti) dan EXPIRED bukan riwayat pengajuan terkirim.
            $query->whereNotIn('status', ['DRAFT', 'EXPIRED']);
        }

        $activities = $query->limit(50)->get();

        $mediaIds = $activities->pluck('evidences')->flatten()->pluck('media_id')->filter()->unique()->values();
        $mediaMap = $mediaIds->isNotEmpty()
            ? DB::table('media_files')->whereIn('id', $mediaIds)->get()->keyBy('id')
            : collect();

        $data = $activities->map(function (FeedingActivity $a) use ($mediaMap) {
            $spotLoc = $a->spot
                ? FeedingSpotManagementService::resolveCampusLocation(
                    (float) $a->spot->latitude,
                    (float) $a->spot->longitude,
                    $a->spot->code,
                    $a->spot->name
                )
                : null;

            return [
                'id' => $a->id,
                'feeding_record_ref' => $a->feeding_record_ref,
                'spot_id' => $a->spot_id,
                'spot' => $a->spot ? [
                    'id' => $a->spot->id,
                    'code' => $a->spot->code,
                    'name' => $a->spot->name,
                    'location_number' => $spotLoc['number'],
                    'location_name' => $spotLoc['name'],
                    'latitude' => (float) $a->spot->latitude,
                    'longitude' => (float) $a->spot->longitude,
                    'status' => $a->spot->status,
                    'photo_url' => $a->spot->image_url,
                    'image_url' => $a->spot->image_url,
                ] : null,
                'status' => $a->status,
                'reward_status' => $a->reward_status,
                'points_awarded' => $a->points_awarded,
                'potential_points' => (int) $a->potential_points,
                'reward_capped' => $a->reward_capped,
                'food_type' => $a->food_type,
                'food_amount' => $a->food_amount,
                'notes' => $a->notes,
                'cat_id' => $a->cat_id,
                'cat' => $a->cat ? [
                    'id' => $a->cat->id,
                    'unique_code' => $a->cat->unique_code,
                    'name' => $a->cat->name,
                ] : null,
                'evidences' => $a->evidences->map(function (FeedingEvidence $ev) use ($mediaMap) {
                    $m = $mediaMap[$ev->media_id] ?? null;

                    return [
                        'id' => $ev->id,
                        'media_id' => $ev->media_id,
                        'path' => $m->path ?? null,
                        'signed_url' => $ev->signed_url,
                        'sort_order' => $ev->sort_order,
                    ];
                })->values(),
                'flags' => $a->flags ?? [],
                'is_flagged' => FeedingRuleEngine::hasSuspiciousFlags($a->flags ?? []),
                'appeal_status' => $a->appeal_status ?? 'NONE',
                'appeal_reason' => $a->appeal_reason,
                'appealed_at' => $a->appealed_at?->toIso8601String(),
                'rejection_reason' => $a->rejection_reason,
                'scanned_at' => $a->scanned_at?->toIso8601String(),
                'intent_confirmed_at' => $a->intent_at?->toIso8601String(),
                'submitted_at' => $a->finalized_at?->toIso8601String(),
                'verified_at' => $a->status === 'VERIFIED' ? $a->finalized_at?->toIso8601String() : null,
                'reviewed_at' => $a->latestReview?->created_at?->toIso8601String(),
            ];
        })->values();

        return ApiResponse::success($data, 'Riwayat aktivitas pemberian pakan berhasil diambil.');
    }

    /**
     * GET /api/v1/feeding/heatmap
     * Agregat distribusi pemberian makan harian 24 jam (diperbarui setiap 00:00 WIB) per spot & ringkasan zona (AFS-09, MEOW-13).
     * Memisahkan secara jelas jumlah aktivitas terverifikasi (verified_count) dan yang masih direview (pending_count).
     */
    public function heatmap(): JsonResponse
    {
        $spots = FeedingSpot::query()
            ->active()
            ->with(['latestAggregate'])
            ->orderBy('name')
            ->get();

        // Rentang harian 24 jam (mulai 00:00 WIB hari ini)
        $windowStart = now()->timezone('Asia/Jakarta')->startOfDay()->utc();
        $targetDaily = max(1.0, FeedingSetting::getFloat('target_daily_feedings', FeedingSetting::getFloat('target_feedings_daily', 3.0)));

        $verifiedCounts = FeedingActivity::query()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->where('status', 'VERIFIED')
            ->where('finalized_at', '>=', $windowStart)
            ->selectRaw('spot_id, COUNT(*) as total, MAX(finalized_at) as last_fed_at')
            ->groupBy('spot_id')
            ->get()
            ->keyBy('spot_id');

        // Waktu pemberian makan terverifikasi terakhir lintas hari agar status 3j/6j tetap akurat saat melewati tengah malam
        $lastFedAllTime = FeedingActivity::query()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->where('status', 'VERIFIED')
            ->whereNotNull('finalized_at')
            ->selectRaw('spot_id, MAX(finalized_at) as last_fed_at')
            ->groupBy('spot_id')
            ->pluck('last_fed_at', 'spot_id');

        $pendingCounts = FeedingActivity::query()
            ->whereIn('spot_id', $spots->pluck('id'))
            ->where('status', 'UNDER_REVIEW')
            ->where('finalized_at', '>=', $windowStart)
            ->selectRaw('spot_id, COUNT(*) as total')
            ->groupBy('spot_id')
            ->pluck('total', 'spot_id');

        $territoryIds = $spots->pluck('territory_id')->filter()->unique()->values();
        $territoryMap = $territoryIds->isNotEmpty()
            ? DB::table('territories')
                ->whereIn('id', $territoryIds)
                ->select(['id', 'code', 'name'])
                ->get()
                ->keyBy('id')
            : collect();

        $zoneBuckets = [];
        $now = now();

        $data = $spots->map(function (FeedingSpot $spot) use ($verifiedCounts, $lastFedAllTime, $pendingCounts, $targetDaily, $territoryMap, $now, &$zoneBuckets) {
            $agg = $spot->latestAggregate;
            $vRow = $verifiedCounts[$spot->id] ?? null;

            $verified24h = $vRow ? (int) $vRow->total : (int) ($agg?->verified_count ?? 0);
            $pending24h = isset($pendingCounts[$spot->id])
                ? (int) $pendingCounts[$spot->id]
                : (int) ($agg?->pending_count ?? 0);

            $rawLastFed = $vRow?->last_fed_at ?? ($lastFedAllTime[$spot->id] ?? null);
            $lastFedCarbon = $rawLastFed ? Carbon::parse($rawLastFed) : null;
            $lastFedAt = $lastFedCarbon?->toIso8601String();

            // Status warna heatmap berbasis jeda waktu sejak feeding terverifikasi terakhir:
            // <= 3 jam = GREEN, > 3..6 jam = YELLOW, > 6 jam atau belum pernah = RED
            $hoursSinceLastFed = $lastFedCarbon !== null
                ? round(max(0.0, $lastFedCarbon->diffInSeconds($now, false) / 3600.0), 2)
                : null;

            $heatmapLevel = match (true) {
                $hoursSinceLastFed === null || $hoursSinceLastFed > 6.0 => 'RED',
                $hoursSinceLastFed > 3.0 => 'YELLOW',
                default => 'GREEN',
            };

            $coverage = round(min(1.0, $verified24h / $targetDaily), 4);
            $needScore = $hoursSinceLastFed === null
                ? 100.0
                : round(min(100.0, ($hoursSinceLastFed / 6.0) * 100.0), 1);

            $tRow = $spot->territory_id ? ($territoryMap[$spot->territory_id] ?? null) : null;
            $zoneKey = $tRow ? (string) $tRow->id : 'UNASSIGNED';
            if (!isset($zoneBuckets[$zoneKey])) {
                $zoneBuckets[$zoneKey] = [
                    'territory_id' => $tRow ? (string) $tRow->id : null,
                    'territory_code' => $tRow ? (string) $tRow->code : 'KAMPUS',
                    'territory_name' => $tRow ? (string) $tRow->name : 'Area Kampus Umum',
                    'spot_count' => 0,
                    'verified_count' => 0,
                    'pending_count' => 0,
                    'coverage_sum' => 0.0,
                ];
            }
            $zoneBuckets[$zoneKey]['spot_count']++;
            $zoneBuckets[$zoneKey]['verified_count'] += $verified24h;
            $zoneBuckets[$zoneKey]['pending_count'] += $pending24h;
            $zoneBuckets[$zoneKey]['coverage_sum'] += $coverage;

            $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
                (float) $spot->latitude,
                (float) $spot->longitude,
                $spot->code,
                $spot->name
            );

            return [
                'spot_id' => $spot->id,
                'code' => $spot->code,
                'name' => $spot->name,
                'location_number' => $campusLoc['number'],
                'location_name' => $campusLoc['name'],
                'latitude' => (float) $spot->latitude,
                'longitude' => (float) $spot->longitude,
                'territory_id' => $spot->territory_id,
                'window_hours' => 24,
                'window_days' => 1,
                'reset_schedule' => '00:00 WIB',
                'total_feedings' => $verified24h,
                'verified_count' => $verified24h,
                'pending_count' => $pending24h,
                'coverage' => $coverage,
                'need_score' => $needScore,
                'heatmap_level' => $heatmapLevel,
                'hours_since_last_fed' => $hoursSinceLastFed,
                'last_fed_at' => $lastFedAt,
            ];
        })->values();

        $zones = collect($zoneBuckets)->map(function (array $z) {
            $avgCov = $z['spot_count'] > 0 ? round($z['coverage_sum'] / $z['spot_count'], 4) : 0.0;

            return [
                'territory_id' => $z['territory_id'],
                'territory_code' => $z['territory_code'],
                'territory_name' => $z['territory_name'],
                'spot_count' => $z['spot_count'],
                'verified_count' => $z['verified_count'],
                'pending_count' => $z['pending_count'],
                'avg_coverage' => $avgCov,
                'need_score' => round((1.0 - $avgCov) * 100.0, 1),
            ];
        })->values()->all();

        return ApiResponse::success(
            $data,
            'Data heatmap aktivitas pemberian pakan harian (24 jam, reset 00:00 WIB) berhasil diambil.',
            200,
            [
                'window_hours' => 24,
                'window_days' => 1,
                'reset_schedule' => '00:00 WIB',
                'window_start' => $windowStart->toIso8601String(),
                'zones' => $zones,
            ]
        );
    }

    /**
     * Perbarui agregat harian 24 jam (mulai 00:00 WIB) untuk spot (feeding_aggregates).
     */
    private function refreshSpotAggregate(string $spotId): FeedingAggregate
    {
        $windowStart = now()->timezone('Asia/Jakarta')->startOfDay()->utc();
        $windowEnd = now();

        $verifiedCount = FeedingActivity::query()
            ->where('spot_id', $spotId)
            ->where('status', 'VERIFIED')
            ->where('finalized_at', '>=', $windowStart)
            ->count();

        $pendingCount = FeedingActivity::query()
            ->where('spot_id', $spotId)
            ->where('status', 'UNDER_REVIEW')
            ->where('finalized_at', '>=', $windowStart)
            ->count();

        return FeedingAggregate::updateOrCreate(
            ['spot_id' => $spotId],
            [
                'window_start' => $windowStart,
                'window_end' => $windowEnd,
                'verified_count' => $verifiedCount,
                'pending_count' => $pendingCount,
                'computed_at' => now(),
            ]
        );
    }

    /**
     * Format representasi spot untuk daftar, peta, dan detail sesuai AFS-02.
     */
    private function formatSpotSummary(FeedingSpot $spot, ?string $fallbackLastFedAt = null, ?array $territory = null, bool $hasPendingReview = false): array
    {
        $agg = $spot->latestAggregate;
        $lastFedIso = $fallbackLastFedAt ? Carbon::parse($fallbackLastFedAt)->toIso8601String() : null;
        $verifiedCount = (int) ($agg?->verified_count ?? 0);
        $targetDaily = max(1.0, FeedingSetting::getFloat('target_daily_feedings', FeedingSetting::getFloat('target_feedings_daily', 3.0)));
        $needScore = round(max(0.0, min(100.0, (1.0 - min(1.0, $verifiedCount / $targetDaily)) * 100.0)), 1);
        $campusLoc = FeedingSpotManagementService::resolveCampusLocation(
            (float) $spot->latitude,
            (float) $spot->longitude,
            $spot->code,
            $spot->name
        );

        return [
            'id' => $spot->id,
            'code' => $spot->code,
            'name' => $spot->name,
            'location_number' => $campusLoc['number'],
            'location_name' => $campusLoc['name'],
            'description' => $spot->description,
            'latitude' => (float) $spot->latitude,
            'longitude' => (float) $spot->longitude,
            'territory_id' => $spot->territory_id,
            'territory' => $territory,
            'status' => $spot->status,
            'status_reason' => $spot->status_reason,
            'photo_media_id' => $spot->photo_media_id,
            'photo_url' => $spot->image_url,
            'image_url' => $spot->image_url,
            'cats' => $spot->relationLoaded('cats')
                ? $spot->cats->map(fn ($c) => $this->formatSpotCat($c))->values()->all()
                : [],
            'last_fed_at' => $lastFedIso,
            'has_pending_review' => $hasPendingReview,
            'aggregate' => [
                'window_hours' => 24,
                'window_days' => 1,
                'reset_schedule' => '00:00 WIB',
                'total_feedings' => $verifiedCount,
                'verified_count' => $verifiedCount,
                'pending_count' => (int) ($agg?->pending_count ?? 0),
                'need_score' => $needScore,
                'last_fed_at' => $lastFedIso,
                'computed_at' => $agg?->computed_at ? Carbon::parse($agg->computed_at)->toIso8601String() : null,
                'is_stale' => $agg ? Carbon::parse($agg->computed_at)->lt(now()->subHours(24)) : true,
            ],
        ];
    }

    /**
     * Format profil publik kucing yang terasosiasi pada feeding spot (dengan photo_url untuk Flutter & Admin).
     */
    private function formatSpotCat($cat): array
    {
        $colorPattern = $cat->color_pattern;
        if (($colorPattern === null || trim((string) $colorPattern) === '') && (!empty($cat->primary_color) || !empty($cat->fur_pattern))) {
            $colorPattern = trim(($cat->primary_color ?? '') . ' ' . ($cat->fur_pattern ?? ''));
        }

        $photoUrl = !empty($cat->primary_photo_media_id)
            ? url("/api/v1/cats/{$cat->id}/photos/{$cat->primary_photo_media_id}")
            : null;

        return [
            'id' => $cat->id,
            'unique_code' => $cat->unique_code,
            'name' => $cat->name,
            'color_pattern' => $colorPattern,
            'gender' => $cat->gender ?? 'UNKNOWN',
            'age_group' => $cat->age_group ?? 'UNKNOWN',
            'is_sterilized' => (bool) ($cat->is_sterilized ?? false),
            'is_vaccinated' => (bool) ($cat->is_vaccinated ?? false),
            'presence_status' => $cat->presence_status ?? 'ON_CAMPUS',
            'health_status' => $cat->health_status ?? 'HEALTHY',
            'adoption_status' => $cat->adoption_status ?? 'UNREVIEWED',
            'temperament' => $cat->temperament ?? null,
            'description' => $cat->description ?? null,
            'photo_url' => $photoUrl,
        ];
    }
}
